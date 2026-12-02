<?php

namespace App\Services\Reports;

use App\Models\Client;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Models\UserWarehouse;
use App\Models\Warehouse;
use App\Services\CustomerCreditService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CustomerReportService
{
    public function __construct(
        private CustomerCreditService $creditService
    ) {}

    public function filterOptions(User $user): array
    {
        $allowedWarehouseIds = $this->allowedWarehouseIds($user);

        $warehouses = Warehouse::query()
            ->whereNull('deleted_at')
            ->whereIn('id', $allowedWarehouseIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($w) => ['id' => (int) $w->id, 'name' => (string) $w->name])
            ->values()
            ->all();

        $customers = Client::query()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'code'])
            ->map(fn ($c) => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
                'phone' => (string) ($c->phone ?? ''),
                'code' => (string) ($c->code ?? ''),
            ])
            ->values()
            ->all();

        $products = Product::query()
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn ($p) => [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'code' => (string) ($p->code ?? ''),
            ])
            ->values()
            ->all();

        return [
            'warehouses' => $warehouses,
            'customers' => $customers,
            'products' => $products,
        ];
    }

    public function customerSummary(User $user, array $params): array
    {
        $filters = $this->normalizeFilters($user, $params);
        $today = Carbon::today(config('app.timezone'))->toDateString();

        $sales = $this->fetchFilteredSales($user, $filters);
        $salesByClient = $sales->groupBy('client_id');

        $returnDuesByClient = $this->returnDuesByClient($user, $filters);

        $hasSaleScopeFilter = $filters['warehouse_id'] !== null
            || $filters['product_id'] !== null
            || $filters['sale_from'] !== null
            || $filters['sale_to'] !== null
            || $filters['due_from'] !== null
            || $filters['due_to'] !== null
            || in_array($filters['due_status'], ['overdue', 'due_today', 'within_due'], true);

        $clientsQuery = Client::query()->whereNull('deleted_at');

        if ($filters['client_id'] !== null) {
            $clientsQuery->where('id', $filters['client_id']);
        }

        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $matchingSaleClientIds = $sales->pluck('client_id')->unique()->values()->all();
            $clientsQuery->where(function ($query) use ($term, $matchingSaleClientIds) {
                $query->where('name', 'LIKE', "%{$term}%")
                    ->orWhere('code', 'LIKE', "%{$term}%")
                    ->orWhere('phone', 'LIKE', "%{$term}%");
                if (! empty($matchingSaleClientIds)) {
                    $query->orWhereIn('id', $matchingSaleClientIds);
                }
            });
        }

        if ($hasSaleScopeFilter) {
            $clientIdsWithSales = $salesByClient->keys()->map(fn ($id) => (int) $id)->all();
            if (empty($clientIdsWithSales)) {
                return [
                    'report' => [],
                    'totalRows' => 0,
                    'summary' => $this->emptySummary(),
                ];
            }
            $clientsQuery->whereIn('id', $clientIdsWithSales);
        }

        $clients = $clientsQuery->get(['id', 'name', 'phone', 'code']);

        $rows = [];
        foreach ($clients as $client) {
            $clientSales = $salesByClient->get($client->id, collect());
            $summaryRow = $this->buildClientSummaryRow(
                $client,
                $clientSales,
                (float) ($returnDuesByClient->get($client->id) ?? 0.0),
                $today
            );

            if (! $this->matchesCustomerDueStatus($summaryRow, $filters['due_status'])) {
                continue;
            }

            $rows[] = $summaryRow;
        }

        $rows = $this->sortRows($rows, $filters['sort_field'], $filters['sort_type']);

        $summary = [
            'total_customers' => count($rows),
            'total_sales_count' => array_sum(array_column($rows, 'total_sales')),
            'total_amount' => round(array_sum(array_column($rows, 'total_amount')), 2),
            'total_paid' => round(array_sum(array_column($rows, 'total_paid')), 2),
            'total_due' => round(array_sum(array_column($rows, 'due')), 2),
            'total_return_due' => round(array_sum(array_column($rows, 'return_Due')), 2),
        ];

        $totalRows = count($rows);
        $perPage = $filters['limit'] === -1 ? max(1, $totalRows) : $filters['limit'];
        $offset = max(0, ($filters['page'] - 1) * $perPage);
        $pagedRows = array_slice($rows, $offset, $perPage);

        return [
            'report' => array_values($pagedRows),
            'totalRows' => $totalRows,
            'summary' => $summary,
        ];
    }

    public function dueBreakdown(User $user, array $params): array
    {
        $filters = $this->normalizeFilters($user, $params);
        $today = Carbon::today(config('app.timezone'))->toDateString();

        $sales = $this->fetchFilteredSales($user, $filters);

        $rows = [];
        foreach ($sales as $sale) {
            $row = $this->formatSaleRow($sale, $today);
            if (! $this->matchesSaleDueStatus($row, $filters['due_status'])) {
                continue;
            }
            $rows[] = $row;
        }

        $totals = [
            'total_invoices' => count($rows),
            'total_amount' => round(array_sum(array_column($rows, 'GrandTotal')), 2),
            'total_paid' => round(array_sum(array_column($rows, 'paid_amount')), 2),
            'total_due' => round(array_sum(array_column($rows, 'due_amount')), 2),
        ];

        $totalRows = count($rows);
        $perPage = $filters['limit'] === -1 ? max(1, $totalRows) : $filters['limit'];
        $offset = max(0, ($filters['page'] - 1) * $perPage);
        $pagedRows = array_slice($rows, $offset, $perPage);

        return [
            'invoices' => array_values($pagedRows),
            'totalRows' => $totalRows,
            'totals' => $totals,
        ];
    }

    private function allowedWarehouseIds(User $user): array
    {
        if ($user->is_all_warehouses) {
            return Warehouse::query()
                ->whereNull('deleted_at')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return UserWarehouse::query()
            ->where('user_id', $user->id)
            ->pluck('warehouse_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function normalizeFilters(User $user, array $params): array
    {
        $allowedWarehouseIds = $this->allowedWarehouseIds($user);

        $warehouseId = isset($params['warehouse_id']) && $params['warehouse_id'] !== '' && $params['warehouse_id'] !== null
            ? (int) $params['warehouse_id']
            : null;
        if ($warehouseId !== null && ! in_array($warehouseId, $allowedWarehouseIds, true)) {
            $warehouseId = -1; // unauthorized warehouse -> yields no rows
        }

        $clientId = isset($params['client_id']) && $params['client_id'] !== '' && $params['client_id'] !== null
            ? (int) $params['client_id']
            : null;

        $productId = isset($params['product_id']) && $params['product_id'] !== '' && $params['product_id'] !== null
            ? (int) $params['product_id']
            : null;

        $dueStatus = strtolower(trim((string) ($params['due_status'] ?? 'all')));
        if (! in_array($dueStatus, ['all', 'has_due', 'overdue', 'due_today', 'within_due', 'paid'], true)) {
            $dueStatus = 'all';
        }

        $saleFrom = $this->parseDateOrNull($params['sale_from'] ?? null);
        $saleTo = $this->parseDateOrNull($params['sale_to'] ?? null);
        if ($saleFrom && $saleTo && $saleFrom > $saleTo) {
            [$saleFrom, $saleTo] = [$saleTo, $saleFrom];
        }

        $dueFrom = $this->parseDateOrNull($params['due_from'] ?? null);
        $dueTo = $this->parseDateOrNull($params['due_to'] ?? null);
        if ($dueFrom && $dueTo && $dueFrom > $dueTo) {
            [$dueFrom, $dueTo] = [$dueTo, $dueFrom];
        }

        $limitRaw = isset($params['limit']) ? (int) $params['limit'] : 10;
        $limit = $limitRaw === -1 ? -1 : max(1, min(500, $limitRaw ?: 10));
        $page = max(1, (int) ($params['page'] ?? 1));

        $sortField = (string) ($params['SortField'] ?? 'id');
        $allowedSortFields = ['id', 'name', 'phone', 'total_sales', 'total_amount', 'total_paid', 'due', 'return_Due', 'last_sale_date', 'next_due_date'];
        if (! in_array($sortField, $allowedSortFields, true)) {
            $sortField = 'id';
        }
        $sortType = strtolower((string) ($params['SortType'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        return [
            'allowed_warehouse_ids' => $allowedWarehouseIds,
            'warehouse_id' => $warehouseId,
            'client_id' => $clientId,
            'product_id' => $productId,
            'due_status' => $dueStatus,
            'sale_from' => $saleFrom,
            'sale_to' => $saleTo,
            'due_from' => $dueFrom,
            'due_to' => $dueTo,
            'search' => trim((string) ($params['search'] ?? '')),
            'page' => $page,
            'limit' => $limit,
            'sort_field' => $sortField,
            'sort_type' => $sortType,
        ];
    }

    private function parseDateOrNull($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function fetchFilteredSales(User $user, array $filters): Collection
    {
        if (empty($filters['allowed_warehouse_ids']) || $filters['warehouse_id'] === -1) {
            return collect();
        }

        $viewRecords = $user->hasRecordView();
        $hasCreditDueDate = Schema::hasColumn('sales', 'credit_due_date');
        $today = Carbon::today(config('app.timezone'))->toDateString();

        $relations = [
            'client:id,name,phone,code',
            'warehouse:id,name',
            'details:id,sale_id,product_id,product_variant_id,quantity,price,total',
            'details.product:id,name,code',
        ];
        if (Schema::hasTable('product_variants')) {
            $relations[] = 'details.productVariant:id,name';
        }

        $query = Sale::with($relations)
            ->whereNull('sales.deleted_at')
            ->whereNotIn('sales.statut', ['cancelled', 'canceled', 'voided'])
            ->when(! $viewRecords, fn ($q) => $q->where('sales.user_id', $user->id))
            ->when(
                $filters['warehouse_id'] !== null,
                fn ($q) => $q->where('sales.warehouse_id', $filters['warehouse_id']),
                fn ($q) => $q->whereIn('sales.warehouse_id', $filters['allowed_warehouse_ids'])
            )
            ->when($filters['client_id'] !== null, fn ($q) => $q->where('sales.client_id', $filters['client_id']))
            ->when($filters['sale_from'] !== null, fn ($q) => $q->whereDate('sales.date', '>=', $filters['sale_from']))
            ->when($filters['sale_to'] !== null, fn ($q) => $q->whereDate('sales.date', '<=', $filters['sale_to']))
            ->when($filters['product_id'] !== null, function ($q) use ($filters) {
                $q->whereHas('details', fn ($dq) => $dq->where('product_id', $filters['product_id']));
            });

        if ($hasCreditDueDate) {
            if ($filters['due_from'] !== null) {
                $query->whereNotNull('sales.credit_due_date')
                    ->whereDate('sales.credit_due_date', '>=', $filters['due_from']);
            }
            if ($filters['due_to'] !== null) {
                $query->whereNotNull('sales.credit_due_date')
                    ->whereDate('sales.credit_due_date', '<=', $filters['due_to']);
            }
            if ($filters['due_status'] === 'overdue') {
                $query->whereNotNull('sales.credit_due_date')
                    ->whereDate('sales.credit_due_date', '<', $today)
                    ->whereRaw('(sales.GrandTotal - sales.paid_amount) > 0.009');
            } elseif ($filters['due_status'] === 'due_today') {
                $query->whereNotNull('sales.credit_due_date')
                    ->whereDate('sales.credit_due_date', '=', $today)
                    ->whereRaw('(sales.GrandTotal - sales.paid_amount) > 0.009');
            } elseif ($filters['due_status'] === 'within_due') {
                $query->whereNotNull('sales.credit_due_date')
                    ->whereDate('sales.credit_due_date', '>', $today)
                    ->whereRaw('(sales.GrandTotal - sales.paid_amount) > 0.009');
            }
        } elseif (in_array($filters['due_status'], ['overdue', 'due_today', 'within_due'], true) || $filters['due_from'] !== null || $filters['due_to'] !== null) {
            return collect();
        }

        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $query->where(function ($q) use ($term) {
                $q->where('sales.Ref', 'LIKE', "%{$term}%")
                    ->orWhereHas('client', function ($cq) use ($term) {
                        $cq->where('name', 'LIKE', "%{$term}%")
                            ->orWhere('code', 'LIKE', "%{$term}%")
                            ->orWhere('phone', 'LIKE', "%{$term}%");
                    })
                    ->orWhereHas('warehouse', fn ($wq) => $wq->where('name', 'LIKE', "%{$term}%"))
                    ->orWhereHas('details.product', function ($pq) use ($term) {
                        $pq->where('name', 'LIKE', "%{$term}%")
                            ->orWhere('code', 'LIKE', "%{$term}%");
                    });
            });
        }

        return $query
            ->orderByDesc('sales.date')
            ->orderByDesc('sales.id')
            ->get();
    }

    private function returnDuesByClient(User $user, array $filters): Collection
    {
        if (! Schema::hasTable('sale_returns') || empty($filters['allowed_warehouse_ids']) || $filters['warehouse_id'] === -1) {
            return collect();
        }

        $viewRecords = $user->hasRecordView();

        return SaleReturn::query()
            ->whereNull('deleted_at')
            ->when(Schema::hasColumn('sale_returns', 'statut'), fn ($q) => $q->whereNotIn('statut', ['cancelled', 'canceled', 'voided']))
            ->when(! $viewRecords, fn ($q) => $q->where('user_id', $user->id))
            ->when(
                $filters['warehouse_id'] !== null,
                fn ($q) => $q->where('warehouse_id', $filters['warehouse_id']),
                fn ($q) => $q->whereIn('warehouse_id', $filters['allowed_warehouse_ids'])
            )
            ->when($filters['client_id'] !== null, fn ($q) => $q->where('client_id', $filters['client_id']))
            ->when($filters['sale_from'] !== null, fn ($q) => $q->whereDate('date', '>=', $filters['sale_from']))
            ->when($filters['sale_to'] !== null, fn ($q) => $q->whereDate('date', '<=', $filters['sale_to']))
            ->select('client_id', DB::raw('COALESCE(SUM(GrandTotal - paid_amount), 0) as return_due'))
            ->groupBy('client_id')
            ->pluck('return_due', 'client_id');
    }

    private function buildClientSummaryRow(Client $client, Collection $sales, float $returnDue, string $today): array
    {
        $totalAmount = 0.0;
        $totalPaid = 0.0;
        $totalDue = 0.0;
        $branches = [];
        $dueDates = [];
        $lastSaleDate = null;
        $hasOverdue = false;
        $hasDueToday = false;
        $hasWithinDue = false;
        $invoices = [];

        foreach ($sales as $sale) {
            $formatted = $this->formatSaleRow($sale, $today);
            $invoices[] = $formatted;

            $totalAmount += $formatted['GrandTotal'];
            $totalPaid += $formatted['paid_amount'];
            $totalDue += $formatted['due_amount'];

            if ($formatted['warehouse_name'] && $formatted['warehouse_name'] !== '-' && ! in_array($formatted['warehouse_name'], $branches, true)) {
                $branches[] = $formatted['warehouse_name'];
            }

            if ($formatted['sale_date'] && ($lastSaleDate === null || $formatted['sale_date'] > $lastSaleDate)) {
                $lastSaleDate = $formatted['sale_date'];
            }

            if ($formatted['due_amount'] > 0.009 && $formatted['credit_due_date']) {
                if (! in_array($formatted['credit_due_date'], $dueDates, true)) {
                    $dueDates[] = $formatted['credit_due_date'];
                }
                if ($formatted['credit_status'] === 'Overdue') {
                    $hasOverdue = true;
                } elseif ($formatted['credit_status'] === 'Due Today') {
                    $hasDueToday = true;
                } elseif ($formatted['credit_status'] === 'Within Due Date') {
                    $hasWithinDue = true;
                }
            }
        }

        sort($dueDates);

        return [
            'id' => (int) $client->id,
            'name' => (string) $client->name,
            'phone' => (string) ($client->phone ?? ''),
            'code' => (string) ($client->code ?? ''),
            'branches' => empty($branches) ? '-' : implode(', ', $branches),
            'branch_list' => $branches,
            'last_sale_date' => $lastSaleDate,
            'total_sales' => count($invoices),
            'total_amount' => round($totalAmount, 2),
            'total_paid' => round($totalPaid, 2),
            'due' => round($totalDue, 2),
            'due_dates' => $dueDates,
            'next_due_date' => $dueDates[0] ?? null,
            'has_overdue' => $hasOverdue,
            'has_due_today' => $hasDueToday,
            'has_within_due' => $hasWithinDue,
            'return_Due' => round(max(0, $returnDue), 2),
            'invoices' => $invoices,
        ];
    }

    private function formatSaleRow(Sale $sale, string $today): array
    {
        $outstanding = $this->creditService->outstandingForSale($sale);
        $creditDueDate = $sale->credit_due_date ? Carbon::parse($sale->credit_due_date)->toDateString() : null;

        if ($outstanding <= 0.009) {
            $creditStatus = 'Paid';
        } elseif (! $creditDueDate) {
            $creditStatus = 'Not Applicable';
        } elseif ($creditDueDate < $today) {
            $creditStatus = 'Overdue';
        } elseif ($creditDueDate === $today) {
            $creditStatus = 'Due Today';
        } else {
            $creditStatus = 'Within Due Date';
        }

        $products = [];
        $summaryParts = [];
        foreach ($sale->details as $detail) {
            $baseName = $detail->product?->name ?: ('Product #'.$detail->product_id);
            $variantName = $detail->relationLoaded('productVariant') ? ($detail->productVariant?->name ?? null) : null;
            $label = $variantName ? "{$baseName} ({$variantName})" : $baseName;
            $qty = round((float) $detail->quantity, 3);
            $qtyFormatted = rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.');

            $products[] = [
                'product_id' => (int) $detail->product_id,
                'name' => $label,
                'code' => (string) ($detail->product?->code ?? ''),
                'quantity' => $qty,
                'total' => round((float) $detail->total, 2),
            ];
            $summaryParts[] = "{$label} × {$qtyFormatted}";
        }

        return [
            'id' => (int) $sale->id,
            'Ref' => (string) $sale->Ref,
            'client_id' => (int) $sale->client_id,
            'client_name' => (string) ($sale->client?->name ?: 'Walk-in Customer'),
            'client_phone' => (string) ($sale->client?->phone ?: '-'),
            'client_code' => (string) ($sale->client?->code ?? ''),
            'warehouse_id' => (int) $sale->warehouse_id,
            'warehouse_name' => (string) ($sale->warehouse?->name ?: '-'),
            'sale_date' => $sale->date ? Carbon::parse($sale->date)->toDateString() : null,
            'credit_due_date' => $creditDueDate,
            'credit_status' => $creditStatus,
            'products' => $products,
            'products_summary' => empty($summaryParts) ? '-' : implode(', ', $summaryParts),
            'GrandTotal' => round((float) $sale->GrandTotal, 2),
            'paid_amount' => round((float) $sale->paid_amount, 2),
            'due_amount' => round($outstanding, 2),
            'payment_status' => (string) $sale->payment_statut,
            'statut' => (string) $sale->statut,
        ];
    }

    private function matchesCustomerDueStatus(array $row, string $dueStatus): bool
    {
        return match ($dueStatus) {
            'has_due' => $row['due'] > 0.009,
            'overdue' => $row['has_overdue'],
            'due_today' => $row['has_due_today'],
            'within_due' => $row['has_within_due'],
            'paid' => $row['due'] <= 0.009,
            default => true,
        };
    }

    private function matchesSaleDueStatus(array $row, string $dueStatus): bool
    {
        return match ($dueStatus) {
            'has_due' => $row['due_amount'] > 0.009,
            'overdue' => $row['due_amount'] > 0.009 && $row['credit_status'] === 'Overdue',
            'due_today' => $row['due_amount'] > 0.009 && $row['credit_status'] === 'Due Today',
            'within_due' => $row['due_amount'] > 0.009 && $row['credit_status'] === 'Within Due Date',
            'paid' => $row['due_amount'] <= 0.009,
            default => true,
        };
    }

    private function sortRows(array $rows, string $field, string $direction): array
    {
        $mult = $direction === 'asc' ? 1 : -1;
        usort($rows, function (array $a, array $b) use ($field, $mult) {
            $va = $a[$field] ?? null;
            $vb = $b[$field] ?? null;

            if ($va === $vb) {
                return 0;
            }
            if ($va === null || $va === '') {
                return 1;
            }
            if ($vb === null || $vb === '') {
                return -1;
            }
            if (is_numeric($va) && is_numeric($vb)) {
                return ($va <=> $vb) * $mult;
            }

            return strcasecmp((string) $va, (string) $vb) * $mult;
        });

        return $rows;
    }

    private function emptySummary(): array
    {
        return [
            'total_customers' => 0,
            'total_sales_count' => 0,
            'total_amount' => 0.0,
            'total_paid' => 0.0,
            'total_due' => 0.0,
            'total_return_due' => 0.0,
        ];
    }
}
