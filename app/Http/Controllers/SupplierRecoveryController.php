<?php

namespace App\Http\Controllers;

use App\Models\Provider;
use App\Models\Purchase;
use App\Models\SupplierFollowup;
use App\Models\UserWarehouse;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SupplierRecoveryController extends BaseController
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
                ->intersect(['Supplier_Recovery_Desk', 'Suppliers_view', 'Reports_suppliers', 'payment_purchases_view'])
                ->isNotEmpty();

        if (! $allowed) {
            abort(403, 'You do not have permission to access the Supplier Recovery Desk.');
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

        $queue = (string) $request->input('queue', 'overdue'); // overdue | due_today | due_soon | scheduled_today | all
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

        $effDueExpr = "COALESCE(DATE(payment_due_date), DATE_ADD(DATE(date), INTERVAL COALESCE(payment_due_days, 15) DAY))";

        $purchasesAgg = $applyWarehouse(
            DB::table('purchases')
                ->whereNull('deleted_at')
                ->where('statut', 'received')
        )
            ->selectRaw("
                provider_id,
                COALESCE(SUM(GrandTotal), 0) as total_billed,
                COALESCE(SUM(paid_amount), 0) as total_paid,
                COALESCE(SUM(GREATEST(0, GrandTotal - paid_amount)), 0) as purchase_due,
                COUNT(CASE WHEN (GrandTotal - paid_amount) > 0.009 THEN 1 END) as unpaid_bills_count,
                COALESCE(SUM(CASE WHEN {$effDueExpr} < ? AND (GrandTotal - paid_amount) > 0.009 THEN (GrandTotal - paid_amount) ELSE 0 END), 0) as overdue_amount,
                MIN(CASE WHEN {$effDueExpr} < ? AND (GrandTotal - paid_amount) > 0.009 THEN {$effDueExpr} END) as earliest_overdue_date,
                COALESCE(SUM(CASE WHEN {$effDueExpr} = ? AND (GrandTotal - paid_amount) > 0.009 THEN (GrandTotal - paid_amount) ELSE 0 END), 0) as due_today_amount,
                COALESCE(SUM(CASE WHEN {$effDueExpr} > ? AND {$effDueExpr} <= ? AND (GrandTotal - paid_amount) > 0.009 THEN (GrandTotal - paid_amount) ELSE 0 END), 0) as due_soon_amount,
                MIN(CASE WHEN (GrandTotal - paid_amount) > 0.009 THEN {$effDueExpr} END) as next_due_date
            ", [$todayStr, $todayStr, $todayStr, $todayStr, $inTwoDaysStr])
            ->groupBy('provider_id')
            ->get()
            ->keyBy('provider_id');

        $returnDueByProvider = $applyWarehouse(
            DB::table('purchase_returns')->whereNull('deleted_at')
        )
            ->selectRaw('provider_id, COALESCE(SUM(GREATEST(0, GrandTotal - paid_amount)), 0) as return_due')
            ->groupBy('provider_id')
            ->pluck('return_due', 'provider_id');

        // Pending RMA units held by supplier (from purchase_return_details.pending_qty if column exists)
        $pendingRmaByProvider = collect();
        if (Schema::hasTable('purchase_return_details') && Schema::hasColumn('purchase_return_details', 'pending_qty')) {
            $pendingRmaByProvider = $applyWarehouse(
                DB::table('purchase_return_details as prd')
                    ->join('purchase_returns as pr', 'pr.id', '=', 'prd.purchase_return_id')
                    ->whereNull('pr.deleted_at')
                    ->where('prd.pending_qty', '>', 0),
                'pr.warehouse_id'
            )
                ->selectRaw('pr.provider_id, COALESCE(SUM(prd.pending_qty), 0) as pending_units')
                ->groupBy('pr.provider_id')
                ->pluck('pending_units', 'pr.provider_id');
        }

        // Latest follow-up per supplier
        $latestFollowupByProvider = collect();
        $followupsTodayCount = 0;
        if (Schema::hasTable('supplier_followups')) {
            $latestIds = DB::table('supplier_followups')
                ->selectRaw('MAX(id) as max_id')
                ->groupBy('provider_id')
                ->pluck('max_id');

            if ($latestIds->isNotEmpty()) {
                $latestFollowupByProvider = DB::table('supplier_followups as sf')
                    ->leftJoin('users', 'users.id', '=', 'sf.user_id')
                    ->whereIn('sf.id', $latestIds)
                    ->select(
                        'sf.provider_id',
                        'sf.contact_method',
                        'sf.outcome',
                        'sf.scheduled_amount',
                        'sf.scheduled_date',
                        'sf.next_follow_up_date',
                        'sf.notes',
                        'sf.created_at',
                        'users.username as logged_by'
                    )
                    ->get()
                    ->keyBy('provider_id');
            }

            $followupsTodayCount = DB::table('supplier_followups')
                ->whereDate('created_at', $todayStr)
                ->count();
        }

        // Paid to suppliers today & this month
        $paidToday = (float) $applyWarehouse(
            DB::table('payment_purchases as pp')
                ->join('purchases as p', 'p.id', '=', 'pp.purchase_id')
                ->whereNull('pp.deleted_at')
                ->whereNull('p.deleted_at')
                ->whereDate('pp.date', $todayStr),
            'p.warehouse_id'
        )->sum('pp.montant');

        $paidThisMonth = (float) $applyWarehouse(
            DB::table('payment_purchases as pp')
                ->join('purchases as p', 'p.id', '=', 'pp.purchase_id')
                ->whereNull('pp.deleted_at')
                ->whereNull('p.deleted_at')
                ->whereBetween(DB::raw('DATE(pp.date)'), [$monthStartStr, $monthEndStr]),
            'p.warehouse_id'
        )->sum('pp.montant');

        $providers = DB::table('providers')
            ->whereNull('deleted_at')
            ->get(['id', 'code', 'name', 'phone', 'city', 'opening_balance', 'credit_days']);

        $allPayable = [];
        $counts = [
            'overdue' => 0,
            'due_today' => 0,
            'due_soon' => 0,
            'scheduled_today' => 0,
            'all' => 0,
        ];
        $kpis = [
            'total_payable' => 0.0,
            'invoice_payable' => 0.0,
            'opening_balance_total' => 0.0,
            'total_paid_all_time' => 0.0,
            'overdue_amount' => 0.0,
            'due_today_amount' => 0.0,
            'due_soon_amount' => 0.0,
            'paid_today' => round($paidToday, 2),
            'paid_this_month' => round($paidThisMonth, 2),
            'followups_today' => $followupsTodayCount,
        ];

        foreach ($providers as $p) {
            $pid = (int) $p->id;
            $opening = $includeOpening ? round(max(0, (float) ($p->opening_balance ?? 0)), 2) : 0.0;
            $pRow = $purchasesAgg->get($pid);
            $purchDue = round(max(0, (float) ($pRow->purchase_due ?? 0)), 2);
            $retDue = round(max(0, (float) ($returnDueByProvider->get($pid) ?? 0)), 2);
            $remaining = round(max(0, $opening + $purchDue - $retDue), 2);
            $pendingRma = round((float) ($pendingRmaByProvider->get($pid) ?? 0), 2);

            if ($remaining <= 0.009 && $pendingRma <= 0) {
                continue;
            }

            $totalBilled = round($opening + (float) ($pRow->total_billed ?? 0), 2);
            $totalPaid = round((float) ($pRow->total_paid ?? 0), 2);
            $overdueAmt = round((float) ($pRow->overdue_amount ?? 0), 2);
            $dueTodayAmt = round((float) ($pRow->due_today_amount ?? 0), 2);
            $dueSoonAmt = round((float) ($pRow->due_soon_amount ?? 0), 2);

            $earliestOverdue = $pRow->earliest_overdue_date ?? null;
            $daysOverdue = $earliestOverdue
                ? max(0, (int) Carbon::parse($earliestOverdue, $tz)->diffInDays($today, false))
                : 0;

            $fu = $latestFollowupByProvider->get($pid);
            $hasScheduledToday = false;
            if ($fu) {
                $nextFuDate = $fu->next_follow_up_date ? Carbon::parse($fu->next_follow_up_date)->toDateString() : null;
                $schedDate = $fu->scheduled_date ? Carbon::parse($fu->scheduled_date)->toDateString() : null;
                if (($nextFuDate && $nextFuDate <= $todayStr) || ($schedDate && $schedDate <= $todayStr)) {
                    $hasScheduledToday = true;
                }
            }

            $kpis['total_payable'] += $remaining;
            $kpis['invoice_payable'] += $purchDue;
            $kpis['opening_balance_total'] += $opening;
            $kpis['total_paid_all_time'] += $totalPaid;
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
            if ($hasScheduledToday) {
                $counts['scheduled_today']++;
            }

            $priority = 'payable';
            if ($overdueAmt > 0.009) {
                $priority = 'overdue';
            } elseif ($dueTodayAmt > 0.009) {
                $priority = 'due_today';
            } elseif ($dueSoonAmt > 0.009) {
                $priority = 'due_soon';
            } elseif ($hasScheduledToday) {
                $priority = 'scheduled_today';
            }

            $matchesQueue = match ($queue) {
                'overdue' => $overdueAmt > 0.009,
                'due_today' => $dueTodayAmt > 0.009,
                'due_soon' => $dueSoonAmt > 0.009,
                'scheduled_today' => $hasScheduledToday,
                default => true,
            };
            if (! $matchesQueue) {
                continue;
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $hay = mb_strtolower(($p->name ?? '') . ' ' . ($p->code ?? '') . ' ' . ($p->phone ?? '') . ' ' . ($p->city ?? ''));
                if (! str_contains($hay, $needle)) {
                    continue;
                }
            }

            $allPayable[] = [
                'id' => $pid,
                'code' => (string) ($p->code ?? ''),
                'name' => (string) ($p->name ?? ''),
                'phone' => (string) ($p->phone ?? ''),
                'city' => (string) ($p->city ?? ''),
                'credit_days' => $p->credit_days ? (int) $p->credit_days : null,
                'priority' => $priority,
                'days_overdue' => $daysOverdue,
                'total_billed' => $totalBilled,
                'total_paid' => $totalPaid,
                'opening_balance' => $opening,
                'invoice_payable' => $purchDue,
                'remaining_payable' => $remaining,
                'overdue_amount' => $overdueAmt,
                'due_today_amount' => $dueTodayAmt,
                'due_soon_amount' => $dueSoonAmt,
                'pending_rma_units' => $pendingRma,
                'unpaid_bills_count' => (int) ($pRow->unpaid_bills_count ?? 0),
                'next_due_date' => $pRow->next_due_date ?? null,
                'last_followup' => $fu ? [
                    'contact_method' => $fu->contact_method,
                    'outcome' => $fu->outcome,
                    'scheduled_amount' => $fu->scheduled_amount !== null ? round((float) $fu->scheduled_amount, 2) : null,
                    'scheduled_date' => $fu->scheduled_date,
                    'next_follow_up_date' => $fu->next_follow_up_date,
                    'notes' => $fu->notes,
                    'logged_by' => $fu->logged_by,
                    'created_at' => $fu->created_at,
                ] : null,
            ];
        }

        usort($allPayable, function ($a, $b) use ($queue) {
            if ($queue === 'overdue') {
                return [$b['days_overdue'], $b['overdue_amount']] <=> [$a['days_overdue'], $a['overdue_amount']];
            }
            if ($queue === 'due_today') {
                return $b['due_today_amount'] <=> $a['due_today_amount'];
            }
            if ($queue === 'due_soon') {
                return $b['due_soon_amount'] <=> $a['due_soon_amount'];
            }
            return $b['remaining_payable'] <=> $a['remaining_payable'];
        });

        $totalMatched = count($allPayable);
        $lastPage = max(1, (int) ceil($totalMatched / $perPage));
        $page = min($page, $lastPage);
        $pagedItems = array_slice($allPayable, ($page - 1) * $perPage, $perPage);

        foreach (['total_payable', 'invoice_payable', 'opening_balance_total', 'total_paid_all_time', 'overdue_amount', 'due_today_amount', 'due_soon_amount'] as $k) {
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

    public function history(Request $request, $providerId)
    {
        $this->authorizeAccess($request);
        $provider = Provider::whereNull('deleted_at')->findOrFail($providerId);

        $followups = SupplierFollowup::with(['user:id,username', 'purchase:id,Ref'])
            ->where('provider_id', $provider->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (SupplierFollowup $f) => [
                'id' => $f->id,
                'contact_method' => $f->contact_method,
                'outcome' => $f->outcome,
                'scheduled_amount' => $f->scheduled_amount,
                'scheduled_date' => $f->scheduled_date ? $f->scheduled_date->toDateString() : null,
                'next_follow_up_date' => $f->next_follow_up_date ? $f->next_follow_up_date->toDateString() : null,
                'notes' => $f->notes,
                'purchase_ref' => optional($f->purchase)->Ref,
                'logged_by' => optional($f->user)->username ?: 'System',
                'created_at' => optional($f->created_at)->toDateTimeString(),
            ]);

        $unpaidPurchases = Purchase::with('warehouse:id,name')
            ->whereNull('deleted_at')
            ->where('provider_id', $provider->id)
            ->where('statut', 'received')
            ->whereRaw('(GrandTotal - paid_amount) > 0.009')
            ->orderByRaw('COALESCE(DATE(payment_due_date), DATE_ADD(DATE(date), INTERVAL COALESCE(payment_due_days, 15) DAY)) ASC')
            ->orderByDesc('date')
            ->get(['id', 'Ref', 'date', 'payment_due_days', 'payment_due_date', 'GrandTotal', 'paid_amount', 'warehouse_id'])
            ->map(function ($p) {
                $termsDays = $p->payment_due_days === null ? 15 : (int) $p->payment_due_days;
                $effDue = $p->payment_due_date
                    ? Carbon::parse($p->payment_due_date)->toDateString()
                    : Carbon::parse($p->date)->addDays($termsDays)->toDateString();

                return [
                    'id' => (int) $p->id,
                    'Ref' => (string) $p->Ref,
                    'date' => (string) $p->date,
                    'payment_due_date' => $effDue,
                    'warehouse_name' => optional($p->warehouse)->name ?: '-',
                    'GrandTotal' => round((float) $p->GrandTotal, 2),
                    'paid_amount' => round((float) $p->paid_amount, 2),
                    'due' => round(max(0, (float) $p->GrandTotal - (float) $p->paid_amount), 2),
                ];
            });

        return response()->json([
            'provider' => [
                'id' => (int) $provider->id,
                'code' => (string) ($provider->code ?? ''),
                'name' => (string) $provider->name,
                'phone' => (string) ($provider->phone ?? ''),
                'opening_balance' => round((float) ($provider->opening_balance ?? 0), 2),
            ],
            'unpaid_purchases' => $unpaidPurchases,
            'followups' => $followups,
        ]);
    }

    public function storeFollowup(Request $request, $providerId)
    {
        $user = $this->authorizeAccess($request);
        $provider = Provider::whereNull('deleted_at')->findOrFail($providerId);

        $validated = $request->validate([
            'purchase_id' => 'nullable|integer|exists:purchases,id',
            'contact_method' => 'required|in:call,whatsapp,sms,visit,bank_transfer',
            'outcome' => 'required|in:payment_scheduled,partial_paid,extension_agreed,dispute_pending_return,awaiting_invoice,no_answer,settled',
            'scheduled_amount' => 'nullable|numeric|min:0',
            'scheduled_date' => 'nullable|date',
            'next_follow_up_date' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
        ]);

        $followup = SupplierFollowup::create([
            'provider_id' => $provider->id,
            'purchase_id' => $validated['purchase_id'] ?? null,
            'user_id' => $user->id,
            'contact_method' => $validated['contact_method'],
            'outcome' => $validated['outcome'],
            'scheduled_amount' => $validated['scheduled_amount'] ?? null,
            'scheduled_date' => $validated['scheduled_date'] ?? null,
            'next_follow_up_date' => $validated['next_follow_up_date'] ?? ($validated['scheduled_date'] ?? null),
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Follow-up logged for {$provider->name}.",
            'followup' => $followup,
        ]);
    }

    public function entries(Request $request)
    {
        $user = $this->authorizeAccess($request);
        [, $allowedWarehouseIds] = $this->resolveAllowedWarehouses($user);

        $tz = config('app.timezone', 'Asia/Karachi');
        $today = Carbon::today($tz);

        $period = (string) $request->input('period', 'month'); // day | month | all
        if ($period === 'day') {
            $filterFrom = $today->toDateString();
            $filterTo = $today->toDateString();
        } elseif ($period === 'month') {
            $filterFrom = $today->copy()->startOfMonth()->toDateString();
            $filterTo = $today->copy()->endOfMonth()->toDateString();
        } else {
            $filterFrom = null;
            $filterTo = null;
        }

        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        if ($warehouseId && $allowedWarehouseIds !== null && ! in_array($warehouseId, $allowedWarehouseIds, true)) {
            $warehouseId = $allowedWarehouseIds[0] ?? null;
        }

        $providerId = $request->filled('provider_id') && $request->input('provider_id') !== 'all'
            ? (int) $request->input('provider_id')
            : null;
        $entryType = (string) $request->input('entry_type', 'all'); // all | payable | paid | unpaid
        $search = trim((string) $request->input('search', ''));
        $perPage = min(100, max(10, (int) $request->input('per_page', 10)));
        $page = max(1, (int) $request->input('page', 1));

        $applyWarehouse = function ($query, string $column = 'purchases.warehouse_id') use ($warehouseId, $allowedWarehouseIds) {
            if ($warehouseId) {
                $query->where($column, $warehouseId);
            } elseif ($allowedWarehouseIds !== null) {
                $query->whereIn($column, empty($allowedWarehouseIds) ? [-1] : $allowedWarehouseIds);
            }
            return $query;
        };

        $providerRemainingMap = $applyWarehouse(
            DB::table('purchases')
                ->whereNull('purchases.deleted_at')
                ->whereNotIn('purchases.statut', ['cancelled', 'canceled', 'voided'])
                ->whereRaw('(purchases.GrandTotal - purchases.paid_amount) > 0.009')
        )
            ->selectRaw('purchases.provider_id, COALESCE(SUM(purchases.GrandTotal - purchases.paid_amount), 0) as rem')
            ->groupBy('purchases.provider_id')
            ->pluck('rem', 'purchases.provider_id');

        $entries = [];

        if (in_array($entryType, ['all', 'payable', 'unpaid'], true)) {
            $pQuery = $applyWarehouse(
                DB::table('purchases')
                    ->join('providers', 'providers.id', '=', 'purchases.provider_id')
                    ->leftJoin('warehouses', 'warehouses.id', '=', 'purchases.warehouse_id')
                    ->whereNull('purchases.deleted_at')
                    ->whereNotIn('purchases.statut', ['cancelled', 'canceled', 'voided'])
            );
            if ($entryType === 'unpaid') {
                $pQuery->whereRaw('(purchases.GrandTotal - purchases.paid_amount) > 0.009');
            }
            if ($providerId) {
                $pQuery->where('purchases.provider_id', $providerId);
            }
            if ($filterFrom && $filterTo) {
                $pQuery->whereBetween(DB::raw('DATE(purchases.date)'), [$filterFrom, $filterTo]);
            }
            if ($search !== '') {
                $like = '%' . $search . '%';
                $pQuery->where(function ($q) use ($like) {
                    $q->where('purchases.Ref', 'like', $like)
                        ->orWhere('providers.name', 'like', $like)
                        ->orWhere('providers.phone', 'like', $like);
                });
            }

            $rows = $pQuery->select(
                'purchases.id as purchase_id',
                'purchases.Ref as purchase_ref',
                'purchases.date as entry_date',
                'purchases.payment_due_days',
                'purchases.payment_due_date',
                'purchases.GrandTotal',
                'purchases.paid_amount',
                'purchases.provider_id',
                'providers.name as provider_name',
                'providers.phone as provider_phone',
                'warehouses.name as warehouse_name'
            )->orderByDesc('purchases.date')->orderByDesc('purchases.id')->limit(1500)->get();

            foreach ($rows as $r) {
                $pid = (int) $r->provider_id;
                $entries[] = [
                    'key' => 'bill-' . $r->purchase_id,
                    'entry_type' => 'payable',
                    'entry_date' => Carbon::parse($r->entry_date)->toDateString(),
                    'sort_ts' => Carbon::parse($r->entry_date)->timestamp,
                    'purchase_id' => (int) $r->purchase_id,
                    'ref' => (string) $r->purchase_ref,
                    'payment_ref' => null,
                    'provider_id' => $pid,
                    'provider_name' => (string) $r->provider_name,
                    'provider_phone' => (string) ($r->provider_phone ?? ''),
                    'warehouse_name' => (string) ($r->warehouse_name ?? '-'),
                    'bill_total' => round((float) $r->GrandTotal, 2),
                    'new_payable' => round((float) $r->GrandTotal, 2),
                    'paid' => 0.0,
                    'bill_remaining' => round(max(0, (float) $r->GrandTotal - (float) $r->paid_amount), 2),
                    'supplier_total_payable' => round((float) ($providerRemainingMap->get($pid, 0) ?? 0), 2),
                    'payment_due_date' => $r->payment_due_date
                        ? Carbon::parse($r->payment_due_date)->toDateString()
                        : Carbon::parse($r->entry_date)->addDays($r->payment_due_days === null ? 15 : (int) $r->payment_due_days)->toDateString(),
                ];
            }
        }

        if (in_array($entryType, ['all', 'paid'], true)) {
            $payQuery = $applyWarehouse(
                DB::table('payment_purchases as pp')
                    ->join('purchases', 'purchases.id', '=', 'pp.purchase_id')
                    ->join('providers', 'providers.id', '=', 'purchases.provider_id')
                    ->leftJoin('warehouses', 'warehouses.id', '=', 'purchases.warehouse_id')
                    ->whereNull('pp.deleted_at')
                    ->whereNull('purchases.deleted_at')
            );
            if ($providerId) {
                $payQuery->where('purchases.provider_id', $providerId);
            }
            if ($filterFrom && $filterTo) {
                $payQuery->whereBetween(DB::raw('DATE(pp.date)'), [$filterFrom, $filterTo]);
            }
            if ($search !== '') {
                $like = '%' . $search . '%';
                $payQuery->where(function ($q) use ($like) {
                    $q->where('purchases.Ref', 'like', $like)
                        ->orWhere('pp.Ref', 'like', $like)
                        ->orWhere('providers.name', 'like', $like)
                        ->orWhere('providers.phone', 'like', $like);
                });
            }

            $payRows = $payQuery->select(
                'pp.id as payment_id',
                'pp.Ref as payment_ref',
                'pp.date as entry_date',
                'pp.montant',
                'purchases.id as purchase_id',
                'purchases.Ref as purchase_ref',
                'purchases.payment_due_date',
                'purchases.GrandTotal',
                'purchases.paid_amount',
                'purchases.provider_id',
                'providers.name as provider_name',
                'providers.phone as provider_phone',
                'warehouses.name as warehouse_name'
            )->orderByDesc('pp.date')->orderByDesc('pp.id')->limit(1500)->get();

            foreach ($payRows as $p) {
                $pid = (int) $p->provider_id;
                $entries[] = [
                    'key' => 'pay-' . $p->payment_id,
                    'entry_type' => 'paid',
                    'entry_date' => Carbon::parse($p->entry_date)->toDateString(),
                    'sort_ts' => Carbon::parse($p->entry_date)->timestamp,
                    'purchase_id' => (int) $p->purchase_id,
                    'ref' => (string) $p->purchase_ref,
                    'payment_ref' => (string) ($p->payment_ref ?? ''),
                    'provider_id' => $pid,
                    'provider_name' => (string) $p->provider_name,
                    'provider_phone' => (string) ($p->provider_phone ?? ''),
                    'warehouse_name' => (string) ($p->warehouse_name ?? '-'),
                    'bill_total' => round((float) $p->GrandTotal, 2),
                    'new_payable' => 0.0,
                    'paid' => round((float) $p->montant, 2),
                    'bill_remaining' => round(max(0, (float) $p->GrandTotal - (float) $p->paid_amount), 2),
                    'supplier_total_payable' => round((float) ($providerRemainingMap->get($pid, 0) ?? 0), 2),
                    'payment_due_date' => $p->payment_due_date ? Carbon::parse($p->payment_due_date)->toDateString() : null,
                ];
            }
        }

        usort($entries, fn ($a, $b) => $b['sort_ts'] <=> $a['sort_ts']);

        $totalEntries = count($entries);
        $totalNewPayable = round(array_sum(array_column($entries, 'new_payable')), 2);
        $totalPaid = round(array_sum(array_column($entries, 'paid')), 2);

        $lastPage = max(1, (int) ceil($totalEntries / $perPage));
        $page = min($page, $lastPage);
        $pagedItems = array_slice($entries, ($page - 1) * $perPage, $perPage);

        $providersList = DB::table('providers')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);

        return response()->json([
            'items' => $pagedItems,
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $totalEntries,
            ],
            'summary' => [
                'total_entries' => $totalEntries,
                'total_new_payable' => $totalNewPayable,
                'total_paid' => $totalPaid,
            ],
            'providers' => $providersList,
        ]);
    }
}
