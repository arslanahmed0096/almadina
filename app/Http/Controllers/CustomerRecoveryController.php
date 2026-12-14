<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CustomerFollowup;
use App\Models\Sale;
use App\Models\UserWarehouse;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CustomerRecoveryController extends BaseController
{
    private function authorizeAccess(Request $request)
    {
        $user = $request->user('api') ?: auth()->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $isSuperAdmin = (int) ($user->role_id ?? 0) === 1;
        $allowed = $isSuperAdmin
            || $user->effectivePermissionNames()
                ->intersect(['Customer_Recovery_Desk', 'Customers_view', 'Reports_customers'])
                ->isNotEmpty();

        if (! $allowed) {
            abort(403, 'You do not have permission to access the Customer Recovery Desk.');
        }

        return $user;
    }

    private function resolveAllowedWarehouses($user): array
    {
        if ($user->is_all_warehouses) {
            $warehouses = Warehouse::whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);
            return [$warehouses, null];
        }

        $allowedIds = UserWarehouse::where('user_id', $user->id)
            ->pluck('warehouse_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $warehouses = Warehouse::whereNull('deleted_at')
            ->whereIn('id', $allowedIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        return [$warehouses, $allowedIds];
    }

    public function index(Request $request)
    {
        $user = $this->authorizeAccess($request);
        [$warehouses, $allowedWarehouseIds] = $this->resolveAllowedWarehouses($user);

        $tz = config('app.timezone', 'Asia/Karachi');
        $today = Carbon::today($tz);
        $todayStr = $today->toDateString();
        $inTwoDaysStr = $today->copy()->addDays(2)->toDateString();
        $monthStartStr = $today->copy()->startOfMonth()->toDateString();
        $monthEndStr = $today->copy()->endOfMonth()->toDateString();

        $queue = (string) $request->input('queue', 'overdue'); // overdue | due_today | due_soon | followup_today | all
        $search = trim((string) $request->input('search', ''));
        $perPage = min(100, max(10, (int) $request->input('per_page', 10)));
        $page = max(1, (int) $request->input('page', 1));

        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        if ($warehouseId && $allowedWarehouseIds !== null && ! in_array($warehouseId, $allowedWarehouseIds, true)) {
            $warehouseId = $allowedWarehouseIds[0] ?? null;
        }

        $includeOpening = ($warehouseId === null && $allowedWarehouseIds === null);

        $applyWarehouse = function ($query, string $column = 'warehouse_id') use ($warehouseId, $allowedWarehouseIds) {
            if ($warehouseId) {
                $query->where($column, $warehouseId);
            } elseif ($allowedWarehouseIds !== null) {
                $query->whereIn($column, empty($allowedWarehouseIds) ? [-1] : $allowedWarehouseIds);
            }
            return $query;
        };

        // Aggregate sales billed / paid / remaining / overdue / due today / due in 2 days per customer
        $salesAgg = $applyWarehouse(
            DB::table('sales')
                ->whereNull('deleted_at')
                ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
        )
            ->selectRaw("
                client_id,
                COALESCE(SUM(GrandTotal), 0) as total_billed,
                COALESCE(SUM(paid_amount), 0) as total_received,
                COALESCE(SUM(GREATEST(0, GrandTotal - paid_amount)), 0) as invoice_due,
                COUNT(CASE WHEN (GrandTotal - paid_amount) > 0.009 THEN 1 END) as unpaid_invoices_count,
                COALESCE(SUM(CASE WHEN credit_due_date IS NOT NULL AND DATE(credit_due_date) < ? AND (GrandTotal - paid_amount) > 0.009 THEN (GrandTotal - paid_amount) ELSE 0 END), 0) as overdue_amount,
                MIN(CASE WHEN credit_due_date IS NOT NULL AND DATE(credit_due_date) < ? AND (GrandTotal - paid_amount) > 0.009 THEN DATE(credit_due_date) END) as earliest_overdue_date,
                COALESCE(SUM(CASE WHEN credit_due_date IS NOT NULL AND DATE(credit_due_date) = ? AND (GrandTotal - paid_amount) > 0.009 THEN (GrandTotal - paid_amount) ELSE 0 END), 0) as due_today_amount,
                COALESCE(SUM(CASE WHEN credit_due_date IS NOT NULL AND DATE(credit_due_date) > ? AND DATE(credit_due_date) <= ? AND (GrandTotal - paid_amount) > 0.009 THEN (GrandTotal - paid_amount) ELSE 0 END), 0) as due_soon_amount,
                MIN(CASE WHEN credit_due_date IS NOT NULL AND (GrandTotal - paid_amount) > 0.009 THEN DATE(credit_due_date) END) as next_due_date
            ", [$todayStr, $todayStr, $todayStr, $todayStr, $inTwoDaysStr])
            ->groupBy('client_id')
            ->get()
            ->keyBy('client_id');

        $returnDueByClient = $applyWarehouse(
            DB::table('sale_returns')->whereNull('deleted_at')
        )
            ->selectRaw('client_id, COALESCE(SUM(GREATEST(0, GrandTotal - paid_amount)), 0) as return_due')
            ->groupBy('client_id')
            ->pluck('return_due', 'client_id');

        // Latest follow-up per customer
        $latestFollowupByClient = collect();
        $followupsTodayCount = 0;
        if (Schema::hasTable('customer_followups')) {
            $latestIds = DB::table('customer_followups')
                ->selectRaw('MAX(id) as max_id')
                ->groupBy('client_id')
                ->pluck('max_id');

            if ($latestIds->isNotEmpty()) {
                $latestFollowupByClient = DB::table('customer_followups as cf')
                    ->leftJoin('users', 'users.id', '=', 'cf.user_id')
                    ->whereIn('cf.id', $latestIds)
                    ->select(
                        'cf.client_id',
                        'cf.contact_method',
                        'cf.outcome',
                        'cf.promised_amount',
                        'cf.promised_date',
                        'cf.next_follow_up_date',
                        'cf.notes',
                        'cf.created_at',
                        'users.username as logged_by'
                    )
                    ->get()
                    ->keyBy('client_id');
            }

            $followupsTodayCount = DB::table('customer_followups')
                ->whereDate('created_at', $todayStr)
                ->count();
        }

        // Received today & this month (sale payments + opening balance payments)
        $receivedTodaySales = (float) $applyWarehouse(
            DB::table('payment_sales')
                ->join('sales', 'sales.id', '=', 'payment_sales.sale_id')
                ->whereNull('payment_sales.deleted_at')
                ->whereNull('sales.deleted_at')
                ->whereDate('payment_sales.date', $todayStr),
            'sales.warehouse_id'
        )->sum('payment_sales.montant');

        $receivedMonthSales = (float) $applyWarehouse(
            DB::table('payment_sales')
                ->join('sales', 'sales.id', '=', 'payment_sales.sale_id')
                ->whereNull('payment_sales.deleted_at')
                ->whereNull('sales.deleted_at')
                ->whereBetween(DB::raw('DATE(payment_sales.date)'), [$monthStartStr, $monthEndStr]),
            'sales.warehouse_id'
        )->sum('payment_sales.montant');

        $receivedTodayOpening = 0.0;
        $receivedMonthOpening = 0.0;
        if ($includeOpening && Schema::hasTable('client_opening_balance_payments')) {
            $receivedTodayOpening = (float) DB::table('client_opening_balance_payments')
                ->whereNull('deleted_at')
                ->whereDate('date', $todayStr)
                ->sum('montant');
            $receivedMonthOpening = (float) DB::table('client_opening_balance_payments')
                ->whereNull('deleted_at')
                ->whereBetween(DB::raw('DATE(date)'), [$monthStartStr, $monthEndStr])
                ->sum('montant');
        }

        $clients = DB::table('clients')
            ->whereNull('deleted_at')
            ->get(['id', 'code', 'name', 'phone', 'city', 'opening_balance']);

        $allOutstanding = [];
        $counts = [
            'overdue' => 0,
            'due_today' => 0,
            'due_soon' => 0,
            'followup_today' => 0,
            'all' => 0,
        ];
        $kpis = [
            'total_outstanding' => 0.0,
            'total_received_all_time' => 0.0,
            'overdue_amount' => 0.0,
            'due_today_amount' => 0.0,
            'due_soon_amount' => 0.0,
            'received_today' => round($receivedTodaySales + $receivedTodayOpening, 2),
            'received_this_month' => round($receivedMonthSales + $receivedMonthOpening, 2),
            'followups_today' => $followupsTodayCount,
        ];

        foreach ($clients as $c) {
            $cid = (int) $c->id;
            $opening = $includeOpening ? round(max(0, (float) ($c->opening_balance ?? 0)), 2) : 0.0;
            $sRow = $salesAgg->get($cid);
            $invDue = round(max(0, (float) ($sRow->invoice_due ?? 0)), 2);
            $retDue = round(max(0, (float) ($returnDueByClient->get($cid) ?? 0)), 2);
            $remaining = round(max(0, $opening + $invDue - $retDue), 2);

            if ($remaining <= 0.009) {
                continue;
            }

            $totalBilled = round($opening + (float) ($sRow->total_billed ?? 0), 2);
            $totalReceived = round((float) ($sRow->total_received ?? 0), 2);
            $overdueAmt = round((float) ($sRow->overdue_amount ?? 0), 2);
            $dueTodayAmt = round((float) ($sRow->due_today_amount ?? 0), 2);
            $dueSoonAmt = round((float) ($sRow->due_soon_amount ?? 0), 2);

            $earliestOverdue = $sRow->earliest_overdue_date ?? null;
            $daysOverdue = $earliestOverdue
                ? max(0, (int) Carbon::parse($earliestOverdue, $tz)->diffInDays($today, false))
                : 0;

            $fu = $latestFollowupByClient->get($cid);
            $hasFollowupDue = false;
            if ($fu) {
                $nextFuDate = $fu->next_follow_up_date ? Carbon::parse($fu->next_follow_up_date)->toDateString() : null;
                $promDate = $fu->promised_date ? Carbon::parse($fu->promised_date)->toDateString() : null;
                if (($nextFuDate && $nextFuDate <= $todayStr) || ($promDate && $promDate <= $todayStr)) {
                    $hasFollowupDue = true;
                }
            }

            $kpis['total_outstanding'] += $remaining;
            $kpis['total_received_all_time'] += $totalReceived;
            $kpis['overdue_amount'] += $overdueAmt;
            $kpis['due_today_amount'] += $dueTodayAmt;
            $kpis['due_soon_amount'] += $dueSoonAmt;

            $counts['all']++;
            if ($overdueAmt > 0.009) {
                $counts['overdue']++;
            }
            if ($dueTodayAmt > 0.009) {
                $counts['due_today']++;
            }
            if ($dueSoonAmt > 0.009) {
                $counts['due_soon']++;
            }
            if ($hasFollowupDue) {
                $counts['followup_today']++;
            }

            // Priority tag
            $priority = 'balance';
            if ($overdueAmt > 0.009) {
                $priority = 'overdue';
            } elseif ($dueTodayAmt > 0.009) {
                $priority = 'due_today';
            } elseif ($dueSoonAmt > 0.009) {
                $priority = 'due_soon';
            } elseif ($hasFollowupDue) {
                $priority = 'followup_today';
            }

            // Queue filter
            $matchesQueue = match ($queue) {
                'overdue' => $overdueAmt > 0.009,
                'due_today' => $dueTodayAmt > 0.009,
                'due_soon' => $dueSoonAmt > 0.009,
                'followup_today' => $hasFollowupDue,
                default => true,
            };
            if (! $matchesQueue) {
                continue;
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $hay = mb_strtolower(($c->name ?? '') . ' ' . ($c->code ?? '') . ' ' . ($c->phone ?? '') . ' ' . ($c->city ?? ''));
                if (! str_contains($hay, $needle)) {
                    continue;
                }
            }

            $allOutstanding[] = [
                'id' => $cid,
                'code' => (string) ($c->code ?? ''),
                'name' => (string) ($c->name ?? ''),
                'phone' => (string) ($c->phone ?? ''),
                'city' => (string) ($c->city ?? ''),
                'priority' => $priority,
                'days_overdue' => $daysOverdue,
                'total_billed' => $totalBilled,
                'total_received' => $totalReceived,
                'remaining_balance' => $remaining,
                'overdue_amount' => $overdueAmt,
                'due_today_amount' => $dueTodayAmt,
                'due_soon_amount' => $dueSoonAmt,
                'unpaid_invoices_count' => (int) ($sRow->unpaid_invoices_count ?? 0),
                'next_due_date' => $sRow->next_due_date ?? null,
                'last_followup' => $fu ? [
                    'contact_method' => $fu->contact_method,
                    'outcome' => $fu->outcome,
                    'promised_amount' => $fu->promised_amount !== null ? round((float) $fu->promised_amount, 2) : null,
                    'promised_date' => $fu->promised_date,
                    'next_follow_up_date' => $fu->next_follow_up_date,
                    'notes' => $fu->notes,
                    'logged_by' => $fu->logged_by,
                    'created_at' => $fu->created_at,
                ] : null,
            ];
        }

        // Sort: for overdue queue sort by days_overdue DESC then overdue_amount DESC; else remaining_balance DESC
        usort($allOutstanding, function ($a, $b) use ($queue) {
            if ($queue === 'overdue') {
                return [$b['days_overdue'], $b['overdue_amount']] <=> [$a['days_overdue'], $a['overdue_amount']];
            }
            if ($queue === 'due_today') {
                return $b['due_today_amount'] <=> $a['due_today_amount'];
            }
            if ($queue === 'due_soon') {
                return $b['due_soon_amount'] <=> $a['due_soon_amount'];
            }
            return $b['remaining_balance'] <=> $a['remaining_balance'];
        });

        $totalMatched = count($allOutstanding);
        $lastPage = max(1, (int) ceil($totalMatched / $perPage));
        $page = min($page, $lastPage);
        $pagedItems = array_slice($allOutstanding, ($page - 1) * $perPage, $perPage);

        foreach (['total_outstanding', 'total_received_all_time', 'overdue_amount', 'due_today_amount', 'due_soon_amount'] as $k) {
            $kpis[$k] = round($kpis[$k], 2);
        }

        return response()->json([
            'warehouses' => $warehouses,
            'kpis' => $kpis,
            'counts' => $counts,
            'items' => $pagedItems,
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $totalMatched,
            ],
        ]);
    }

    public function history(Request $request, $clientId)
    {
        $this->authorizeAccess($request);

        $client = Client::whereNull('deleted_at')->findOrFail($clientId);

        $followups = CustomerFollowup::with(['user:id,username', 'sale:id,Ref'])
            ->where('client_id', $client->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(function (CustomerFollowup $f) {
                return [
                    'id' => $f->id,
                    'contact_method' => $f->contact_method,
                    'outcome' => $f->outcome,
                    'promised_amount' => $f->promised_amount,
                    'promised_date' => $f->promised_date ? $f->promised_date->toDateString() : null,
                    'next_follow_up_date' => $f->next_follow_up_date ? $f->next_follow_up_date->toDateString() : null,
                    'notes' => $f->notes,
                    'sale_ref' => optional($f->sale)->Ref,
                    'logged_by' => optional($f->user)->username ?: 'System',
                    'created_at' => optional($f->created_at)->toDateTimeString(),
                ];
            });

        $unpaidSales = Sale::whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
            ->whereRaw('(GrandTotal - paid_amount) > 0.009')
            ->orderBy('credit_due_date')
            ->orderByDesc('date')
            ->get(['id', 'Ref', 'date', 'credit_due_date', 'GrandTotal', 'paid_amount'])
            ->map(fn ($s) => [
                'id' => (int) $s->id,
                'Ref' => (string) $s->Ref,
                'date' => (string) $s->date,
                'credit_due_date' => $s->credit_due_date ? Carbon::parse($s->credit_due_date)->toDateString() : null,
                'GrandTotal' => round((float) $s->GrandTotal, 2),
                'paid_amount' => round((float) $s->paid_amount, 2),
                'due' => round(max(0, (float) $s->GrandTotal - (float) $s->paid_amount), 2),
            ]);

        return response()->json([
            'client' => [
                'id' => (int) $client->id,
                'code' => (string) ($client->code ?? ''),
                'name' => (string) $client->name,
                'phone' => (string) ($client->phone ?? ''),
                'opening_balance' => round((float) ($client->opening_balance ?? 0), 2),
            ],
            'unpaid_sales' => $unpaidSales,
            'followups' => $followups,
        ]);
    }

    public function storeFollowup(Request $request, $clientId)
    {
        $user = $this->authorizeAccess($request);
        $client = Client::whereNull('deleted_at')->findOrFail($clientId);

        $validated = $request->validate([
            'sale_id' => 'nullable|integer|exists:sales,id',
            'contact_method' => 'required|in:call,whatsapp,sms,visit',
            'outcome' => 'required|in:promised_to_pay,no_answer,phone_off,callback_requested,partial_paid,dispute,paid',
            'promised_amount' => 'nullable|numeric|min:0',
            'promised_date' => 'nullable|date',
            'next_follow_up_date' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
        ]);

        $followup = CustomerFollowup::create([
            'client_id' => $client->id,
            'sale_id' => $validated['sale_id'] ?? null,
            'user_id' => $user->id,
            'contact_method' => $validated['contact_method'],
            'outcome' => $validated['outcome'],
            'promised_amount' => $validated['promised_amount'] ?? null,
            'promised_date' => $validated['promised_date'] ?? null,
            'next_follow_up_date' => $validated['next_follow_up_date'] ?? ($validated['promised_date'] ?? null),
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Follow-up logged for {$client->name}.",
            'followup' => $followup,
        ]);
    }
}
