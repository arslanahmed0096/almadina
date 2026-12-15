<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\PaymentPurchase;
use App\Models\PaymentPurchaseReturns;
use App\Models\PaymentSale;
use App\Models\PaymentSaleReturns;
use App\Models\Product;
use App\Models\product_warehouse;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\SaleReturn;
use App\Models\UserWarehouse;
use App\Models\Warehouse;
use App\Services\CustomerCreditService;
use App\Traits\CalculatesCogsAndAverageCost;
use Carbon\Carbon;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    use CalculatesCogsAndAverageCost;
    // ----------------- dashboard_data -----------------------\\

    public function dashboard_data(Request $request)
    {
        $user_auth = auth()->user();
        if ($user_auth->is_all_warehouses) {
            $array_warehouses_id = Warehouse::whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->toArray();
            $warehouses = Warehouse::whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);
        } else {
            $array_warehouses_id = UserWarehouse::where('user_id', $user_auth->id)->pluck('warehouse_id')->map(fn ($id) => (int) $id)->toArray();
            $warehouses = Warehouse::whereNull('deleted_at')->whereIn('id', $array_warehouses_id)->orderBy('name')->get(['id', 'name']);
        }

        $rawWarehouseId = $request->input('warehouse_id');
        if ($rawWarehouseId !== null && $rawWarehouseId !== '' && is_numeric($rawWarehouseId) && (int) $rawWarehouseId > 0) {
            $candidateWarehouseId = (int) $rawWarehouseId;
            $warehouse_id = in_array($candidateWarehouseId, $array_warehouses_id, true) ? $candidateWarehouseId : 0;
        } else {
            $warehouse_id = 0;
        }

        // Sales & Purchases chart: use header date range + warehouse filter
        $dataSales = $this->SalesChart($warehouse_id, $array_warehouses_id, $request->from, $request->to);
        $datapurchases = $this->PurchasesChart($warehouse_id, $array_warehouses_id, $request->from, $request->to);

        // Payment Sent & Received chart: also use header date range + warehouse filter
        $Payment_chart = $this->Payment_chart($warehouse_id, $array_warehouses_id, $request->from, $request->to);
        $TopCustomers = $this->TopCustomers($warehouse_id, $array_warehouses_id);
        $Top_Products_Year = $this->Top_Products_Year($warehouse_id, $array_warehouses_id);
        
        // Stat cards and Sales by Payment: Use date range + warehouse filter
        $report_dashboard = $this->report_dashboard($request, $warehouse_id, $array_warehouses_id);
        $sales_by_payment = $this->SalesByPayment($warehouse_id, $array_warehouses_id, $request->from, $request->to);
        $daily_sales_and_returns = $this->DailySalesAndReturns($warehouse_id, $array_warehouses_id, $request->from, $request->to);
        $daily_purchases_and_returns = $this->DailyPurchasesAndReturns($warehouse_id, $array_warehouses_id, $request->from, $request->to);
        
        // Stock Value: Only warehouse filter (no date range)
        $stock_value = $this->StockValue($warehouse_id, $array_warehouses_id);
        $due_from = ! empty($request->from)
            ? Carbon::parse($request->from)->toDateString()
            : Carbon::today(config('app.timezone'))->toDateString();
        $due_to = ! empty($request->to)
            ? Carbon::parse($request->to)->toDateString()
            : $due_from;
        $today_due_customers = $this->TodaysDueCustomers($warehouse_id, $array_warehouses_id, $due_from, $due_to);
        $supplier_aging = $this->SupplierAgingSummary($warehouse_id, $array_warehouses_id, $due_from, $due_to);

        return response()->json([
            'warehouses' => $warehouses,
            'sales' => $dataSales,
            'purchases' => $datapurchases,
            'payments' => $Payment_chart,
            'customers' => $TopCustomers,
            'product_report' => $Top_Products_Year,
            'report_dashboard' => $report_dashboard,
            'sales_by_payment' => $sales_by_payment,
            'stock_value' => $stock_value,
            'daily_sales' => $daily_sales_and_returns['sales'],
            'daily_sale_returns' => $daily_sales_and_returns['returns'],
            'daily_purchases' => $daily_purchases_and_returns['purchases'],
            'daily_purchase_returns' => $daily_purchases_and_returns['returns'],
            'today_due_date' => $due_from === $due_to ? $due_from : ($due_from.' to '.$due_to),
            'today_due_customers' => $today_due_customers,
            'supplier_aging' => $supplier_aging,
        ]);

    }

    public function SupplierAgingSummary($warehouse_id, array $array_warehouses_id, $from = null, $to = null): array
    {
        $today = Carbon::today(config('app.timezone'))->startOfDay();
        $rangeStart = ! empty($from) ? Carbon::parse($from)->startOfDay() : $today->copy();
        $rangeEnd = ! empty($to) ? Carbon::parse($to)->startOfDay() : $rangeStart->copy();
        if ($rangeStart->gt($rangeEnd)) {
            [$rangeStart, $rangeEnd] = [$rangeEnd, $rangeStart];
        }

        $warehouseId = (int) $warehouse_id;
        $empty = [
            'as_of' => $today->toDateString(),
            'range_label' => $rangeStart->isSameDay($rangeEnd)
                ? $rangeStart->toDateString()
                : ($rangeStart->toDateString().' to '.$rangeEnd->toDateString()),
            'summary' => [
                'due_today_amount' => 0.0,
                'due_today_invoices' => 0,
                'due_today_suppliers' => 0,
                'due_in_range_amount' => 0.0,
                'due_in_range_invoices' => 0,
                'overdue_amount' => 0.0,
                'overdue_invoices' => 0,
                'overdue_suppliers' => 0,
                'payable_now_amount' => 0.0,
                'payable_now_invoices' => 0,
                'payable_now_suppliers' => 0,
                'upcoming_7d_amount' => 0.0,
                'upcoming_7d_invoices' => 0,
                'total_outstanding' => 0.0,
                'total_invoices' => 0,
                'total_suppliers' => 0,
            ],
            'suppliers' => [],
        ];

        if ($warehouseId === 0 && empty($array_warehouses_id)) {
            return $empty;
        }

        $hasDueDays = Schema::hasColumn('purchases', 'payment_due_days');
        $hasDueDate = Schema::hasColumn('purchases', 'payment_due_date');
        $hasTaxInvNo = Schema::hasColumn('purchases', 'sales_tax_invoice_no');
        $hasOpeningBalance = Schema::hasColumn('providers', 'opening_balance');

        $selectColumns = [
            'purchases.id',
            'purchases.Ref',
            'purchases.date',
            'purchases.provider_id',
            'purchases.warehouse_id',
            'purchases.GrandTotal',
            'purchases.paid_amount',
            'providers.name as supplier_name',
            'providers.phone as supplier_phone',
            'warehouses.name as warehouse_name',
        ];
        if ($hasDueDays) {
            $selectColumns[] = 'purchases.payment_due_days';
        }
        if ($hasDueDate) {
            $selectColumns[] = 'purchases.payment_due_date';
        }
        if ($hasTaxInvNo) {
            $selectColumns[] = 'purchases.sales_tax_invoice_no';
        }
        if ($hasOpeningBalance) {
            $selectColumns[] = 'providers.opening_balance as supplier_opening_balance';
        }

        $purchases = DB::table('purchases')
            ->join('providers', 'providers.id', '=', 'purchases.provider_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'purchases.warehouse_id')
            ->whereNull('purchases.deleted_at')
            ->whereNull('providers.deleted_at')
            ->where('purchases.statut', 'received')
            ->when(
                $warehouseId !== 0,
                fn ($query) => $query->where('purchases.warehouse_id', $warehouseId),
                fn ($query) => $query->whereIn('purchases.warehouse_id', $array_warehouses_id)
            )
            ->select($selectColumns)
            ->orderBy('providers.name')
            ->orderBy('purchases.date')
            ->orderBy('purchases.id')
            ->get();

        if ($purchases->isEmpty()) {
            return $empty;
        }

        $purchaseIds = $purchases->pluck('id');
        $paidByPurchase = Schema::hasTable('payment_purchases')
            ? DB::table('payment_purchases')
                ->whereNull('deleted_at')
                ->whereIn('purchase_id', $purchaseIds)
                ->groupBy('purchase_id')
                ->selectRaw('purchase_id, SUM(montant) as paid_amount')
                ->pluck('paid_amount', 'purchase_id')
            : collect();

        $upcomingCutoff = $today->copy()->addDays(7);
        $grouped = [];

        foreach ($purchases as $purchase) {
            $grandTotal = round((float) $purchase->GrandTotal, 2);
            $paid = $paidByPurchase->has($purchase->id)
                ? round((float) $paidByPurchase->get($purchase->id), 2)
                : round((float) ($purchase->paid_amount ?? 0), 2);
            $outstanding = round(max(0, $grandTotal - $paid), 2);
            if ($outstanding <= 0.009) {
                continue;
            }

            $purchaseDate = Carbon::parse($purchase->date)->startOfDay();
            $termsDays = ($hasDueDays && $purchase->payment_due_days !== null)
                ? (int) $purchase->payment_due_days
                : 15;
            $dueDate = ($hasDueDate && ! empty($purchase->payment_due_date))
                ? Carbon::parse($purchase->payment_due_date)->startOfDay()
                : $purchaseDate->copy()->addDays($termsDays);

            $isDueToday = $dueDate->isSameDay($today);
            $isDueInRange = $dueDate->betweenIncluded($rangeStart, $rangeEnd);
            $isOverdue = $dueDate->lt($today);
            $isUpcoming7d = $dueDate->gt($today) && $dueDate->lte($upcomingCutoff);
            $daysOverdue = $isOverdue ? (int) $dueDate->diffInDays($today) : 0;
            $daysUntilDue = $dueDate->gt($today) ? (int) $today->diffInDays($dueDate) : 0;
            $invoiceAgeDays = $purchaseDate->lte($today) ? (int) $purchaseDate->diffInDays($today) : 0;

            if ($isDueToday) {
                $bucket = 'due_today';
                $statusLabel = 'Due Today';
            } elseif ($isOverdue) {
                $bucket = 'overdue';
                $statusLabel = 'Overdue by '.$daysOverdue.' '.($daysOverdue === 1 ? 'day' : 'days');
            } else {
                $bucket = 'upcoming';
                $statusLabel = 'Due in '.$daysUntilDue.' '.($daysUntilDue === 1 ? 'day' : 'days');
            }

            $supplierId = (int) $purchase->provider_id;
            if (! isset($grouped[$supplierId])) {
                $grouped[$supplierId] = [
                    'supplier_id' => $supplierId,
                    'supplier_name' => (string) $purchase->supplier_name,
                    'supplier_phone' => (string) ($purchase->supplier_phone ?: '-'),
                    'opening_balance' => $hasOpeningBalance ? round(max(0, (float) ($purchase->supplier_opening_balance ?? 0)), 2) : 0.0,
                    'branch_list' => [],
                    'branches' => '-',
                    'due_today_amount' => 0.0,
                    'due_today_count' => 0,
                    'due_in_range_amount' => 0.0,
                    'due_in_range_count' => 0,
                    'overdue_amount' => 0.0,
                    'overdue_count' => 0,
                    'max_days_overdue' => 0,
                    'payable_now_amount' => 0.0,
                    'payable_now_count' => 0,
                    'upcoming_7d_amount' => 0.0,
                    'upcoming_7d_count' => 0,
                    'total_outstanding' => 0.0,
                    'open_invoices_count' => 0,
                    'earliest_due_date' => $dueDate->toDateString(),
                    'invoices' => [],
                ];
            }

            $branchName = (string) ($purchase->warehouse_name ?: '-');
            if ($branchName !== '-' && ! in_array($branchName, $grouped[$supplierId]['branch_list'], true)) {
                $grouped[$supplierId]['branch_list'][] = $branchName;
            }

            if ($dueDate->toDateString() < $grouped[$supplierId]['earliest_due_date']) {
                $grouped[$supplierId]['earliest_due_date'] = $dueDate->toDateString();
            }

            $grouped[$supplierId]['total_outstanding'] = round($grouped[$supplierId]['total_outstanding'] + $outstanding, 2);
            $grouped[$supplierId]['open_invoices_count']++;

            if ($isDueToday) {
                $grouped[$supplierId]['due_today_amount'] = round($grouped[$supplierId]['due_today_amount'] + $outstanding, 2);
                $grouped[$supplierId]['due_today_count']++;
            }
            if ($isDueInRange) {
                $grouped[$supplierId]['due_in_range_amount'] = round($grouped[$supplierId]['due_in_range_amount'] + $outstanding, 2);
                $grouped[$supplierId]['due_in_range_count']++;
            }
            if ($isOverdue) {
                $grouped[$supplierId]['overdue_amount'] = round($grouped[$supplierId]['overdue_amount'] + $outstanding, 2);
                $grouped[$supplierId]['overdue_count']++;
                if ($daysOverdue > $grouped[$supplierId]['max_days_overdue']) {
                    $grouped[$supplierId]['max_days_overdue'] = $daysOverdue;
                }
            }
            if ($isDueToday || $isOverdue) {
                $grouped[$supplierId]['payable_now_amount'] = round($grouped[$supplierId]['payable_now_amount'] + $outstanding, 2);
                $grouped[$supplierId]['payable_now_count']++;
            }
            if ($isUpcoming7d) {
                $grouped[$supplierId]['upcoming_7d_amount'] = round($grouped[$supplierId]['upcoming_7d_amount'] + $outstanding, 2);
                $grouped[$supplierId]['upcoming_7d_count']++;
            }

            $grouped[$supplierId]['invoices'][] = [
                'purchase_id' => (int) $purchase->id,
                'reference' => (string) $purchase->Ref,
                'invoice_no' => $hasTaxInvNo ? (string) ($purchase->sales_tax_invoice_no ?? '') : '',
                'warehouse_name' => $branchName,
                'purchase_date' => $purchaseDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'payment_terms_days' => $termsDays,
                'invoice_age_days' => $invoiceAgeDays,
                'days_overdue' => $daysOverdue,
                'days_until_due' => $daysUntilDue,
                'grand_total' => $grandTotal,
                'paid_amount' => $paid,
                'outstanding' => $outstanding,
                'bucket' => $bucket,
                'status_label' => $statusLabel,
                'is_due_today' => $isDueToday,
                'is_due_in_range' => $isDueInRange,
                'is_overdue' => $isOverdue,
                'is_upcoming_7d' => $isUpcoming7d,
            ];
        }

        $bucketPriority = ['due_today' => 0, 'overdue' => 1, 'upcoming' => 2];

        $suppliers = collect($grouped)
            ->map(function (array $row) use ($bucketPriority) {
                $row['branches'] = empty($row['branch_list']) ? '-' : implode(', ', $row['branch_list']);
                $row['status_bucket'] = $row['due_today_count'] > 0
                    ? 'due_today'
                    : ($row['overdue_count'] > 0 ? 'overdue' : 'upcoming');

                usort($row['invoices'], function (array $a, array $b) use ($bucketPriority) {
                    $pa = $bucketPriority[$a['bucket']] ?? 9;
                    $pb = $bucketPriority[$b['bucket']] ?? 9;
                    if ($pa !== $pb) {
                        return $pa <=> $pb;
                    }
                    if ($a['due_date'] !== $b['due_date']) {
                        return strcmp($a['due_date'], $b['due_date']);
                    }

                    return $b['outstanding'] <=> $a['outstanding'];
                });

                return $row;
            })
            ->sort(function (array $a, array $b) {
                $aHasToday = $a['due_today_amount'] > 0 ? 0 : 1;
                $bHasToday = $b['due_today_amount'] > 0 ? 0 : 1;
                if ($aHasToday !== $bHasToday) {
                    return $aHasToday <=> $bHasToday;
                }
                if ($a['due_today_amount'] !== $b['due_today_amount']) {
                    return $b['due_today_amount'] <=> $a['due_today_amount'];
                }
                if ($a['overdue_amount'] !== $b['overdue_amount']) {
                    return $b['overdue_amount'] <=> $a['overdue_amount'];
                }

                return $b['total_outstanding'] <=> $a['total_outstanding'];
            })
            ->values();

        $summary = [
            'due_today_amount' => round((float) $suppliers->sum('due_today_amount'), 2),
            'due_today_invoices' => (int) $suppliers->sum('due_today_count'),
            'due_today_suppliers' => (int) $suppliers->filter(fn ($s) => $s['due_today_count'] > 0)->count(),
            'due_in_range_amount' => round((float) $suppliers->sum('due_in_range_amount'), 2),
            'due_in_range_invoices' => (int) $suppliers->sum('due_in_range_count'),
            'overdue_amount' => round((float) $suppliers->sum('overdue_amount'), 2),
            'overdue_invoices' => (int) $suppliers->sum('overdue_count'),
            'overdue_suppliers' => (int) $suppliers->filter(fn ($s) => $s['overdue_count'] > 0)->count(),
            'payable_now_amount' => round((float) $suppliers->sum('payable_now_amount'), 2),
            'payable_now_invoices' => (int) $suppliers->sum('payable_now_count'),
            'payable_now_suppliers' => (int) $suppliers->filter(fn ($s) => $s['payable_now_count'] > 0)->count(),
            'upcoming_7d_amount' => round((float) $suppliers->sum('upcoming_7d_amount'), 2),
            'upcoming_7d_invoices' => (int) $suppliers->sum('upcoming_7d_count'),
            'total_outstanding' => round((float) $suppliers->sum('total_outstanding'), 2),
            'total_invoices' => (int) $suppliers->sum('open_invoices_count'),
            'total_suppliers' => $suppliers->count(),
        ];

        return [
            'as_of' => $today->toDateString(),
            'range_label' => $empty['range_label'],
            'summary' => $summary,
            'suppliers' => $suppliers->all(),
        ];
    }

    public function TodaysDueCustomers($warehouse_id, array $array_warehouses_id, $from = null, $to = null): array
    {
        if (! Schema::hasColumn('sales', 'credit_due_date')) {
            return [];
        }

        $user = Auth::user();
        $view_records = $user->hasRecordView();
        $today = Carbon::today(config('app.timezone'))->toDateString();
        $start = ! empty($from) ? Carbon::parse($from)->toDateString() : $today;
        $end = ! empty($to) ? Carbon::parse($to)->toDateString() : $start;
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        $creditService = app(CustomerCreditService::class);
        $warehouseId = (int) $warehouse_id;

        $sales = Sale::with(['client:id,name,phone,code', 'warehouse:id,name'])
            ->whereNull('deleted_at')
            ->whereNotNull('credit_due_date')
            ->whereDate('credit_due_date', '>=', $start)
            ->whereDate('credit_due_date', '<=', $end)
            ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
            ->whereRaw('(GrandTotal - paid_amount) > 0.009')
            ->when(! $view_records, fn ($query) => $query->where('user_id', $user->id))
            ->when(
                $warehouseId !== 0,
                fn ($query) => $query->where('warehouse_id', $warehouseId),
                fn ($query) => $query->whereIn('warehouse_id', $array_warehouses_id)
            )
            ->orderBy('credit_due_date', 'asc')
            ->orderByDesc('id')
            ->get([
                'id',
                'Ref',
                'date',
                'client_id',
                'warehouse_id',
                'GrandTotal',
                'paid_amount',
                'payment_statut',
                'credit_due_date',
                'statut',
            ]);

        $grouped = [];

        foreach ($sales as $sale) {
            $outstanding = $creditService->outstandingForSale($sale);
            if ($outstanding <= 0.009) {
                continue;
            }

            $saleDueDate = Carbon::parse($sale->credit_due_date)->toDateString();
            $clientId = (int) $sale->client_id;
            if (! isset($grouped[$clientId])) {
                $grouped[$clientId] = [
                    'client_id' => $clientId,
                    'customer_name' => $sale->client?->name ?: 'Walk-in Customer',
                    'code' => $sale->client?->code ?: '',
                    'phone' => $sale->client?->phone ?: '-',
                    'due_date' => $saleDueDate,
                    'due_dates' => [],
                    'invoices_count' => 0,
                    'invoices' => [],
                    'invoice_total' => 0.0,
                    'paid_amount' => 0.0,
                    'due_balance' => 0.0,
                ];
            }

            if ($saleDueDate < $grouped[$clientId]['due_date']) {
                $grouped[$clientId]['due_date'] = $saleDueDate;
            }
            if (! in_array($saleDueDate, $grouped[$clientId]['due_dates'], true)) {
                $grouped[$clientId]['due_dates'][] = $saleDueDate;
            }

            $grouped[$clientId]['invoices_count']++;
            $grouped[$clientId]['invoices'][] = [
                'id' => (int) $sale->id,
                'reference' => (string) $sale->Ref,
                'due_date' => $saleDueDate,
                'due_amount' => round($outstanding, 2),
            ];
            $grouped[$clientId]['invoice_total'] = round($grouped[$clientId]['invoice_total'] + (float) $sale->GrandTotal, 2);
            $grouped[$clientId]['paid_amount'] = round($grouped[$clientId]['paid_amount'] + (float) $sale->paid_amount, 2);
            $grouped[$clientId]['due_balance'] = round($grouped[$clientId]['due_balance'] + $outstanding, 2);
        }

        return collect($grouped)
            ->map(function (array $row) {
                sort($row['due_dates']);

                return $row;
            })
            ->sort(function (array $a, array $b) {
                if ($a['due_balance'] === $b['due_balance']) {
                    return strcasecmp($a['customer_name'], $b['customer_name']);
                }

                return $b['due_balance'] <=> $a['due_balance'];
            })
            ->values()
            ->all();
    }

    private function DailySalesAndReturns($warehouse_id, array $array_warehouses_id, $from = null, $to = null): array
    {
        $user = Auth::user();
        $view_records = $user->hasRecordView();
        $start = $from ? Carbon::parse($from)->toDateString() : Carbon::today()->toDateString();
        $end = $to ? Carbon::parse($to)->toDateString() : Carbon::today()->toDateString();

        $sales = Sale::with(['client:id,name', 'user:id,firstname,lastname,username', 'salesAgent:id,name'])
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start, $end])
            ->when(! $view_records, fn ($query) => $query->where('user_id', $user->id))
            ->when(
                $warehouse_id !== 0,
                fn ($query) => $query->where('warehouse_id', $warehouse_id),
                fn ($query) => $query->whereIn('warehouse_id', $array_warehouses_id)
            )
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(function ($sale) {
                $userName = trim(($sale->user?->firstname ?? '').' '.($sale->user?->lastname ?? ''));

                return [
                    'id' => $sale->id,
                    'reference' => $sale->Ref,
                    'customer_name' => $sale->client?->name ?: 'Walk-in Customer',
                    'salesman' => $sale->salesAgent?->name ?: ($userName ?: ($sale->user?->username ?: '-')),
                    'total' => (float) $sale->GrandTotal,
                ];
            })->values();

        $returns = SaleReturn::with([
            'client:id,name',
            'user:id,firstname,lastname,username',
            'sale.salesAgent:id,name',
            'sale.user:id,firstname,lastname,username',
        ])
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start, $end])
            ->when(! $view_records, fn ($query) => $query->where('user_id', $user->id))
            ->when(
                $warehouse_id !== 0,
                fn ($query) => $query->where('warehouse_id', $warehouse_id),
                fn ($query) => $query->whereIn('warehouse_id', $array_warehouses_id)
            )
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(function ($return) {
                $returnUserName = trim(($return->user?->firstname ?? '').' '.($return->user?->lastname ?? ''));
                $saleUserName = trim(($return->sale?->user?->firstname ?? '').' '.($return->sale?->user?->lastname ?? ''));

                return [
                    'id' => $return->id,
                    'reference' => $return->Ref,
                    'customer_name' => $return->client?->name ?: 'Walk-in Customer',
                    'salesman' => $return->sale?->salesAgent?->name
                        ?: ($returnUserName ?: ($return->user?->username ?: ($saleUserName ?: ($return->sale?->user?->username ?: '-')))),
                    'total' => (float) $return->GrandTotal,
                ];
            })->values();

        return ['sales' => $sales, 'returns' => $returns];
    }

    private function DailyPurchasesAndReturns($warehouse_id, array $array_warehouses_id, $from = null, $to = null): array
    {
        $user = Auth::user();
        $view_records = $user->hasRecordView();
        $start = $from ? Carbon::parse($from)->toDateString() : Carbon::today()->toDateString();
        $end = $to ? Carbon::parse($to)->toDateString() : Carbon::today()->toDateString();

        $purchases = Purchase::with(['provider:id,name', 'user:id,firstname,lastname,username'])
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start, $end])
            ->when(! $view_records, fn ($query) => $query->where('user_id', $user->id))
            ->when(
                $warehouse_id !== 0,
                fn ($query) => $query->where('warehouse_id', $warehouse_id),
                fn ($query) => $query->whereIn('warehouse_id', $array_warehouses_id)
            )
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(function ($purchase) {
                $userName = trim(($purchase->user?->firstname ?? '').' '.($purchase->user?->lastname ?? ''));

                return [
                    'id' => $purchase->id,
                    'reference' => $purchase->Ref,
                    'supplier_name' => $purchase->provider?->name ?: '-',
                    'user_name' => $userName ?: ($purchase->user?->username ?: '-'),
                    'total' => (float) $purchase->GrandTotal,
                ];
            })->values();

        $returns = PurchaseReturn::with(['provider:id,name', 'user:id,firstname,lastname,username'])
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start, $end])
            ->when(! $view_records, fn ($query) => $query->where('user_id', $user->id))
            ->when(
                $warehouse_id !== 0,
                fn ($query) => $query->where('warehouse_id', $warehouse_id),
                fn ($query) => $query->whereIn('warehouse_id', $array_warehouses_id)
            )
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(function ($return) {
                $userName = trim(($return->user?->firstname ?? '').' '.($return->user?->lastname ?? ''));

                return [
                    'id' => $return->id,
                    'reference' => $return->Ref,
                    'supplier_name' => $return->provider?->name ?: '-',
                    'user_name' => $userName ?: ($return->user?->username ?: '-'),
                    'total' => (float) $return->GrandTotal,
                ];
            })->values();

        return ['purchases' => $purchases, 'returns' => $returns];
    }

    // ----------------- Sales Chart js -----------------------\\

    public function SalesChart($warehouse_id, $array_warehouses_id, $from = null, $to = null)
    {
        $user = Auth::user();
        // New way: Check user's record_view field (user-level boolean)
        // Backward compatibility: If record_view is null, fall back to role permission check
        $view_records = $user->hasRecordView();
        $is_all_warehouses = $user->is_all_warehouses;
        // If the user is restricted, fetch their assigned warehouse IDs once and reuse below.
        if (! $is_all_warehouses) {
            $warehouse_ids = UserWarehouse::where('user_id', $user->id)
                ->pluck('warehouse_id')
                ->toArray();
        }

        // Determine date window: either custom [from, to] or default last 7 days
        if (! empty($from) && ! empty($to)) {
            $start = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->endOfDay();
        } else {
            $end = Carbon::today()->endOfDay();
            $start = $end->copy()->subDays(6)->startOfDay();
        }

        // Build an array of the dates we want to show, oldest first
        $dates = collect();
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $date = $cursor->format('Y-m-d');
            $dates->put($date, 0);
            $cursor->addDay();
        }

        // Get the sales counts within the same window used for the dashboard filter
        $sales = Sale::whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where('deleted_at', '=', null)
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('warehouse_id', $array_warehouses_id);
                }
            })
            ->groupBy(DB::raw("DATE_FORMAT(date,'%Y-%m-%d')"))
            ->orderBy('date', 'asc')
            ->get([
                DB::raw(DB::raw("DATE_FORMAT(date,'%Y-%m-%d') as date")),
                DB::raw('SUM(GrandTotal) AS count'),
            ])
            ->pluck('count', 'date');

        // Merge the two collections;
        $dates = $dates->merge($sales);

        $data = [];
        $days = [];
        foreach ($dates as $key => $value) {
            $data[] = $value;
            $days[] = $key;
        }

        return response()->json(['data' => $data, 'days' => $days]);

    }

    // ----------------- Purchases Chart -----------------------\\

    public function PurchasesChart($warehouse_id, $array_warehouses_id, $from = null, $to = null)
    {

        $user = Auth::user();
        // New way: Check user's record_view field (user-level boolean)
        // Backward compatibility: If record_view is null, fall back to role permission check
        $view_records = $user->hasRecordView();
        $is_all_warehouses = $user->is_all_warehouses;
        // If the user is restricted, fetch their assigned warehouse IDs once and reuse below.
        if (! $is_all_warehouses) {
            $warehouse_ids = UserWarehouse::where('user_id', $user->id)
                ->pluck('warehouse_id')
                ->toArray();
        }

        // Determine date window: either custom [from, to] or default last 7 days
        if (! empty($from) && ! empty($to)) {
            $start = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->endOfDay();
        } else {
            $end = Carbon::today()->endOfDay();
            $start = $end->copy()->subDays(6)->startOfDay();
        }

        // Build an array of the dates we want to show, oldest first
        $dates = collect();
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $date = $cursor->format('Y-m-d');
            $dates->put($date, 0);
            $cursor->addDay();
        }

        // Get the purchases counts within the same window used for the dashboard filter
        $purchases = Purchase::whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where('deleted_at', '=', null)
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('warehouse_id', $array_warehouses_id);
                }
            })
            ->groupBy(DB::raw("DATE_FORMAT(date,'%Y-%m-%d')"))
            ->orderBy('date', 'asc')
            ->get([
                DB::raw(DB::raw("DATE_FORMAT(date,'%Y-%m-%d') as date")),
                DB::raw('SUM(GrandTotal) AS count'),
            ])
            ->pluck('count', 'date');

        // Merge the two collections;
        $dates = $dates->merge($purchases);

        $data = [];
        $days = [];
        foreach ($dates as $key => $value) {
            $data[] = $value;
            $days[] = $key;
        }

        return response()->json(['data' => $data, 'days' => $days]);

    }

    // -------------------- Get Top 5 Customers -------------\\

    public function TopCustomers($warehouse_id, $array_warehouses_id)
    {
        $user = Auth::user();
        // New way: Check user's record_view field (user-level boolean)
        // Backward compatibility: If record_view is null, fall back to role permission check
        $view_records = $user->hasRecordView();
        $is_all_warehouses = $user->is_all_warehouses;
        // If the user is restricted, fetch their assigned warehouse IDs once and reuse below.
        if (! $is_all_warehouses) {
            $warehouse_ids = UserWarehouse::where('user_id', $user->id)
                ->pluck('warehouse_id')
                ->toArray();
        }

        $data = Sale::whereBetween('date', [
            Carbon::now()->startOfMonth(),
            Carbon::now()->endOfMonth(),
        ])->where('sales.deleted_at', '=', null)
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('sales.user_id', '=', Auth::user()->id);
                }
            })

            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('sales.warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('sales.warehouse_id', $array_warehouses_id);
                }
            })

            ->join('clients', 'sales.client_id', '=', 'clients.id')
            ->select(DB::raw('clients.name'), DB::raw('count(*) as value'))
            ->groupBy('clients.name')
            ->orderBy('value', 'desc')
            ->take(5)
            ->get();

        return response()->json($data);
    }

    // -------------------- Get Top 5 Products This YEAR -------------\\

    public function Top_Products_Year($warehouse_id, $array_warehouses_id)
    {

        $user = Auth::user();
        // New way: Check user's record_view field (user-level boolean)
        // Backward compatibility: If record_view is null, fall back to role permission check
        $view_records = $user->hasRecordView();
        $is_all_warehouses = $user->is_all_warehouses;
        // If the user is restricted, fetch their assigned warehouse IDs once and reuse below.
        if (! $is_all_warehouses) {
            $warehouse_ids = UserWarehouse::where('user_id', $user->id)
                ->pluck('warehouse_id')
                ->toArray();
        }

        $products = SaleDetail::join('sales', 'sale_details.sale_id', '=', 'sales.id')
            ->join('products', 'sale_details.product_id', '=', 'products.id')
            ->whereNull('sales.deleted_at')
            ->whereBetween('sale_details.date', [
                Carbon::now()->startOfYear(),
                Carbon::now()->endOfYear(),
            ])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('sales.user_id', '=', Auth::user()->id);
                }
            })

            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('sales.warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('sales.warehouse_id', $array_warehouses_id);
                }
            })
            ->select(
                DB::raw('products.name as name'),
                DB::raw('count(*) as value'),
            )
            ->groupBy('products.name')
            ->orderBy('value', 'desc')
            ->take(5)
            ->get();

        return response()->json($products);
    }

    // -------------------- General Report dashboard -------------\\

    public function report_dashboard($request, $warehouse_id, $array_warehouses_id)
    {

        $user = Auth::user();
        // New way: Check user's record_view field (user-level boolean)
        // Backward compatibility: If record_view is null, fall back to role permission check
        $view_records = $user->hasRecordView();
        

        // top selling product this month
        $products = SaleDetail::join('sales', 'sale_details.sale_id', '=', 'sales.id')
            ->join('products', 'sale_details.product_id', '=', 'products.id')
            ->whereNull('sales.deleted_at')
            ->whereBetween('sale_details.date', [
                Carbon::now()->startOfMonth(),
                Carbon::now()->endOfMonth(),
            ])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('sales.user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('sales.warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('sales.warehouse_id', $array_warehouses_id);
                }
            })
            ->select(
                DB::raw('products.name as name'),
                DB::raw('count(*) as total_sales'),
                DB::raw('sum(total) as total'),
            )
            ->groupBy('products.name')
            ->orderBy('total_sales', 'desc')
            ->take(5)
            ->get();

        // Stock Alerts
        $product_warehouse_data = product_warehouse::with('warehouse', 'product', 'productVariant')
            ->join('products', 'product_warehouse.product_id', '=', 'products.id')
            ->where('manage_stock', true)
            ->whereRaw('qte <= stock_alert')
            ->where('product_warehouse.deleted_at', null)
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('product_warehouse.warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('product_warehouse.warehouse_id', $array_warehouses_id);
                }
            })
            ->take('5')->get();

        $stock_alert = [];
        if ($product_warehouse_data->isNotEmpty()) {

            foreach ($product_warehouse_data as $product_warehouse) {
                if ($product_warehouse->qte <= $product_warehouse['product']->stock_alert) {
                    if ($product_warehouse->product_variant_id !== null) {
                        $item['code'] = $product_warehouse['productVariant']->name.'-'.$product_warehouse['product']->code;
                    } else {
                        $item['code'] = $product_warehouse['product']->code;
                    }
                    $item['quantity'] = $product_warehouse->qte;
                    $item['name'] = $product_warehouse['product']->name;
                    $item['warehouse'] = $product_warehouse['warehouse']->name;
                    $item['stock_alert'] = $product_warehouse['product']->stock_alert;
                    $stock_alert[] = $item;
                }
            }

        }

        // ---------------- sales + payments (for due) -------------

        $salesBase = Sale::where('deleted_at', '=', null)
            ->whereBetween('date', [$request->from, $request->to])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('warehouse_id', $array_warehouses_id);
                }
            });

        $salesAgg = (clone $salesBase)
            ->select(
                DB::raw('COALESCE(SUM(GrandTotal),0) AS total'),
                DB::raw('COALESCE(SUM(paid_amount),0) AS paid')
            )
            ->first();

        $today_sales_total = (float) ($salesAgg->total ?? 0);
        $today_sales_paid = (float) ($salesAgg->paid ?? 0);
        $today_sales_due_amount = $today_sales_total - $today_sales_paid;

        /**
         * 🔹 Completed sales only
        */
        $completedSalesTotal = (clone $salesBase)
            ->where('statut', 'completed')
            ->sum('GrandTotal');

        // Return raw numeric values for frontend price formatting
        $data['today_sales'] = $today_sales_total;
        $data['sales_due'] = $today_sales_due_amount;

        // --------------- return_sales

        $return_sales_total = SaleReturn::where('deleted_at', '=', null)
            ->whereBetween('date', [$request->from, $request->to])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('warehouse_id', $array_warehouses_id);
                }
            })
            ->sum('GrandTotal');

        // Return raw numeric value for frontend price formatting
        $data['return_sales'] = (float) $return_sales_total;

        // ------------------- purchases + payments (for due) ------

        $purchasesBase = Purchase::where('deleted_at', '=', null)
            ->whereBetween('date', [$request->from, $request->to])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('warehouse_id', $array_warehouses_id);
                }
            });

        $purchasesAgg = (clone $purchasesBase)
            ->select(
                DB::raw('COALESCE(SUM(GrandTotal),0) AS total'),
                DB::raw('COALESCE(SUM(paid_amount),0) AS paid')
            )
            ->first();

        $today_purchases_total = (float) ($purchasesAgg->total ?? 0);
        $today_purchases_paid = (float) ($purchasesAgg->paid ?? 0);
        $today_purchases_due_amount = $today_purchases_total - $today_purchases_paid;

        // Return raw numeric values for frontend price formatting
        $data['today_purchases'] = $today_purchases_total;
        $data['purchase_due'] = $today_purchases_due_amount;

        // ------------------------- return_purchases --------------

        $return_purchases_total = PurchaseReturn::where('deleted_at', '=', null)
            ->whereBetween('date', [$request->from, $request->to])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('warehouse_id', $array_warehouses_id);
                }
            })
            ->sum('GrandTotal');

        $data['return_purchases'] = (float) $return_purchases_total;

        // ------------------------- today invoices (count) --------

        $data['today_invoices'] = Sale::where('deleted_at', '=', null)
            ->whereBetween('date', [$request->from, $request->to])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('warehouse_id', $array_warehouses_id);
                }
            })
            ->count();

        // ------------------------- today profit (ProfitNet FIFO) ------------------
        // Use same ProfitNet (FIFO) logic as the Profit & Loss report:
        // profit_fifo = salesSum - COGS_FIFO - expenses

        $expenses_total = Expense::where('deleted_at', '=', null)
            ->whereBetween('date', [$request->from, $request->to])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('warehouse_id', $array_warehouses_id);
                }
            })
            ->sum('amount');

        // COGS using fast FIFO helper shared with Profit & Loss report
        $cogsPack = $this->calcCogsAndAvgCostFast($request->from, $request->to, (int) $warehouse_id, $array_warehouses_id);
        $cogsFIFO = (float) ($cogsPack['fifo'] ?? 0.0);

        $today_profit_numeric = $completedSalesTotal - $cogsFIFO - $expenses_total;
        // Return raw numeric value for frontend price formatting
        $data['today_profit'] = $today_profit_numeric;

        $last_sales = [];

        // last sales
        $Sales = Sale::with('details', 'client', 'facture', 'warehouse')->where('deleted_at', '=', null)
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('warehouse_id', $array_warehouses_id);
                }
            })
            ->orderBy('id', 'desc')
            ->take(5)
            ->get();

        foreach ($Sales as $Sale) {

            $item_sale['Ref'] = $Sale['Ref'];
            $item_sale['statut'] = $Sale['statut'];
            $item_sale['client_name'] = $Sale['client']['name'];
            $item_sale['warehouse_name'] = $Sale['warehouse']['name'];
            $item_sale['GrandTotal'] = $Sale['GrandTotal'];
            $item_sale['paid_amount'] = $Sale['paid_amount'];
            $item_sale['due'] = $Sale['GrandTotal'] - $Sale['paid_amount'];
            $item_sale['payment_status'] = $Sale['payment_statut'];

            $last_sales[] = $item_sale;
        }

        return response()->json([
            'products' => $products,
            'stock_alert' => $stock_alert,
            'report' => $data,
            'last_sales' => $last_sales,
        ]);

    }

    // ----------------- Payment Chart js -----------------------\\

    public function Payment_chart($warehouse_id, $array_warehouses_id, $from = null, $to = null)
    {

        $user = Auth::user();
        // New way: Check user's record_view field (user-level boolean)
        // Backward compatibility: If record_view is null, fall back to role permission check
        $view_records = $user->hasRecordView();

        // Determine date window: either custom [from, to] or default last 7 days
        if (! empty($from) && ! empty($to)) {
            $start = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->endOfDay();
        } else {
            $end = Carbon::today()->endOfDay();
            $start = $end->copy()->subDays(6)->startOfDay();
        }

        // Build an array of the dates we want to show, oldest first
        $dates = collect();
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $date = $cursor->format('Y-m-d');
            $dates->put($date, 0);
            $cursor->addDay();
        }

        // Get the sales counts
        $Payment_Sale = PaymentSale::with('sale')
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->whereHas('sale', function ($q) use ($warehouse_id) {
                        $q->where('warehouse_id', $warehouse_id)->whereNull('deleted_at');
                    });
                } else {
                    return $query->whereHas('sale', function ($q) use ($array_warehouses_id) {
                        $q->whereIn('warehouse_id', $array_warehouses_id)->whereNull('deleted_at');
                    });

                }
            })
            ->groupBy(DB::raw("DATE_FORMAT(date,'%Y-%m-%d')"))
            ->orderBy('date', 'asc')
            ->get([
                DB::raw(DB::raw("DATE_FORMAT(date,'%Y-%m-%d') as date")),
                DB::raw('SUM(montant) AS count'),
            ])
            ->pluck('count', 'date');

        $Payment_Sale_Returns = PaymentSaleReturns::with('SaleReturn')
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->whereHas('SaleReturn', function ($q) use ($warehouse_id) {
                        $q->where('warehouse_id', $warehouse_id)->whereNull('deleted_at');
                    });
                } else {
                    return $query->whereHas('SaleReturn', function ($q) use ($array_warehouses_id) {
                        $q->whereIn('warehouse_id', $array_warehouses_id)->whereNull('deleted_at');
                    });

                }
            })
            ->groupBy(DB::raw("DATE_FORMAT(date,'%Y-%m-%d')"))
            ->orderBy('date', 'asc')
            ->get([
                DB::raw(DB::raw("DATE_FORMAT(date,'%Y-%m-%d') as date")),
                DB::raw('SUM(montant) AS count'),
            ])
            ->pluck('count', 'date');

        $Payment_Purchases = PaymentPurchase::with('purchase')
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->whereHas('purchase', function ($q) use ($warehouse_id) {
                        $q->where('warehouse_id', $warehouse_id)->whereNull('deleted_at');
                    });
                } else {
                    return $query->whereHas('purchase', function ($q) use ($array_warehouses_id) {
                        $q->whereIn('warehouse_id', $array_warehouses_id)->whereNull('deleted_at');
                    });

                }
            })
            ->groupBy(DB::raw("DATE_FORMAT(date,'%Y-%m-%d')"))
            ->orderBy('date', 'asc')
            ->get([
                DB::raw(DB::raw("DATE_FORMAT(date,'%Y-%m-%d') as date")),
                DB::raw('SUM(montant) AS count'),
            ])
            ->pluck('count', 'date');

        $Payment_Purchase_Returns = PaymentPurchaseReturns::with('PurchaseReturn')
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->whereHas('PurchaseReturn', function ($q) use ($warehouse_id) {
                        $q->where('warehouse_id', $warehouse_id)->whereNull('deleted_at');
                    });
                } else {
                    return $query->whereHas('PurchaseReturn', function ($q) use ($array_warehouses_id) {
                        $q->whereIn('warehouse_id', $array_warehouses_id)->whereNull('deleted_at');
                    });

                }
            })
            ->groupBy(DB::raw("DATE_FORMAT(date,'%Y-%m-%d')"))
            ->orderBy('date', 'asc')
            ->get([
                DB::raw(DB::raw("DATE_FORMAT(date,'%Y-%m-%d') as date")),
                DB::raw('SUM(montant) AS count'),
            ])
            ->pluck('count', 'date');

        $Payment_Expense = Expense::whereNull('deleted_at')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->where('warehouse_id', $warehouse_id);
                } else {
                    return $query->whereIn('warehouse_id', $array_warehouses_id);
                }
            })
            ->groupBy(DB::raw("DATE_FORMAT(date,'%Y-%m-%d')"))
            ->orderBy('date', 'asc')
            ->get([
                DB::raw(DB::raw("DATE_FORMAT(date,'%Y-%m-%d') as date")),
                DB::raw('SUM(amount) AS count'),
            ])
            ->pluck('count', 'date');

        $paymen_recieved = $this->array_merge_numeric_values($Payment_Sale, $Payment_Purchase_Returns);
        $payment_sent = $this->array_merge_numeric_values($Payment_Purchases, $Payment_Sale_Returns, $Payment_Expense);

        $dates_recieved = $dates->merge($paymen_recieved);
        $dates_sent = $dates->merge($payment_sent);

        $data_recieved = [];
        $data_sent = [];
        $days = [];
        foreach ($dates_recieved as $key => $value) {
            $data_recieved[] = $value;
            $days[] = $key;
        }

        foreach ($dates_sent as $key => $value) {
            $data_sent[] = $value;
        }

        return response()->json([
            'payment_sent' => $data_sent,
            'payment_received' => $data_recieved,
            'days' => $days,
        ]);

    }

    // ----------------- array merge -----------------------\\

    public function array_merge_numeric_values()
    {
        $arrays = func_get_args();
        $merged = [];
        foreach ($arrays as $array) {
            foreach ($array as $key => $value) {
                if (! is_numeric($value)) {
                    continue;
                }
                if (! isset($merged[$key])) {
                    $merged[$key] = $value;
                } else {
                    $merged[$key] += $value;
                }
            }
        }

        return $merged;
    }

    // ----------------- Sales by Payment -----------------------\\
    //
    // Return ALL payment methods with their sales amounts and percentages
    // for the selected date range + warehouse filter.
    public function SalesByPayment($warehouse_id, $array_warehouses_id, $from = null, $to = null)
    {
        $user = Auth::user();
        $view_records = $user->hasRecordView();

        // Determine date window: either custom [from, to] or default last 7 days
        if (! empty($from) && ! empty($to)) {
            $start = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->endOfDay();
        } else {
            $end = Carbon::today()->endOfDay();
            $start = $end->copy()->subDays(6)->startOfDay();
        }

        // Fetch all active payment methods (we will show every one of them)
        $paymentMethods = \App\Models\PaymentMethod::where('deleted_at', '=', null)
            ->get(['id', 'name']);

        // Base result keyed by payment_method_id so that every method is present,
        // even if it has 0 sales in the selected period.
        $result = [];
        foreach ($paymentMethods as $pm) {
            $result[$pm->id] = [
                'name'   => $pm->name,
                'amount' => 0.0,
            ];
        }

        // Get sales payments grouped by payment method
        $payments = PaymentSale::with('sale', 'payment_method')
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where(function ($query) use ($view_records) {
                if (! $view_records) {
                    return $query->where('user_id', '=', Auth::user()->id);
                }
            })
            ->where(function ($query) use ($warehouse_id, $array_warehouses_id) {
                if ($warehouse_id !== 0) {
                    return $query->whereHas('sale', function ($q) use ($warehouse_id) {
                        $q->where('warehouse_id', $warehouse_id)
                          ->where('deleted_at', '=', null);
                    });
                } else {
                    return $query->whereHas('sale', function ($q) use ($array_warehouses_id) {
                        $q->whereIn('warehouse_id', $array_warehouses_id)
                          ->where('deleted_at', '=', null);
                    });
                }
            })
            ->whereNotNull('payment_method_id')
            ->select(
                'payment_method_id',
                DB::raw('SUM(montant) as amount')
            )
            ->groupBy('payment_method_id')
            ->get();

        // Aggregate amounts per payment method id
        foreach ($payments as $payment) {
            $id = $payment->payment_method_id;
            if (isset($result[$id])) {
                $result[$id]['amount'] += (float) $payment->amount;
            }
        }

        // Calculate grand total to derive percentages
        $total = 0.0;
        foreach ($result as $entry) {
            $total += (float) $entry['amount'];
        }

        // Assign colors in a simple repeating palette so the existing
        // frontend CSS dot/progress classes continue to work.
        $colorPalette = ['orange', 'blue', 'green', 'grey'];
        $formattedResult = [];
        $index = 0;

        foreach ($result as $entry) {
            $amount = (float) $entry['amount'];
            $percentage = $total > 0 ? round(($amount / $total) * 100, 0) : 0;
            $color = $colorPalette[$index % count($colorPalette)];

            $formattedResult[] = [
                'name'       => $entry['name'],
                'amount'     => $amount,
                'percentage' => (int) $percentage,
                'color'      => $color,
            ];

            $index++;
        }

        return $formattedResult;
    }

    // ----------------- Stock Value -----------------------\\

    public function StockValue($warehouse_id, $array_warehouses_id)
    {
        $user = Auth::user();
        $view_records = $user->hasRecordView();

        // Build warehouse filter
        $warehouseFilter = function ($query) use ($warehouse_id, $array_warehouses_id) {
            if ($warehouse_id !== 0) {
                return $query->where('product_warehouse.warehouse_id', $warehouse_id);
            } else {
                return $query->whereIn('product_warehouse.warehouse_id', $array_warehouses_id);
            }
        };

        // Calculate stock value by cost
        $stockByCost = product_warehouse::join('products', 'product_warehouse.product_id', '=', 'products.id')
            ->leftJoin('product_variants', function ($join) {
                $join->on('product_warehouse.product_variant_id', '=', 'product_variants.id')
                     ->where('products.is_variant', '=', 1);
            })
            ->where('product_warehouse.deleted_at', '=', null)
            ->where('products.deleted_at', '=', null)
            ->where('product_warehouse.qte', '>', 0)
            ->where(function ($query) use ($warehouseFilter) {
                $warehouseFilter($query);
            })
            ->select(DB::raw('SUM(
                CASE 
                    WHEN products.is_variant = 1 AND product_variants.id IS NOT NULL 
                    THEN product_warehouse.qte * COALESCE(product_variants.cost, 0)
                    ELSE product_warehouse.qte * COALESCE(products.cost, 0)
                END
            ) as total_value'))
            ->first();

        // Calculate stock value by retail (price)
        $stockByRetail = product_warehouse::join('products', 'product_warehouse.product_id', '=', 'products.id')
            ->leftJoin('product_variants', function ($join) {
                $join->on('product_warehouse.product_variant_id', '=', 'product_variants.id')
                     ->where('products.is_variant', '=', 1);
            })
            ->where('product_warehouse.deleted_at', '=', null)
            ->where('products.deleted_at', '=', null)
            ->where('product_warehouse.qte', '>', 0)
            ->where(function ($query) use ($warehouseFilter) {
                $warehouseFilter($query);
            })
            ->select(DB::raw('SUM(
                CASE 
                    WHEN products.is_variant = 1 AND product_variants.id IS NOT NULL 
                    THEN product_warehouse.qte * COALESCE(product_variants.price, 0)
                    ELSE product_warehouse.qte * COALESCE(products.price, 0)
                END
            ) as total_value'))
            ->first();

        // Calculate stock value by wholesale
        $stockByWholesale = product_warehouse::join('products', 'product_warehouse.product_id', '=', 'products.id')
            ->leftJoin('product_variants', function ($join) {
                $join->on('product_warehouse.product_variant_id', '=', 'product_variants.id')
                     ->where('products.is_variant', '=', 1);
            })
            ->where('product_warehouse.deleted_at', '=', null)
            ->where('products.deleted_at', '=', null)
            ->where('product_warehouse.qte', '>', 0)
            ->where(function ($query) use ($warehouseFilter) {
                $warehouseFilter($query);
            })
            ->select(DB::raw('SUM(
                CASE 
                    WHEN products.is_variant = 1 AND product_variants.id IS NOT NULL 
                    THEN product_warehouse.qte * COALESCE(product_variants.wholesale, product_variants.price, 0)
                    ELSE product_warehouse.qte * COALESCE(products.wholesale_price, products.price, 0)
                END
            ) as total_value'))
            ->first();

        return [
            'by_cost' => (float) ($stockByCost->total_value ?? 0),
            'by_retail' => (float) ($stockByRetail->total_value ?? 0),
            'by_wholesale' => (float) ($stockByWholesale->total_value ?? 0),
        ];
    }

    /**
     * Real-time sales counter: today's count, total, last sale, hourly breakdown,
     * recent sales, top products, payment-status split and yesterday's total for trend.
     */
    public function real_time_sales_counter_data(Request $request)
    {
        $user = Auth::user();
        $role = $user->roles()->first();
        if (!$role || !$role->inRole('real_time_sales_counter')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $view_records = $user->hasRecordView();
        $is_all_warehouses = $user->is_all_warehouses;
        $array_warehouses_id = $is_all_warehouses
            ? Warehouse::where('deleted_at', null)->pluck('id')->toArray()
            : UserWarehouse::where('user_id', $user->id)->pluck('warehouse_id')->toArray();

        $warehouse_id = (int) ($request->warehouse_id ?? 0);
        if ($warehouse_id !== 0 && !in_array($warehouse_id, $array_warehouses_id, true)) {
            $warehouse_id = 0;
        }

        $todayStart = Carbon::today()->startOfDay();
        $todayEnd = Carbon::today()->endOfDay();
        $yesterdayStart = Carbon::yesterday()->startOfDay();
        $yesterdayEnd = Carbon::yesterday()->endOfDay();

        $applyScope = function ($query) use ($view_records, $warehouse_id, $array_warehouses_id) {
            $query->where('sales.deleted_at', null)
                ->where(function ($q) use ($view_records) {
                    if (!$view_records) {
                        $q->where('sales.user_id', Auth::id());
                    }
                })
                ->where(function ($q) use ($warehouse_id, $array_warehouses_id) {
                    if ($warehouse_id !== 0) {
                        $q->where('sales.warehouse_id', $warehouse_id);
                    } else {
                        $q->whereIn('sales.warehouse_id', $array_warehouses_id);
                    }
                });
            return $query;
        };

        $todayBase = Sale::query()->whereBetween('sales.date', [$todayStart, $todayEnd]);
        $applyScope($todayBase);

        $todayCount = (clone $todayBase)->count();
        $todayTotal = (float) ((clone $todayBase)->sum('GrandTotal') ?? 0);

        $paidTotal = (float) ((clone $todayBase)->sum('paid_amount') ?? 0);
        $dueTotal = max(0, $todayTotal - $paidTotal);

        $statusCounts = (clone $todayBase)
            ->select('payment_statut', DB::raw('count(*) as c'))
            ->groupBy('payment_statut')
            ->pluck('c', 'payment_statut');

        $lastSale = (clone $todayBase)
            ->orderBy('sales.date', 'desc')
            ->orderBy('sales.id', 'desc')
            ->first();

        $lastSaleAt = null;
        if ($lastSale) {
            $lastSaleAt = $lastSale->date
                ? Carbon::parse($lastSale->date)->toIso8601String()
                : ($lastSale->created_at ? $lastSale->created_at->toIso8601String() : null);
        }

        $hourlyRows = (clone $todayBase)
            ->select(
                DB::raw('HOUR(sales.date) as hour'),
                DB::raw('count(*) as count'),
                DB::raw('COALESCE(SUM(GrandTotal),0) as total')
            )
            ->groupBy(DB::raw('HOUR(sales.date)'))
            ->get();

        $hourly = [];
        for ($h = 0; $h < 24; $h++) {
            $hourly[$h] = ['hour' => $h, 'count' => 0, 'total' => 0.0];
        }
        foreach ($hourlyRows as $row) {
            $h = (int) $row->hour;
            if ($h >= 0 && $h < 24) {
                $hourly[$h]['count'] = (int) $row->count;
                $hourly[$h]['total'] = (float) $row->total;
            }
        }

        $recentSalesQuery = (clone $todayBase)
            ->leftJoin('clients', 'sales.client_id', '=', 'clients.id')
            ->leftJoin('warehouses', 'sales.warehouse_id', '=', 'warehouses.id')
            ->orderBy('sales.date', 'desc')
            ->orderBy('sales.id', 'desc')
            ->limit(10)
            ->get([
                'sales.id',
                'sales.Ref',
                'sales.date',
                'sales.GrandTotal',
                'sales.paid_amount',
                'sales.payment_statut',
                'sales.is_pos',
                'clients.name as client_name',
                'warehouses.name as warehouse_name',
            ]);

        $recentSales = $recentSalesQuery->map(function ($s) {
            $grand = (float) $s->GrandTotal;
            $paid = (float) $s->paid_amount;
            return [
                'id' => $s->id,
                'ref' => $s->Ref,
                'date' => $s->date ? Carbon::parse($s->date)->toIso8601String() : null,
                'grand_total' => $grand,
                'paid_amount' => $paid,
                'due_amount' => max(0, $grand - $paid),
                'payment_status' => $s->payment_statut,
                'is_pos' => (int) $s->is_pos,
                'client_name' => $s->client_name,
                'warehouse_name' => $s->warehouse_name,
            ];
        });

        $todaySaleIds = (clone $todayBase)->pluck('sales.id');
        $topProducts = collect();
        if ($todaySaleIds->isNotEmpty()) {
            $topProducts = SaleDetail::leftJoin('products', 'sale_details.product_id', '=', 'products.id')
                ->whereIn('sale_details.sale_id', $todaySaleIds)
                ->select(
                    'products.id as product_id',
                    'products.name as product_name',
                    DB::raw('SUM(sale_details.quantity) as quantity'),
                    DB::raw('SUM(sale_details.total) as total')
                )
                ->groupBy('products.id', 'products.name')
                ->orderByDesc('quantity')
                ->limit(5)
                ->get()
                ->map(function ($r) {
                    return [
                        'product_id' => $r->product_id,
                        'product_name' => $r->product_name ?: '-',
                        'quantity' => (float) $r->quantity,
                        'total' => (float) $r->total,
                    ];
                });
        }

        $yesterdayBase = Sale::query()->whereBetween('sales.date', [$yesterdayStart, $yesterdayEnd]);
        $applyScope($yesterdayBase);
        $yesterdayTotal = (float) ($yesterdayBase->sum('GrandTotal') ?? 0);

        // Per-warehouse breakdown for the "Sales by Location" panel.
        // Reuses $todayBase (already scoped by user permissions and the
        // optional warehouse_id filter) so a cashier with limited access
        // only sees branches they're allowed to view.
        $salesByLocation = (clone $todayBase)
            ->leftJoin('warehouses', 'sales.warehouse_id', '=', 'warehouses.id')
            ->select(
                'sales.warehouse_id',
                'warehouses.name as warehouse_name',
                DB::raw('COUNT(*) as total_invoice'),
                DB::raw('COALESCE(SUM(sales.GrandTotal),0) as amount'),
                DB::raw('MAX(sales.date) as last_sale')
            )
            ->groupBy('sales.warehouse_id', 'warehouses.name')
            ->orderByDesc('amount')
            ->get()
            ->map(function ($r) {
                return [
                    'warehouse_id' => $r->warehouse_id,
                    'name' => $r->warehouse_name ?: '—',
                    'total_invoice' => (int) $r->total_invoice,
                    'amount' => (float) $r->amount,
                    'last_sale' => $r->last_sale ? Carbon::parse($r->last_sale)->toIso8601String() : null,
                ];
            });

        $warehouses = Warehouse::where('deleted_at', null)
            ->whereIn('id', $array_warehouses_id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'today_count' => $todayCount,
            'today_total' => $todayTotal,
            'today_paid' => $paidTotal,
            'today_due' => $dueTotal,
            'last_sale_at' => $lastSaleAt,
            'yesterday_total' => $yesterdayTotal,
            'payment_status_counts' => [
                'paid' => (int) ($statusCounts['paid'] ?? 0),
                'partial' => (int) ($statusCounts['partial'] ?? 0),
                'unpaid' => (int) ($statusCounts['unpaid'] ?? 0),
            ],
            'hourly' => array_values($hourly),
            'recent_sales' => $recentSales,
            'top_products' => $topProducts,
            'sales_by_location' => $salesByLocation,
            'warehouses' => $warehouses,
            'selected_warehouse_id' => $warehouse_id,
            'server_time' => Carbon::now()->toIso8601String(),
        ]);
    }

    public function pendingSaleOrders(Request $request)
    {
        $user = $request->user('api') ?: Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $hasAllWarehouses = (int) ($user->role_id ?? 0) === 1 || (bool) $user->is_all_warehouses;
        $allowedWarehouseIds = $hasAllWarehouses
            ? null
            : UserWarehouse::where('user_id', $user->id)->pluck('warehouse_id')->map(fn ($id) => (int) $id)->all();

        $warehouseId = $request->filled('warehouse_id') && (int) $request->input('warehouse_id') > 0
            ? (int) $request->input('warehouse_id')
            : null;
        if ($warehouseId && $allowedWarehouseIds !== null && ! in_array($warehouseId, $allowedWarehouseIds, true)) {
            $warehouseId = $allowedWarehouseIds[0] ?? null;
        }

        $search = trim((string) $request->input('search', ''));
        $searchBy = (string) $request->input('search_by', 'all'); // all | product | customer
        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 20, 50], true)) {
            $perPage = 10;
        }
        $page = max(1, (int) $request->input('page', 1));

        $query = DB::table('sales')
            ->join('clients', 'clients.id', '=', 'sales.client_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'sales.warehouse_id')
            ->whereNull('sales.deleted_at')
            ->where('sales.statut', 'ordered')
            ->where(function ($q) {
                $q->whereNull('sales.shipping_status')
                    ->orWhereNotIn('sales.shipping_status', ['shipped', 'delivered']);
            });

        if ($warehouseId) {
            $query->where('sales.warehouse_id', $warehouseId);
        } elseif ($allowedWarehouseIds !== null) {
            $query->whereIn('sales.warehouse_id', empty($allowedWarehouseIds) ? [-1] : $allowedWarehouseIds);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            if ($searchBy === 'product') {
                $query->whereExists(function ($sub) use ($like) {
                    $sub->select(DB::raw(1))
                        ->from('sale_details as sd')
                        ->join('products as p', 'p.id', '=', 'sd.product_id')
                        ->whereColumn('sd.sale_id', 'sales.id')
                        ->where(function ($pq) use ($like) {
                            $pq->where('p.name', 'like', $like)
                                ->orWhere('p.code', 'like', $like)
                                ->orWhere('p.alt_model_number', 'like', $like);
                        });
                });
            } elseif ($searchBy === 'customer') {
                $query->where(function ($cq) use ($like) {
                    $cq->where('clients.name', 'like', $like)
                        ->orWhere('clients.phone', 'like', $like)
                        ->orWhere('clients.code', 'like', $like);
                });
            } else {
                $query->where(function ($allq) use ($like) {
                    $allq->where('sales.Ref', 'like', $like)
                        ->orWhere('clients.name', 'like', $like)
                        ->orWhere('clients.phone', 'like', $like)
                        ->orWhereExists(function ($sub) use ($like) {
                            $sub->select(DB::raw(1))
                                ->from('sale_details as sd')
                                ->join('products as p', 'p.id', '=', 'sd.product_id')
                                ->whereColumn('sd.sale_id', 'sales.id')
                                ->where(function ($pq) use ($like) {
                                    $pq->where('p.name', 'like', $like)
                                        ->orWhere('p.code', 'like', $like)
                                        ->orWhere('p.alt_model_number', 'like', $like);
                                });
                        });
                });
            }
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        $rows = $query
            ->select([
                'sales.id',
                'sales.Ref',
                'sales.date',
                'sales.shipping_status',
                'sales.payment_statut',
                'sales.GrandTotal',
                'sales.paid_amount',
                'clients.name as customer_name',
                'clients.phone as customer_phone',
                'warehouses.name as warehouse_name',
            ])
            ->orderByDesc('sales.date')
            ->orderByDesc('sales.id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        $saleIds = $rows->pluck('id')->all();
        $detailsBySale = collect();
        if (! empty($saleIds)) {
            $detailsBySale = DB::table('sale_details as sd')
                ->join('products as p', 'p.id', '=', 'sd.product_id')
                ->whereIn('sd.sale_id', $saleIds)
                ->select(['sd.sale_id', 'sd.quantity', 'p.name', 'p.code', 'p.alt_model_number'])
                ->get()
                ->groupBy('sale_id');
        }

        $items = $rows->map(function ($r) use ($detailsBySale) {
            $prods = $detailsBySale->get($r->id, collect())->map(fn ($d) => [
                'name' => (string) $d->name,
                'code' => (string) ($d->alt_model_number ?: $d->code),
                'qty' => (float) $d->quantity,
            ])->values()->all();

            $grand = round((float) $r->GrandTotal, 2);
            $paid = round((float) $r->paid_amount, 2);

            return [
                'id' => (int) $r->id,
                'Ref' => (string) $r->Ref,
                'date' => (string) $r->date,
                'customer_name' => (string) $r->customer_name,
                'customer_phone' => (string) ($r->customer_phone ?? ''),
                'warehouse_name' => (string) ($r->warehouse_name ?? '-'),
                'shipping_status' => (string) ($r->shipping_status ?: 'pending'),
                'payment_statut' => (string) ($r->payment_statut ?: 'unpaid'),
                'GrandTotal' => $grand,
                'paid_amount' => $paid,
                'due' => round(max(0, $grand - $paid), 2),
                'products' => $prods,
            ];
        })->values();

        return response()->json([
            'items' => $items,
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ]);
    }
}

