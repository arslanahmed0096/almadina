<?php

namespace App\Http\Controllers;

use App\Models\UserWarehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FurtherDiscountReminderController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user('api');
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->effectivePermissionNames()->contains('further_discount_reminders')),
            403,
            'You do not have permission to view further discount reminders.'
        );

        if (! Schema::hasColumn('purchase_details', 'further_discounts')) {
            return response()->json([
                'reminders' => [],
                'totalRows' => 0,
                'currentPage' => 1,
                'perPage' => 10,
                'lastPage' => 1,
                'summary' => $this->emptySummary(),
                'suppliers' => [],
            ]);
        }

        $query = DB::table('purchase_details as pd')
            ->join('purchases as p', 'p.id', '=', 'pd.purchase_id')
            ->join('products as pr', 'pr.id', '=', 'pd.product_id')
            ->leftJoin('providers as sup', 'sup.id', '=', 'p.provider_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'p.warehouse_id')
            ->whereNull('p.deleted_at')
            ->whereNotNull('pd.further_discounts')
            ->where('pd.further_discount_total', '>', 0);

        if (! $user->is_all_warehouses) {
            $allowedWarehouses = UserWarehouse::where('user_id', $user->id)->pluck('warehouse_id')->toArray();
            $query->whereIn('p.warehouse_id', $allowedWarehouses);
        }

        if ($request->filled('warehouse_id') && (int) $request->input('warehouse_id') > 0) {
            $query->where('p.warehouse_id', (int) $request->input('warehouse_id'));
        }

        if ($request->filled('provider_id') && (int) $request->input('provider_id') > 0) {
            $query->where('p.provider_id', (int) $request->input('provider_id'));
        }

        $rows = $query
            ->orderByDesc('p.date')
            ->orderByDesc('p.id')
            ->orderByDesc('pd.id')
            ->get([
                'pd.id as purchase_detail_id',
                'pd.purchase_id',
                'pd.product_id',
                'pd.quantity as purchased_qty',
                'pd.total as line_total',
                'pd.further_discounts',
                'pd.further_discount_total',
                'p.Ref as purchase_ref',
                'p.date as purchase_date',
                'p.payment_due_days',
                'p.payment_due_date',
                'p.payment_statut',
                'p.paid_amount',
                'p.GrandTotal',
                'p.provider_id',
                'p.warehouse_id',
                'sup.name as supplier_name',
                'w.name as warehouse_name',
                'pr.name as product_name',
                'pr.code as product_code',
                'pr.alt_model_number',
            ]);

        $today = Carbon::today();
        $soldCache = [];
        $purchasedCache = [];
        $suppliersMap = [];
        $allReminders = [];

        foreach ($rows as $row) {
            if ($row->provider_id && $row->supplier_name) {
                $suppliersMap[(int) $row->provider_id] = [
                    'id' => (int) $row->provider_id,
                    'name' => (string) $row->supplier_name,
                ];
            }

            $entries = json_decode((string) $row->further_discounts, true);
            if (! is_array($entries)) {
                continue;
            }

            foreach ($entries as $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $amount = round(max(0.0, (float) ($entry['amount'] ?? 0)), 2);
                $val = max(0.0, (float) ($entry['value'] ?? 0));
                if ($amount <= 0 && $val <= 0) {
                    continue;
                }

                $condType = ($entry['condition_type'] ?? 'qty') === 'days' ? 'days' : 'qty';
                $condVal = isset($entry['condition_value']) && $entry['condition_value'] !== null && $entry['condition_value'] !== ''
                    ? max(0.0, (float) $entry['condition_value'])
                    : 0.0;
                $dateFrom = ! empty($entry['date_from']) ? substr((string) $entry['date_from'], 0, 10) : null;
                $dateTo = ! empty($entry['date_to']) ? substr((string) $entry['date_to'], 0, 10) : null;

                // Total purchased quantity of this product from this supplier within the validity window
                $periodStart = $condType === 'qty' && $dateFrom ? $dateFrom : ($row->purchase_date ? substr((string) $row->purchase_date, 0, 10) : null);
                $periodEnd = $condType === 'qty' && $dateTo ? $dateTo : null;
                $totalPurchasedQty = $this->getPurchasedQuantity((int) $row->product_id, (int) ($row->provider_id ?? 0), $periodStart, $periodEnd, $purchasedCache);
                $soldQty = $this->getSoldQuantity((int) $row->product_id, $periodStart, $periodEnd, $soldCache);

                $targetQty = $condType === 'qty' ? $condVal : 0.0;
                $remainingQty = $condType === 'qty' && $targetQty > 0 ? max(0.0, round($targetQty - $totalPurchasedQty, 2)) : null;
                $progressPercent = $condType === 'qty' && $targetQty > 0
                    ? min(100, round(($totalPurchasedQty / $targetQty) * 100, 1))
                    : null;

                $dueDays = (int) ($entry['due_days'] ?? $row->payment_due_days ?? 0);
                $earlyByDays = $condType === 'days' ? (int) $condVal : 0;
                $payByDate = null;
                $daysRemaining = null;

                if ($condType === 'days' && $row->purchase_date && $dueDays > 0) {
                    $effectiveDays = max(0, $dueDays - $earlyByDays);
                    $payByCarbon = Carbon::parse($row->purchase_date)->addDays($effectiveDays);
                    $payByDate = $payByCarbon->toDateString();
                    $daysRemaining = (int) $today->diffInDays($payByCarbon, false);
                } elseif ($condType === 'qty' && $dateTo) {
                    $endCarbon = Carbon::parse($dateTo);
                    $daysRemaining = (int) $today->diffInDays($endCarbon, false);
                }

                // Determine reminder status
                $status = 'in_progress';
                $statusLabel = 'In Progress';
                if ($condType === 'qty') {
                    if ($targetQty > 0 && $totalPurchasedQty >= $targetQty) {
                        $status = 'achieved';
                        $statusLabel = 'Achieved';
                    } elseif ($daysRemaining !== null && $daysRemaining < 0) {
                        $status = 'expired';
                        $statusLabel = 'Expired';
                    } elseif ($daysRemaining !== null && $daysRemaining <= 15) {
                        $status = 'urgent';
                        $statusLabel = 'Ending Soon';
                    }
                } else {
                    if (strtolower((string) $row->payment_statut) === 'paid') {
                        $status = 'achieved';
                        $statusLabel = 'Paid';
                    } elseif ($daysRemaining !== null && $daysRemaining < 0) {
                        $status = 'expired';
                        $statusLabel = 'Missed';
                    } elseif ($daysRemaining !== null && $daysRemaining <= 3) {
                        $status = 'urgent';
                        $statusLabel = 'Pay Soon';
                    } else {
                        $status = 'in_progress';
                        $statusLabel = 'Pending';
                    }
                }

                $allReminders[] = [
                    'key' => $row->purchase_detail_id.'-'.($entry['purchase_discount_id'] ?? 0).'-'.count($allReminders),
                    'purchase_id' => (int) $row->purchase_id,
                    'purchase_ref' => (string) $row->purchase_ref,
                    'purchase_date' => $row->purchase_date ? substr((string) $row->purchase_date, 0, 10) : '',
                    'provider_id' => (int) ($row->provider_id ?? 0),
                    'supplier_name' => (string) ($row->supplier_name ?? '-'),
                    'warehouse_name' => (string) ($row->warehouse_name ?? '-'),
                    'product_id' => (int) $row->product_id,
                    'product_name' => (string) $row->product_name,
                    'product_code' => (string) ($row->product_code ?? ''),
                    'alt_model_number' => (string) ($row->alt_model_number ?? ''),
                    'purchased_qty' => round((float) $row->purchased_qty, 2),
                    'total_purchased_qty' => round($totalPurchasedQty, 2),
                    'sold_qty' => round($soldQty, 2),
                    'target_qty' => $targetQty > 0 ? round($targetQty, 2) : null,
                    'remaining_qty' => $remainingQty,
                    'progress_percent' => $progressPercent,
                    'discount_id' => (int) ($entry['purchase_discount_id'] ?? 0),
                    'discount_name' => (string) ($entry['name'] ?? 'Further Discount'),
                    'discount_type' => (string) ($entry['type'] ?? 'fixed'),
                    'discount_value' => round($val, 2),
                    'discount_amount' => $amount,
                    'condition_type' => $condType,
                    'condition_value' => $condVal > 0 ? round($condVal, 2) : null,
                    'date_from' => $dateFrom,
                    'date_to' => $dateTo,
                    'due_days' => $dueDays > 0 ? $dueDays : null,
                    'early_by_days' => $earlyByDays > 0 ? $earlyByDays : null,
                    'pay_by_date' => $payByDate,
                    'days_remaining' => $daysRemaining,
                    'payment_statut' => (string) ($row->payment_statut ?? 'unpaid'),
                    'status' => $status,
                    'status_label' => $statusLabel,
                ];
            }
        }

        // Apply filters
        $search = strtolower(trim((string) $request->input('search', '')));
        $conditionFilter = strtolower(trim((string) $request->input('condition_type', 'all')));
        $statusFilter = strtolower(trim((string) $request->input('status', 'all')));

        $filtered = array_values(array_filter($allReminders, function (array $item) use ($search, $conditionFilter, $statusFilter) {
            if ($conditionFilter !== '' && $conditionFilter !== 'all' && $item['condition_type'] !== $conditionFilter) {
                return false;
            }
            if ($statusFilter !== '' && $statusFilter !== 'all' && $item['status'] !== $statusFilter) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    $item['product_name'],
                    $item['product_code'],
                    $item['alt_model_number'],
                    $item['purchase_ref'],
                    $item['supplier_name'],
                    $item['discount_name'],
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        // Summary over filtered results
        $summary = [
            'total_reminders' => count($filtered),
            'total_receivable_amount' => round(array_sum(array_column($filtered, 'discount_amount')), 2),
            'achieved_count' => count(array_filter($filtered, fn ($i) => $i['status'] === 'achieved')),
            'urgent_count' => count(array_filter($filtered, fn ($i) => $i['status'] === 'urgent')),
            'qty_targets_count' => count(array_filter($filtered, fn ($i) => $i['condition_type'] === 'qty')),
            'early_payment_count' => count(array_filter($filtered, fn ($i) => $i['condition_type'] === 'days')),
        ];

        // Paginate
        $allowedLimits = [10, 20, 30, 50, 100];
        $limit = (int) $request->input('limit', 10);
        if (! in_array($limit, $allowedLimits, true)) {
            $limit = 10;
        }
        $totalRows = count($filtered);
        $lastPage = max(1, (int) ceil($totalRows / $limit));
        $page = max(1, min((int) $request->input('page', 1), $lastPage));
        $offset = ($page - 1) * $limit;
        $paginated = array_slice($filtered, $offset, $limit);

        usort($suppliersMap, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return response()->json([
            'reminders' => $paginated,
            'totalRows' => $totalRows,
            'currentPage' => $page,
            'perPage' => $limit,
            'lastPage' => $lastPage,
            'summary' => $summary,
            'suppliers' => array_values($suppliersMap),
        ]);
    }

    private function getPurchasedQuantity(int $productId, int $providerId, ?string $dateFrom, ?string $dateTo, array &$cache): float
    {
        $key = $productId.'|'.$providerId.'|'.($dateFrom ?? '').'|'.($dateTo ?? '');
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $q = DB::table('purchase_details as pd')
            ->join('purchases as p', 'p.id', '=', 'pd.purchase_id')
            ->where('pd.product_id', $productId)
            ->whereNull('p.deleted_at');

        if ($providerId > 0) {
            $q->where('p.provider_id', $providerId);
        }
        if ($dateFrom) {
            $q->whereDate('p.date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $q->whereDate('p.date', '<=', $dateTo);
        }

        $sum = (float) ($q->sum('pd.quantity') ?? 0);
        $cache[$key] = $sum;

        return $sum;
    }

    private function getSoldQuantity(int $productId, ?string $dateFrom, ?string $dateTo, array &$cache): float
    {
        $key = $productId.'|'.($dateFrom ?? '').'|'.($dateTo ?? '');
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $q = DB::table('sale_details as sd')
            ->join('sales as s', 's.id', '=', 'sd.sale_id')
            ->where('sd.product_id', $productId)
            ->whereNull('s.deleted_at')
            ->where(function ($sub) {
                $sub->whereNull('s.statut')
                    ->orWhereNotIn('s.statut', ['cancelled', 'canceled']);
            });

        if ($dateFrom) {
            $q->whereDate('s.date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $q->whereDate('s.date', '<=', $dateTo);
        }

        $sum = (float) ($q->sum('sd.quantity') ?? 0);
        $cache[$key] = $sum;

        return $sum;
    }

    private function emptySummary(): array
    {
        return [
            'total_reminders' => 0,
            'total_receivable_amount' => 0,
            'achieved_count' => 0,
            'urgent_count' => 0,
            'qty_targets_count' => 0,
            'early_payment_count' => 0,
        ];
    }
}
