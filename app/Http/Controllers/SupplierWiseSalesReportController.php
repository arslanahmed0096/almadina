<?php

namespace App\Http\Controllers;

use App\Models\UserWarehouse;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SupplierWiseSalesReportController extends BaseController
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
                ->intersect(['Reports_sales', 'Reports_suppliers', 'product_sales_report', 'Sales_view'])
                ->isNotEmpty();

        if (! $allowed) {
            abort(403, 'You do not have permission to view the Supplier-Wise Sales Report.');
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

        $allTime = filter_var($request->input('all_time', false), FILTER_VALIDATE_BOOLEAN);
        $fromDate = $allTime
            ? null
            : ($request->filled('from')
                ? Carbon::parse($request->input('from'), $tz)->toDateString()
                : $today->copy()->startOfMonth()->toDateString());
        $toDate = $allTime
            ? null
            : ($request->filled('to')
                ? Carbon::parse($request->input('to'), $tz)->toDateString()
                : $today->toDateString());

        if ($fromDate && $toDate && $fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        $providerFilter = $request->input('provider_id'); // int | 'unlinked' | ''
        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        if ($warehouseId && $allowedWarehouseIds !== null && ! in_array($warehouseId, $allowedWarehouseIds, true)) {
            $warehouseId = $allowedWarehouseIds[0] ?? null;
        }
        $search = trim((string) $request->input('search', ''));
        $perPage = min(100, max(10, (int) $request->input('per_page', 10)));
        $page = max(1, (int) $request->input('page', 1));

        // 1. Build product_id -> latest supplier (provider_id) map from purchases, with fallback to purchase_orders
        $productProviderMap = [];
        $purchaseLinks = DB::table('purchase_details as pd')
            ->join('purchases as p', 'p.id', '=', 'pd.purchase_id')
            ->whereNull('p.deleted_at')
            ->whereNotNull('p.provider_id')
            ->select('pd.product_id', 'p.provider_id', 'p.date', 'p.id as purchase_id')
            ->orderByDesc('p.date')
            ->orderByDesc('p.id')
            ->get();

        foreach ($purchaseLinks as $row) {
            $pid = (int) $row->product_id;
            if (! isset($productProviderMap[$pid])) {
                $productProviderMap[$pid] = (int) $row->provider_id;
            }
        }

        if (Schema::hasTable('purchase_order_items') && Schema::hasTable('purchase_orders')) {
            $poQuery = DB::table('purchase_order_items as poi')
                ->join('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id')
                ->whereNotNull('po.provider_id');
            if (Schema::hasColumn('purchase_orders', 'deleted_at')) {
                $poQuery->whereNull('po.deleted_at');
            }
            $poLinks = $poQuery
                ->select('poi.product_id', 'po.provider_id', 'po.id as po_id')
                ->orderByDesc('po.id')
                ->get();

            foreach ($poLinks as $row) {
                $pid = (int) $row->product_id;
                if (! isset($productProviderMap[$pid])) {
                    $productProviderMap[$pid] = (int) $row->provider_id;
                }
            }
        }

        $providersById = DB::table('providers')
            ->whereNull('deleted_at')
            ->get(['id', 'name', 'code', 'phone', 'city'])
            ->keyBy('id');

        // 2. Query sale_details joined with sales, clients, products, categories, brands, warehouses
        $query = DB::table('sale_details as sd')
            ->join('sales as s', 's.id', '=', 'sd.sale_id')
            ->join('clients as c', 'c.id', '=', 's.client_id')
            ->join('products as prod', 'prod.id', '=', 'sd.product_id')
            ->leftJoin('categories as cat', 'cat.id', '=', 'prod.category_id')
            ->leftJoin('brands as br', 'br.id', '=', 'prod.brand_id')
            ->leftJoin('warehouses as wh', 'wh.id', '=', 's.warehouse_id')
            ->leftJoin('product_variants as pv', 'pv.id', '=', 'sd.product_variant_id')
            ->whereNull('s.deleted_at')
            ->whereNotIn('s.statut', ['cancelled', 'canceled', 'voided']);

        if ($fromDate && $toDate) {
            $query->whereBetween(DB::raw('DATE(s.date)'), [$fromDate, $toDate]);
        }

        if ($warehouseId) {
            $query->where('s.warehouse_id', $warehouseId);
        } elseif ($allowedWarehouseIds !== null) {
            $query->whereIn('s.warehouse_id', empty($allowedWarehouseIds) ? [-1] : $allowedWarehouseIds);
        }

        if ($categoryId) {
            $query->where('prod.category_id', $categoryId);
        }

        $saleLines = $query->select(
            'sd.id as detail_id',
            'sd.sale_id',
            'sd.product_id',
            'sd.quantity',
            'sd.price as unit_price',
            'sd.discount as line_discount',
            'sd.total as line_total',
            'sd.imei_number',
            's.Ref as sale_ref',
            's.date as sale_date',
            's.statut as sale_status',
            's.payment_statut as payment_status',
            's.GrandTotal as sale_grand_total',
            's.paid_amount as sale_paid_amount',
            'c.id as client_id',
            'c.code as client_code',
            'c.name as client_name',
            'c.phone as client_phone',
            'c.city as client_city',
            'c.adresse as client_address',
            'prod.code as product_code',
            'prod.name as product_name',
            'prod.category_id',
            'cat.name as category_name',
            'br.name as brand_name',
            'pv.name as variant_name',
            'wh.name as warehouse_name'
        )
            ->orderByDesc('s.date')
            ->orderByDesc('s.id')
            ->orderByDesc('sd.id')
            ->get();

        // 3. Group by supplier (provider_id) and apply supplier/search filters
        $grouped = [];
        $allFlatLines = [];
        $searchLower = mb_strtolower($search);

        $distinctCustomersAll = [];
        $totalQtyAll = 0.0;
        $totalAmountAll = 0.0;

        foreach ($saleLines as $line) {
            $pid = (int) $line->product_id;
            $provId = $productProviderMap[$pid] ?? 0;
            $provider = $provId > 0 ? $providersById->get($provId) : null;
            if (! $provider) {
                $provId = 0;
            }

            if ($providerFilter !== null && $providerFilter !== '' && $providerFilter !== 'all') {
                if ($providerFilter === 'unlinked') {
                    if ($provId !== 0) {
                        continue;
                    }
                } elseif ((int) $providerFilter !== $provId) {
                    continue;
                }
            }

            $supplierName = $provider ? (string) $provider->name : '(No Supplier Linked)';
            $supplierPhone = $provider ? (string) ($provider->phone ?? '') : '';
            $supplierCity = $provider ? (string) ($provider->city ?? '') : '';

            if ($searchLower !== '') {
                $hay = mb_strtolower(implode(' ', [
                    $supplierName,
                    $supplierPhone,
                    $line->sale_ref ?? '',
                    $line->client_name ?? '',
                    $line->client_code ?? '',
                    $line->client_phone ?? '',
                    $line->client_city ?? '',
                    $line->product_name ?? '',
                    $line->product_code ?? '',
                    $line->category_name ?? '',
                    $line->brand_name ?? '',
                    $line->warehouse_name ?? '',
                ]));
                if (! str_contains($hay, $searchLower)) {
                    continue;
                }
            }

            $qty = round((float) $line->quantity, 3);
            $lineTotal = round((float) $line->line_total, 2);

            $formattedLine = [
                'detail_id' => (int) $line->detail_id,
                'supplier_id' => $provId > 0 ? $provId : null,
                'supplier_name' => $supplierName,
                'sale_id' => (int) $line->sale_id,
                'sale_ref' => (string) $line->sale_ref,
                'sale_date' => Carbon::parse($line->sale_date)->toDateString(),
                'sale_status' => (string) $line->sale_status,
                'payment_status' => (string) $line->payment_status,
                'warehouse_name' => (string) ($line->warehouse_name ?? '-'),
                'client_id' => (int) $line->client_id,
                'client_code' => (string) ($line->client_code ?? ''),
                'client_name' => (string) $line->client_name,
                'client_phone' => (string) ($line->client_phone ?? ''),
                'client_city' => (string) ($line->client_city ?? ''),
                'client_address' => (string) ($line->client_address ?? ''),
                'product_id' => $pid,
                'product_code' => (string) ($line->product_code ?? ''),
                'product_name' => (string) $line->product_name,
                'variant_name' => (string) ($line->variant_name ?? ''),
                'imei_number' => (string) ($line->imei_number ?? ''),
                'category_name' => (string) ($line->category_name ?? '-'),
                'brand_name' => (string) ($line->brand_name ?? '-'),
                'quantity' => $qty,
                'unit_price' => round((float) $line->unit_price, 2),
                'line_discount' => round((float) $line->line_discount, 2),
                'line_total' => $lineTotal,
            ];

            $allFlatLines[] = $formattedLine;
            $distinctCustomersAll[(int) $line->client_id] = true;
            $totalQtyAll += $qty;
            $totalAmountAll += $lineTotal;

            if (! isset($grouped[$provId])) {
                $grouped[$provId] = [
                    'supplier_id' => $provId > 0 ? $provId : null,
                    'supplier_name' => $supplierName,
                    'supplier_phone' => $supplierPhone,
                    'supplier_city' => $supplierCity,
                    'branches' => [],
                    'categories' => [],
                    'customers_map' => [],
                    'sales_map' => [],
                    'total_qty' => 0.0,
                    'total_sales' => 0.0,
                    'lines' => [],
                ];
            }

            $grouped[$provId]['branches'][$formattedLine['warehouse_name']] = true;
            if ($formattedLine['category_name'] !== '-') {
                $grouped[$provId]['categories'][$formattedLine['category_name']] = true;
            }
            $grouped[$provId]['customers_map'][(int) $line->client_id] = true;
            $grouped[$provId]['sales_map'][(int) $line->sale_id] = true;
            $grouped[$provId]['total_qty'] += $qty;
            $grouped[$provId]['total_sales'] += $lineTotal;
            $grouped[$provId]['lines'][] = $formattedLine;
        }

        $supplierGroups = [];
        foreach ($grouped as $g) {
            $supplierGroups[] = [
                'supplier_id' => $g['supplier_id'],
                'supplier_name' => $g['supplier_name'],
                'supplier_phone' => $g['supplier_phone'],
                'supplier_city' => $g['supplier_city'],
                'branches' => array_values(array_keys($g['branches'])),
                'categories' => array_values(array_keys($g['categories'])),
                'customers_count' => count($g['customers_map']),
                'invoices_count' => count($g['sales_map']),
                'lines_count' => count($g['lines']),
                'total_qty' => round($g['total_qty'], 3),
                'total_sales' => round($g['total_sales'], 2),
                'lines' => $g['lines'],
            ];
        }

        // Sort suppliers by highest sales first (keep unlinked at bottom)
        usort($supplierGroups, function ($a, $b) {
            if ($a['supplier_id'] === null && $b['supplier_id'] !== null) {
                return 1;
            }
            if ($b['supplier_id'] === null && $a['supplier_id'] !== null) {
                return -1;
            }
            return $b['total_sales'] <=> $a['total_sales'];
        });

        $totalSuppliers = count($supplierGroups);
        $lastPage = max(1, (int) ceil($totalSuppliers / $perPage));
        $page = min($page, $lastPage);
        $pagedSuppliers = array_slice($supplierGroups, ($page - 1) * $perPage, $perPage);

        $categories = DB::table('categories')
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name']);

        $providersList = DB::table('providers')
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'summary' => [
                'suppliers_count' => $totalSuppliers,
                'customers_count' => count($distinctCustomersAll),
                'lines_count' => count($allFlatLines),
                'total_qty' => round($totalQtyAll, 3),
                'total_sales' => round($totalAmountAll, 2),
            ],
            'suppliers' => $pagedSuppliers,
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $totalSuppliers,
            ],
            'filters' => [
                'from' => $fromDate,
                'to' => $toDate,
                'all_time' => $allTime,
            ],
            'warehouses' => $warehouses,
            'categories' => $categories,
            'providers' => $providersList,
        ]);
    }
}
