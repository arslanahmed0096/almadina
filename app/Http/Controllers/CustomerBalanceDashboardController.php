<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SalesAgent;
use App\Models\UserWarehouse;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CustomerBalanceDashboardController extends BaseController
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
                ->intersect(['Customers_view', 'Reports_customers', 'Sales_view', 'dashboard'])
                ->isNotEmpty();

        if (! $allowed) {
            abort(403, 'You do not have permission to view the Customer Balance Dashboard.');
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

        $fromDate = $request->filled('from')
            ? Carbon::parse($request->input('from'), $tz)->toDateString()
            : $today->toDateString();
        $toDate = $request->filled('to')
            ? Carbon::parse($request->input('to'), $tz)->toDateString()
            : $fromDate;

        if ($fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        if ($warehouseId && $allowedWarehouseIds !== null && ! in_array($warehouseId, $allowedWarehouseIds, true)) {
            $warehouseId = $allowedWarehouseIds[0] ?? null;
        }

        $monthStart = Carbon::parse($toDate, $tz)->startOfMonth()->toDateString();
        $monthEnd = Carbon::parse($toDate, $tz)->endOfMonth()->toDateString();
        $customerSearch = trim((string) $request->input('customer_search', ''));
        $customerLimit = min(200, max(10, (int) $request->input('customer_limit', 50)));

        $applyWarehouse = function ($query, string $column = 'warehouse_id') use ($warehouseId, $allowedWarehouseIds) {
            if ($warehouseId) {
                $query->where($column, $warehouseId);
            } elseif ($allowedWarehouseIds !== null) {
                $query->whereIn($column, empty($allowedWarehouseIds) ? [-1] : $allowedWarehouseIds);
            }
            return $query;
        };

        // 1. Customer balances (opening + unpaid sales - unpaid returns)
        $includeOpening = ($warehouseId === null && $allowedWarehouseIds === null);

        $saleDueByClient = $applyWarehouse(
            DB::table('sales')
                ->whereNull('deleted_at')
                ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
        )
            ->selectRaw('client_id, COALESCE(SUM(GREATEST(0, GrandTotal - paid_amount)), 0) as invoice_due, COUNT(CASE WHEN (GrandTotal - paid_amount) > 0.009 THEN 1 END) as unpaid_count')
            ->groupBy('client_id')
            ->get()
            ->keyBy('client_id');

        $returnDueByClient = $applyWarehouse(
            DB::table('sale_returns')
                ->whereNull('deleted_at')
        )
            ->selectRaw('client_id, COALESCE(SUM(GREATEST(0, GrandTotal - paid_amount)), 0) as return_due')
            ->groupBy('client_id')
            ->pluck('return_due', 'client_id');

        $dueRangeByClient = $applyWarehouse(
            DB::table('sales')
                ->whereNull('deleted_at')
                ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
                ->whereNotNull('credit_due_date')
                ->whereBetween(DB::raw('DATE(credit_due_date)'), [$fromDate, $toDate])
                ->whereRaw('(GrandTotal - paid_amount) > 0.009')
        )
            ->selectRaw('client_id, COALESCE(SUM(GrandTotal - paid_amount), 0) as due_in_range, COUNT(*) as due_count')
            ->groupBy('client_id')
            ->get()
            ->keyBy('client_id');

        $overdueByClient = $applyWarehouse(
            DB::table('sales')
                ->whereNull('deleted_at')
                ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
                ->whereNotNull('credit_due_date')
                ->whereDate('credit_due_date', '<', $today->toDateString())
                ->whereRaw('(GrandTotal - paid_amount) > 0.009')
        )
            ->selectRaw('client_id, COALESCE(SUM(GrandTotal - paid_amount), 0) as overdue_amount, COUNT(*) as overdue_count, MIN(credit_due_date) as earliest_due')
            ->groupBy('client_id')
            ->get()
            ->keyBy('client_id');

        $clients = DB::table('clients')
            ->whereNull('deleted_at')
            ->get(['id', 'code', 'name', 'phone', 'city', 'opening_balance']);

        $totalCustomerBalance = 0.0;
        $totalOpeningBalance = 0.0;
        $totalInvoiceDue = 0.0;
        $customersWithBalanceCount = 0;
        $customerRows = [];

        foreach ($clients as $c) {
            $cid = (int) $c->id;
            $opening = $includeOpening ? round(max(0, (float) ($c->opening_balance ?? 0)), 2) : 0.0;
            $saleRow = $saleDueByClient->get($cid);
            $invDue = round(max(0, (float) ($saleRow->invoice_due ?? 0)), 2);
            $retDue = round(max(0, (float) ($returnDueByClient->get($cid) ?? 0)), 2);
            $totalDue = round(max(0, $opening + $invDue - $retDue), 2);

            if ($totalDue <= 0.009) {
                continue;
            }

            $totalCustomerBalance += $totalDue;
            $totalOpeningBalance += $opening;
            $totalInvoiceDue += $invDue;
            $customersWithBalanceCount++;

            if ($customerSearch !== '') {
                $needle = mb_strtolower($customerSearch);
                $hay = mb_strtolower(($c->name ?? '') . ' ' . ($c->code ?? '') . ' ' . ($c->phone ?? '') . ' ' . ($c->city ?? ''));
                if (! str_contains($hay, $needle)) {
                    continue;
                }
            }

            $dueRangeRow = $dueRangeByClient->get($cid);
            $overdueRow = $overdueByClient->get($cid);

            $customerRows[] = [
                'id' => $cid,
                'code' => (string) ($c->code ?? ''),
                'name' => (string) ($c->name ?? ''),
                'phone' => (string) ($c->phone ?? ''),
                'city' => (string) ($c->city ?? ''),
                'opening_balance' => $opening,
                'invoice_due' => $invDue,
                'return_due' => $retDue,
                'total_due' => $totalDue,
                'unpaid_invoices_count' => (int) ($saleRow->unpaid_count ?? 0),
                'due_today' => round((float) ($dueRangeRow->due_in_range ?? 0), 2),
                'overdue_amount' => round((float) ($overdueRow->overdue_amount ?? 0), 2),
                'earliest_due_date' => $overdueRow->earliest_due ?? null,
            ];
        }

        usort($customerRows, fn ($a, $b) => $b['total_due'] <=> $a['total_due']);
        $topCustomersTotalMatched = count($customerRows);
        $topCustomers = array_slice($customerRows, 0, $customerLimit);

        // 2. Widget KPIs for Selected Date Range [fromDate, toDate]
        $dueTodayAgg = $applyWarehouse(
            DB::table('sales')
                ->whereNull('deleted_at')
                ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
                ->whereNotNull('credit_due_date')
                ->whereBetween(DB::raw('DATE(credit_due_date)'), [$fromDate, $toDate])
                ->whereRaw('(GrandTotal - paid_amount) > 0.009')
        )
            ->selectRaw('COALESCE(SUM(GrandTotal - paid_amount), 0) as amount, COUNT(*) as cnt')
            ->first();

        $overdueAgg = $applyWarehouse(
            DB::table('sales')
                ->whereNull('deleted_at')
                ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
                ->whereNotNull('credit_due_date')
                ->whereDate('credit_due_date', '<', $today->toDateString())
                ->whereRaw('(GrandTotal - paid_amount) > 0.009')
        )
            ->selectRaw('COALESCE(SUM(GrandTotal - paid_amount), 0) as amount, COUNT(*) as cnt')
            ->first();

        // Today's / Range New Balance (credit extended on sales dated in [fromDate, toDate])
        $todaysBalanceAgg = $applyWarehouse(
            DB::table('sales')
                ->whereNull('deleted_at')
                ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
                ->whereBetween(DB::raw('DATE(date)'), [$fromDate, $toDate])
                ->whereRaw('(GrandTotal - paid_amount) > 0.009')
        )
            ->selectRaw('COALESCE(SUM(GrandTotal - paid_amount), 0) as amount, COUNT(*) as cnt')
            ->first();

        // Today's / Range Collections (payment_sales + opening balance payments)
        $salePaymentsRange = $applyWarehouse(
            DB::table('payment_sales')
                ->join('sales', 'sales.id', '=', 'payment_sales.sale_id')
                ->whereNull('payment_sales.deleted_at')
                ->whereNull('sales.deleted_at')
                ->whereBetween(DB::raw('DATE(payment_sales.date)'), [$fromDate, $toDate]),
            'sales.warehouse_id'
        )
            ->selectRaw('COALESCE(SUM(payment_sales.montant), 0) as amount, COUNT(*) as cnt')
            ->first();

        $openingPaymentsRangeAmount = 0.0;
        $openingPaymentsRangeCount = 0;
        if ($includeOpening && Schema::hasTable('client_opening_balance_payments')) {
            $opAgg = DB::table('client_opening_balance_payments')
                ->whereNull('deleted_at')
                ->whereBetween(DB::raw('DATE(date)'), [$fromDate, $toDate])
                ->selectRaw('COALESCE(SUM(montant), 0) as amount, COUNT(*) as cnt')
                ->first();
            $openingPaymentsRangeAmount = (float) ($opAgg->amount ?? 0);
            $openingPaymentsRangeCount = (int) ($opAgg->cnt ?? 0);
        }

        // 3. SALESMAN-WISE — who collected and who gave credit
        $salesmanReport = $this->buildSalesmanReport(
            $fromDate,
            $toDate,
            $monthStart,
            $monthEnd,
            $applyWarehouse
        );

        return response()->json([
            'warehouses' => $warehouses,
            'filters' => [
                'from' => $fromDate,
                'to' => $toDate,
                'warehouse_id' => $warehouseId,
                'month_label' => Carbon::parse($toDate, $tz)->format('F Y'),
                'is_single_day' => $fromDate === $toDate,
            ],
            'widgets' => [
                'total_customer_balance' => round($totalCustomerBalance, 2),
                'total_opening_balance' => round($totalOpeningBalance, 2),
                'total_invoice_due' => round($totalInvoiceDue, 2),
                'customers_with_balance_count' => $customersWithBalanceCount,
                'todays_due_amount' => round((float) ($dueTodayAgg->amount ?? 0), 2),
                'todays_due_count' => (int) ($dueTodayAgg->cnt ?? 0),
                'overdue_amount' => round((float) ($overdueAgg->amount ?? 0), 2),
                'overdue_count' => (int) ($overdueAgg->cnt ?? 0),
                'todays_balance' => round((float) ($todaysBalanceAgg->amount ?? 0), 2),
                'todays_credit_sales_count' => (int) ($todaysBalanceAgg->cnt ?? 0),
                'todays_collected' => round((float) ($salePaymentsRange->amount ?? 0) + $openingPaymentsRangeAmount, 2),
                'todays_collected_count' => (int) ($salePaymentsRange->cnt ?? 0) + $openingPaymentsRangeCount,
            ],
            'top_customers' => $topCustomers,
            'top_customers_total' => $topCustomersTotalMatched,
            'salesman_report' => $salesmanReport,
        ]);
    }

    private function buildSalesmanReport(
        string $fromDate,
        string $toDate,
        string $monthStart,
        string $monthEnd,
        callable $applyWarehouse
    ): array {
        $agents = SalesAgent::whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'phone', 'user_id']);

        $agentMap = [];
        foreach ($agents as $agent) {
            $agentMap[(int) $agent->id] = [
                'salesman_id' => (int) $agent->id,
                'salesman_name' => (string) $agent->name,
                'code' => (string) ($agent->code ?? ''),
                'phone' => (string) ($agent->phone ?? ''),
                'collected_report_date' => 0.0,
                'new_credit_report_date' => 0.0,
                'collected_this_month' => 0.0,
                'new_credit_this_month' => 0.0,
                'collected_total' => 0.0,
                'new_credit_total' => 0.0,
                'outstanding_balance' => 0.0,
                'entries_total' => 0,
                'share_of_new_credit' => 0.0,
            ];
        }

        $unassignedKey = 0;
        $agentMap[$unassignedKey] = [
            'salesman_id' => null,
            'salesman_name' => '(No salesman selected)',
            'code' => '',
            'phone' => '',
            'collected_report_date' => 0.0,
            'new_credit_report_date' => 0.0,
            'collected_this_month' => 0.0,
            'new_credit_this_month' => 0.0,
            'collected_total' => 0.0,
            'new_credit_total' => 0.0,
            'outstanding_balance' => 0.0,
            'entries_total' => 0,
            'share_of_new_credit' => 0.0,
        ];

        // Subquery: payments made on the same date as the sale (upfront cash/card paid at checkout)
        // A sale's "New Credit" = GREATEST(0, GrandTotal - upfront_same_day_paid).
        // If paid_amount < GrandTotal even today, at least (GrandTotal - paid_amount) is credit.
        $sameDayPaidSub = DB::table('payment_sales as ps_init')
            ->join('sales as s_init', 's_init.id', '=', 'ps_init.sale_id')
            ->whereNull('ps_init.deleted_at')
            ->whereRaw('DATE(ps_init.date) <= DATE(s_init.date)')
            ->selectRaw('ps_init.sale_id, COALESCE(SUM(ps_init.montant), 0) as upfront_paid')
            ->groupBy('ps_init.sale_id');

        $creditRows = $applyWarehouse(
            DB::table('sales')
                ->leftJoinSub($sameDayPaidSub, 'upfront', function ($join) {
                    $join->on('upfront.sale_id', '=', 'sales.id');
                })
                ->whereNull('sales.deleted_at')
                ->whereNotIn('sales.statut', ['cancelled', 'canceled', 'voided'])
                ->whereRaw('GREATEST(0, sales.GrandTotal - COALESCE(upfront.upfront_paid, 0)) > 0.009'),
            'sales.warehouse_id'
        )
            ->selectRaw("
                COALESCE(sales.sales_agent_id, 0) as agent_key,
                COALESCE(SUM(CASE WHEN DATE(sales.date) BETWEEN ? AND ? THEN GREATEST(0, sales.GrandTotal - COALESCE(upfront.upfront_paid, 0)) ELSE 0 END), 0) as new_credit_report,
                COALESCE(SUM(CASE WHEN DATE(sales.date) BETWEEN ? AND ? THEN GREATEST(0, sales.GrandTotal - COALESCE(upfront.upfront_paid, 0)) ELSE 0 END), 0) as new_credit_month,
                COALESCE(SUM(GREATEST(0, sales.GrandTotal - COALESCE(upfront.upfront_paid, 0))), 0) as new_credit_total,
                COALESCE(SUM(GREATEST(0, sales.GrandTotal - sales.paid_amount)), 0) as outstanding_balance,
                COUNT(*) as credit_entries
            ", [$fromDate, $toDate, $monthStart, $monthEnd])
            ->groupBy('agent_key')
            ->get();

        foreach ($creditRows as $row) {
            $key = (int) $row->agent_key;
            if (! isset($agentMap[$key])) {
                $key = $unassignedKey;
            }
            $agentMap[$key]['new_credit_report_date'] += round((float) $row->new_credit_report, 2);
            $agentMap[$key]['new_credit_this_month'] += round((float) $row->new_credit_month, 2);
            $agentMap[$key]['new_credit_total'] += round((float) $row->new_credit_total, 2);
            $agentMap[$key]['outstanding_balance'] += round((float) $row->outstanding_balance, 2);
            $agentMap[$key]['entries_total'] += (int) $row->credit_entries;
        }

        // Collections: subsequent payments collected against sales (or all payments on credit sales)
        $collectionRows = $applyWarehouse(
            DB::table('payment_sales')
                ->join('sales', 'sales.id', '=', 'payment_sales.sale_id')
                ->whereNull('payment_sales.deleted_at')
                ->whereNull('sales.deleted_at')
                ->whereNotIn('sales.statut', ['cancelled', 'canceled', 'voided'])
                ->whereRaw('DATE(payment_sales.date) > DATE(sales.date)'),
            'sales.warehouse_id'
        )
            ->selectRaw("
                COALESCE(sales.sales_agent_id, 0) as agent_key,
                COALESCE(SUM(CASE WHEN DATE(payment_sales.date) BETWEEN ? AND ? THEN payment_sales.montant ELSE 0 END), 0) as collected_report,
                COALESCE(SUM(CASE WHEN DATE(payment_sales.date) BETWEEN ? AND ? THEN payment_sales.montant ELSE 0 END), 0) as collected_month,
                COALESCE(SUM(payment_sales.montant), 0) as collected_total,
                COUNT(*) as collection_entries
            ", [$fromDate, $toDate, $monthStart, $monthEnd])
            ->groupBy('agent_key')
            ->get();

        foreach ($collectionRows as $row) {
            $key = (int) $row->agent_key;
            if (! isset($agentMap[$key])) {
                $key = $unassignedKey;
            }
            $agentMap[$key]['collected_report_date'] += round((float) $row->collected_report, 2);
            $agentMap[$key]['collected_this_month'] += round((float) $row->collected_month, 2);
            $agentMap[$key]['collected_total'] += round((float) $row->collected_total, 2);
            $agentMap[$key]['entries_total'] += (int) $row->collection_entries;
        }

        // Separate named agents (only those with activity or active) and put (No salesman selected) at the bottom
        $unassignedRow = $agentMap[$unassignedKey];
        unset($agentMap[$unassignedKey]);

        $rows = array_values(array_filter($agentMap, function ($r) {
            return $r['entries_total'] > 0
                || $r['new_credit_total'] > 0
                || $r['collected_total'] > 0
                || $r['outstanding_balance'] > 0;
        }));

        usort($rows, fn ($a, $b) => strcmp($a['salesman_name'], $b['salesman_name']));

        if ($unassignedRow['entries_total'] > 0 || $unassignedRow['new_credit_total'] > 0 || $unassignedRow['collected_total'] > 0) {
            $rows[] = $unassignedRow;
        }

        $totals = [
            'collected_report_date' => 0.0,
            'new_credit_report_date' => 0.0,
            'collected_this_month' => 0.0,
            'new_credit_this_month' => 0.0,
            'collected_total' => 0.0,
            'new_credit_total' => 0.0,
            'outstanding_balance' => 0.0,
            'entries_total' => 0,
        ];

        foreach ($rows as $r) {
            foreach ($totals as $k => $_) {
                $totals[$k] += $r[$k];
            }
        }

        $grandNewCredit = $totals['new_credit_total'];
        foreach ($rows as &$r) {
            $r['share_of_new_credit'] = $grandNewCredit > 0
                ? round(($r['new_credit_total'] / $grandNewCredit) * 100, 1)
                : 0.0;
        }
        unset($r);

        foreach ($totals as $k => $v) {
            $totals[$k] = $k === 'entries_total' ? (int) $v : round((float) $v, 2);
        }

        return [
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    public function salesmanDetails(Request $request)
    {
        $user = $this->authorizeAccess($request);
        [, $allowedWarehouseIds] = $this->resolveAllowedWarehouses($user);

        $salesmanId = $request->input('salesman_id');
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        if ($warehouseId && $allowedWarehouseIds !== null && ! in_array($warehouseId, $allowedWarehouseIds, true)) {
            $warehouseId = $allowedWarehouseIds[0] ?? null;
        }

        $query = Sale::query()
            ->with(['client:id,name,code,phone', 'warehouse:id,name'])
            ->whereNull('deleted_at')
            ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
            ->whereRaw('(GrandTotal - paid_amount) > 0.009');

        if ($salesmanId === null || $salesmanId === '' || $salesmanId === 'null') {
            $query->whereNull('sales_agent_id');
        } else {
            $query->where('sales_agent_id', (int) $salesmanId);
        }

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        } elseif ($allowedWarehouseIds !== null) {
            $query->whereIn('warehouse_id', empty($allowedWarehouseIds) ? [-1] : $allowedWarehouseIds);
        }

        $sales = $query->orderByDesc('date')->orderByDesc('id')->limit(100)->get();

        $items = $sales->map(function (Sale $sale) {
            $due = round(max(0, (float) $sale->GrandTotal - (float) $sale->paid_amount), 2);
            return [
                'id' => (int) $sale->id,
                'Ref' => (string) $sale->Ref,
                'date' => (string) $sale->date,
                'credit_due_date' => $sale->credit_due_date ? Carbon::parse($sale->credit_due_date)->toDateString() : null,
                'client_id' => (int) $sale->client_id,
                'client_name' => optional($sale->client)->name ?: '-',
                'client_phone' => optional($sale->client)->phone ?: '',
                'warehouse_name' => optional($sale->warehouse)->name ?: '-',
                'GrandTotal' => round((float) $sale->GrandTotal, 2),
                'paid_amount' => round((float) $sale->paid_amount, 2),
                'due' => $due,
            ];
        })->values();

        return response()->json([
            'items' => $items,
            'total_due' => round($items->sum('due'), 2),
        ]);
    }
}
