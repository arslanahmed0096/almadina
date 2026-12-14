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
                ->intersect(['Customers_view', 'Customer_Recovery_Desk', 'Reports_customers', 'Sales_view', 'dashboard'])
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

        // Collected per customer in selected date range [fromDate, toDate]
        $collectedByClient = $applyWarehouse(
            DB::table('payment_sales')
                ->join('sales', 'sales.id', '=', 'payment_sales.sale_id')
                ->whereNull('payment_sales.deleted_at')
                ->whereNull('sales.deleted_at')
                ->whereBetween(DB::raw('DATE(payment_sales.date)'), [$fromDate, $toDate]),
            'sales.warehouse_id'
        )
            ->selectRaw('sales.client_id, COALESCE(SUM(payment_sales.montant), 0) as collected_amount')
            ->groupBy('sales.client_id')
            ->pluck('collected_amount', 'sales.client_id');

        $openingCollectedByClient = collect();
        if ($includeOpening && Schema::hasTable('client_opening_balance_payments')) {
            $openingCollectedByClient = DB::table('client_opening_balance_payments')
                ->whereNull('deleted_at')
                ->whereBetween(DB::raw('DATE(date)'), [$fromDate, $toDate])
                ->selectRaw('client_id, COALESCE(SUM(montant), 0) as collected_amount')
                ->groupBy('client_id')
                ->pluck('collected_amount', 'client_id');
        }

        // New credit per customer in selected date range [fromDate, toDate]
        $sameDayPaidForClientSub = DB::table('payment_sales as ps_c')
            ->join('sales as s_c', 's_c.id', '=', 'ps_c.sale_id')
            ->whereNull('ps_c.deleted_at')
            ->whereRaw('DATE(ps_c.date) <= DATE(s_c.date)')
            ->selectRaw('ps_c.sale_id, COALESCE(SUM(ps_c.montant), 0) as upfront_paid')
            ->groupBy('ps_c.sale_id');

        $newCreditByClient = $applyWarehouse(
            DB::table('sales')
                ->leftJoinSub($sameDayPaidForClientSub, 'upfront_c', function ($join) {
                    $join->on('upfront_c.sale_id', '=', 'sales.id');
                })
                ->whereNull('sales.deleted_at')
                ->whereNotIn('sales.statut', ['cancelled', 'canceled', 'voided'])
                ->whereBetween(DB::raw('DATE(sales.date)'), [$fromDate, $toDate])
                ->whereRaw('GREATEST(0, sales.GrandTotal - COALESCE(upfront_c.upfront_paid, 0)) > 0.009'),
            'sales.warehouse_id'
        )
            ->selectRaw('sales.client_id, COALESCE(SUM(GREATEST(0, sales.GrandTotal - COALESCE(upfront_c.upfront_paid, 0))), 0) as new_credit_amount')
            ->groupBy('sales.client_id')
            ->pluck('new_credit_amount', 'sales.client_id');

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
                'collected_range' => round(
                    (float) ($collectedByClient->get($cid, 0) ?? 0) + (float) ($openingCollectedByClient->get($cid, 0) ?? 0),
                    2
                ),
                'new_credit_range' => round((float) ($newCreditByClient->get($cid, 0) ?? 0), 2),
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

    public function entries(Request $request)
    {
        $user = $this->authorizeAccess($request);
        [$warehouses, $allowedWarehouseIds] = $this->resolveAllowedWarehouses($user);

        $tz = config('app.timezone', 'Asia/Karachi');
        $today = Carbon::today($tz);

        $period = (string) $request->input('period', 'range'); // range | day | month | all
        $fromDate = $request->filled('from')
            ? Carbon::parse($request->input('from'), $tz)->toDateString()
            : $today->toDateString();
        $toDate = $request->filled('to')
            ? Carbon::parse($request->input('to'), $tz)->toDateString()
            : $fromDate;
        if ($fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        if ($period === 'day') {
            $filterFrom = $toDate;
            $filterTo = $toDate;
        } elseif ($period === 'month') {
            $filterFrom = Carbon::parse($toDate, $tz)->startOfMonth()->toDateString();
            $filterTo = Carbon::parse($toDate, $tz)->endOfMonth()->toDateString();
        } elseif ($period === 'all') {
            $filterFrom = null;
            $filterTo = null;
        } else {
            $filterFrom = $fromDate;
            $filterTo = $toDate;
        }

        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        if ($warehouseId && $allowedWarehouseIds !== null && ! in_array($warehouseId, $allowedWarehouseIds, true)) {
            $warehouseId = $allowedWarehouseIds[0] ?? null;
        }

        $salesmanFilter = $request->input('salesman_id');
        $entryType = (string) $request->input('entry_type', 'all'); // all | credit | collected | unpaid
        $search = trim((string) $request->input('search', ''));
        $perPage = min(100, max(10, (int) $request->input('per_page', 10)));
        $page = max(1, (int) $request->input('page', 1));

        $applyWarehouse = function ($query, string $column = 'sales.warehouse_id') use ($warehouseId, $allowedWarehouseIds) {
            if ($warehouseId) {
                $query->where($column, $warehouseId);
            } elseif ($allowedWarehouseIds !== null) {
                $query->whereIn($column, empty($allowedWarehouseIds) ? [-1] : $allowedWarehouseIds);
            }
            return $query;
        };

        $applySalesman = function ($query, string $column = 'sales.sales_agent_id') use ($salesmanFilter) {
            if ($salesmanFilter === null || $salesmanFilter === '' || $salesmanFilter === 'all') {
                return $query;
            }
            if ($salesmanFilter === 'none') {
                return $query->whereNull($column);
            }
            return $query->where($column, (int) $salesmanFilter);
        };

        // Precompute remaining balance per (client_id, sales_agent_id) and per client_id
        $pairBalancesRaw = $applyWarehouse(
            DB::table('sales')
                ->whereNull('sales.deleted_at')
                ->whereNotIn('sales.statut', ['cancelled', 'canceled', 'voided'])
                ->whereRaw('(sales.GrandTotal - sales.paid_amount) > 0.009')
        )
            ->selectRaw('sales.client_id, COALESCE(sales.sales_agent_id, 0) as agent_key, COALESCE(SUM(sales.GrandTotal - sales.paid_amount), 0) as pair_due')
            ->groupBy('sales.client_id', 'agent_key')
            ->get();

        $pairBalanceMap = [];
        $clientInvoiceDueMap = [];
        foreach ($pairBalancesRaw as $r) {
            $cid = (int) $r->client_id;
            $aid = (int) $r->agent_key;
            $due = round((float) $r->pair_due, 2);
            $pairBalanceMap[$cid . ':' . $aid] = $due;
            $clientInvoiceDueMap[$cid] = round(($clientInvoiceDueMap[$cid] ?? 0.0) + $due, 2);
        }

        $entries = [];

        // A. Credit sale entries (sales with upfront unpaid credit > 0)
        if (in_array($entryType, ['all', 'credit', 'unpaid'], true)) {
            $sameDayPaidSub = DB::table('payment_sales as ps_e')
                ->join('sales as s_e', 's_e.id', '=', 'ps_e.sale_id')
                ->whereNull('ps_e.deleted_at')
                ->whereRaw('DATE(ps_e.date) <= DATE(s_e.date)')
                ->selectRaw('ps_e.sale_id, COALESCE(SUM(ps_e.montant), 0) as upfront_paid')
                ->groupBy('ps_e.sale_id');

            $saleQuery = $applySalesman($applyWarehouse(
                DB::table('sales')
                    ->join('clients', 'clients.id', '=', 'sales.client_id')
                    ->leftJoin('sales_agents', 'sales_agents.id', '=', 'sales.sales_agent_id')
                    ->leftJoin('warehouses', 'warehouses.id', '=', 'sales.warehouse_id')
                    ->leftJoinSub($sameDayPaidSub, 'upfront', function ($join) {
                        $join->on('upfront.sale_id', '=', 'sales.id');
                    })
                    ->whereNull('sales.deleted_at')
                    ->whereNotIn('sales.statut', ['cancelled', 'canceled', 'voided'])
                    ->whereRaw('GREATEST(0, sales.GrandTotal - COALESCE(upfront.upfront_paid, 0)) > 0.009')
            ));

            if ($entryType === 'unpaid') {
                $saleQuery->whereRaw('(sales.GrandTotal - sales.paid_amount) > 0.009');
            }
            if ($filterFrom && $filterTo) {
                $saleQuery->whereBetween(DB::raw('DATE(sales.date)'), [$filterFrom, $filterTo]);
            }
            if ($search !== '') {
                $like = '%' . $search . '%';
                $saleQuery->where(function ($q) use ($like) {
                    $q->where('sales.Ref', 'like', $like)
                        ->orWhere('clients.name', 'like', $like)
                        ->orWhere('clients.code', 'like', $like)
                        ->orWhere('clients.phone', 'like', $like)
                        ->orWhere('sales_agents.name', 'like', $like);
                });
            }

            $saleRows = $saleQuery->select(
                'sales.id as sale_id',
                'sales.Ref as sale_ref',
                'sales.date as entry_date',
                'sales.credit_due_date',
                'sales.GrandTotal',
                'sales.paid_amount',
                'sales.client_id',
                'sales.sales_agent_id',
                'clients.name as client_name',
                'clients.code as client_code',
                'clients.phone as client_phone',
                'sales_agents.name as salesman_name',
                'warehouses.name as warehouse_name',
                DB::raw('GREATEST(0, sales.GrandTotal - COALESCE(upfront.upfront_paid, 0)) as new_credit_amount')
            )->orderByDesc('sales.date')->orderByDesc('sales.id')->limit(1500)->get();

            foreach ($saleRows as $s) {
                $cid = (int) $s->client_id;
                $aid = (int) ($s->sales_agent_id ?? 0);
                $saleRemaining = round(max(0, (float) $s->GrandTotal - (float) $s->paid_amount), 2);

                $entries[] = [
                    'key' => 'credit-' . $s->sale_id,
                    'entry_type' => 'credit',
                    'entry_date' => Carbon::parse($s->entry_date)->toDateString(),
                    'sort_ts' => Carbon::parse($s->entry_date)->timestamp,
                    'sale_id' => (int) $s->sale_id,
                    'ref' => (string) $s->sale_ref,
                    'payment_ref' => null,
                    'client_id' => $cid,
                    'client_name' => (string) $s->client_name,
                    'client_code' => (string) ($s->client_code ?? ''),
                    'client_phone' => (string) ($s->client_phone ?? ''),
                    'salesman_id' => $s->sales_agent_id ? (int) $s->sales_agent_id : null,
                    'salesman_name' => $s->salesman_name ?: '(No salesman selected)',
                    'warehouse_name' => (string) ($s->warehouse_name ?? '-'),
                    'sale_total' => round((float) $s->GrandTotal, 2),
                    'new_credit' => round((float) $s->new_credit_amount, 2),
                    'collected' => 0.0,
                    'sale_remaining' => $saleRemaining,
                    'balance_via_salesman' => $pairBalanceMap[$cid . ':' . $aid] ?? 0.0,
                    'customer_total_balance' => $clientInvoiceDueMap[$cid] ?? 0.0,
                    'credit_due_date' => $s->credit_due_date ? Carbon::parse($s->credit_due_date)->toDateString() : null,
                ];
            }
        }

        // B. Payment collection entries (subsequent collections after sale date)
        if (in_array($entryType, ['all', 'collected'], true)) {
            $payQuery = $applySalesman($applyWarehouse(
                DB::table('payment_sales')
                    ->join('sales', 'sales.id', '=', 'payment_sales.sale_id')
                    ->join('clients', 'clients.id', '=', 'sales.client_id')
                    ->leftJoin('sales_agents', 'sales_agents.id', '=', 'sales.sales_agent_id')
                    ->leftJoin('warehouses', 'warehouses.id', '=', 'sales.warehouse_id')
                    ->whereNull('payment_sales.deleted_at')
                    ->whereNull('sales.deleted_at')
                    ->whereNotIn('sales.statut', ['cancelled', 'canceled', 'voided'])
                    ->whereRaw('DATE(payment_sales.date) > DATE(sales.date)')
            ));

            if ($filterFrom && $filterTo) {
                $payQuery->whereBetween(DB::raw('DATE(payment_sales.date)'), [$filterFrom, $filterTo]);
            }
            if ($search !== '') {
                $like = '%' . $search . '%';
                $payQuery->where(function ($q) use ($like) {
                    $q->where('sales.Ref', 'like', $like)
                        ->orWhere('payment_sales.Ref', 'like', $like)
                        ->orWhere('clients.name', 'like', $like)
                        ->orWhere('clients.code', 'like', $like)
                        ->orWhere('clients.phone', 'like', $like)
                        ->orWhere('sales_agents.name', 'like', $like);
                });
            }

            $payRows = $payQuery->select(
                'payment_sales.id as payment_id',
                'payment_sales.Ref as payment_ref',
                'payment_sales.date as entry_date',
                'payment_sales.montant',
                'sales.id as sale_id',
                'sales.Ref as sale_ref',
                'sales.credit_due_date',
                'sales.GrandTotal',
                'sales.paid_amount',
                'sales.client_id',
                'sales.sales_agent_id',
                'clients.name as client_name',
                'clients.code as client_code',
                'clients.phone as client_phone',
                'sales_agents.name as salesman_name',
                'warehouses.name as warehouse_name'
            )->orderByDesc('payment_sales.date')->orderByDesc('payment_sales.id')->limit(1500)->get();

            foreach ($payRows as $p) {
                $cid = (int) $p->client_id;
                $aid = (int) ($p->sales_agent_id ?? 0);
                $saleRemaining = round(max(0, (float) $p->GrandTotal - (float) $p->paid_amount), 2);

                $entries[] = [
                    'key' => 'pay-' . $p->payment_id,
                    'entry_type' => 'collected',
                    'entry_date' => Carbon::parse($p->entry_date)->toDateString(),
                    'sort_ts' => Carbon::parse($p->entry_date)->timestamp,
                    'sale_id' => (int) $p->sale_id,
                    'ref' => (string) $p->sale_ref,
                    'payment_ref' => (string) ($p->payment_ref ?? ''),
                    'client_id' => $cid,
                    'client_name' => (string) $p->client_name,
                    'client_code' => (string) ($p->client_code ?? ''),
                    'client_phone' => (string) ($p->client_phone ?? ''),
                    'salesman_id' => $p->sales_agent_id ? (int) $p->sales_agent_id : null,
                    'salesman_name' => $p->salesman_name ?: '(No salesman selected)',
                    'warehouse_name' => (string) ($p->warehouse_name ?? '-'),
                    'sale_total' => round((float) $p->GrandTotal, 2),
                    'new_credit' => 0.0,
                    'collected' => round((float) $p->montant, 2),
                    'sale_remaining' => $saleRemaining,
                    'balance_via_salesman' => $pairBalanceMap[$cid . ':' . $aid] ?? 0.0,
                    'customer_total_balance' => $clientInvoiceDueMap[$cid] ?? 0.0,
                    'credit_due_date' => $p->credit_due_date ? Carbon::parse($p->credit_due_date)->toDateString() : null,
                ];
            }
        }

        usort($entries, fn ($a, $b) => $b['sort_ts'] <=> $a['sort_ts']);

        $totalEntries = count($entries);
        $totalNewCredit = round(array_sum(array_column($entries, 'new_credit')), 2);
        $totalCollected = round(array_sum(array_column($entries, 'collected')), 2);

        $lastPage = max(1, (int) ceil($totalEntries / $perPage));
        $page = min($page, $lastPage);
        $pagedItems = array_slice($entries, ($page - 1) * $perPage, $perPage);

        // Compute exact Previous Balance (customer's running balance immediately before each entry)
        $pageClientIds = array_values(array_unique(array_column($pagedItems, 'client_id')));
        if (! empty($pageClientIds)) {
            $includeOpening = ($warehouseId === null && $allowedWarehouseIds === null);
            $openingMap = $includeOpening
                ? DB::table('clients')
                    ->whereIn('id', $pageClientIds)
                    ->pluck('opening_balance', 'id')
                    ->map(fn ($v) => round(max(0, (float) $v), 2))
                    ->all()
                : [];

            $sameDayAllSub = DB::table('payment_sales as ps_p')
                ->join('sales as s_p', 's_p.id', '=', 'ps_p.sale_id')
                ->whereNull('ps_p.deleted_at')
                ->whereIn('s_p.client_id', $pageClientIds)
                ->whereRaw('DATE(ps_p.date) <= DATE(s_p.date)')
                ->selectRaw('ps_p.sale_id, COALESCE(SUM(ps_p.montant), 0) as upfront_paid')
                ->groupBy('ps_p.sale_id');

            $histCredits = $applyWarehouse(
                DB::table('sales')
                    ->leftJoinSub($sameDayAllSub, 'up_p', fn ($j) => $j->on('up_p.sale_id', '=', 'sales.id'))
                    ->whereNull('sales.deleted_at')
                    ->whereNotIn('sales.statut', ['cancelled', 'canceled', 'voided'])
                    ->whereIn('sales.client_id', $pageClientIds)
                    ->whereRaw('GREATEST(0, sales.GrandTotal - COALESCE(up_p.upfront_paid, 0)) > 0.009')
            )->select(
                'sales.id as ref_id',
                'sales.client_id',
                'sales.date as ev_date',
                DB::raw('GREATEST(0, sales.GrandTotal - COALESCE(up_p.upfront_paid, 0)) as delta')
            )->get();

            $histPayments = $applyWarehouse(
                DB::table('payment_sales')
                    ->join('sales', 'sales.id', '=', 'payment_sales.sale_id')
                    ->whereNull('payment_sales.deleted_at')
                    ->whereNull('sales.deleted_at')
                    ->whereNotIn('sales.statut', ['cancelled', 'canceled', 'voided'])
                    ->whereIn('sales.client_id', $pageClientIds)
                    ->whereRaw('DATE(payment_sales.date) > DATE(sales.date)')
            )->select(
                'payment_sales.id as ref_id',
                'sales.client_id',
                'payment_sales.date as ev_date',
                DB::raw('-payment_sales.montant as delta')
            )->get();

            $eventsByClient = [];
            foreach ($histCredits as $hc) {
                $cid = (int) $hc->client_id;
                $eventsByClient[$cid][] = [
                    'key' => 'credit-' . $hc->ref_id,
                    'ts' => Carbon::parse($hc->ev_date)->timestamp,
                    'order' => 0,
                    'ref_id' => (int) $hc->ref_id,
                    'delta' => round((float) $hc->delta, 2),
                ];
            }
            foreach ($histPayments as $hp) {
                $cid = (int) $hp->client_id;
                $eventsByClient[$cid][] = [
                    'key' => 'pay-' . $hp->ref_id,
                    'ts' => Carbon::parse($hp->ev_date)->timestamp,
                    'order' => 1,
                    'ref_id' => (int) $hp->ref_id,
                    'delta' => round((float) $hp->delta, 2),
                ];
            }

            $prevBalanceByKey = [];
            foreach ($eventsByClient as $cid => $evList) {
                usort($evList, function ($a, $b) {
                    return [$a['ts'], $a['order'], $a['ref_id']] <=> [$b['ts'], $b['order'], $b['ref_id']];
                });
                $running = (float) ($openingMap[$cid] ?? 0.0);
                foreach ($evList as $ev) {
                    $prevBalanceByKey[$ev['key']] = round(max(0, $running), 2);
                    $running = max(0.0, round($running + $ev['delta'], 2));
                }
            }

            foreach ($pagedItems as &$item) {
                $item['previous_balance'] = $prevBalanceByKey[$item['key']] ?? 0.0;
            }
            unset($item);
        }

        $salesmen = SalesAgent::whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name']);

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
                'total_new_credit' => $totalNewCredit,
                'total_collected' => $totalCollected,
            ],
            'salesmen' => $salesmen,
        ]);
    }
}
