<?php

namespace App\Http\Controllers;

use App\Http\Requests\SavePurchaseDiscountRequest;
use App\Models\PurchaseDiscount;
use Illuminate\Http\Request;

class PurchaseDiscountController extends Controller
{
    public function index(Request $request)
    {
        $this->permit($request, 'purchase_discounts.view');

        $query = PurchaseDiscount::query()->withCount('transactionUsages');
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where('name', 'like', "%{$term}%");
        }
        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $sortField = (string) $request->input('SortField', 'id');
        $sortType = strtolower((string) $request->input('SortType', 'desc'));
        if (! in_array($sortField, ['id', 'name', 'category', 'description', 'status', 'created_at'], true)) {
            $sortField = 'id';
        }
        if (! in_array($sortType, ['asc', 'desc'], true)) {
            $sortType = 'desc';
        }
        $query->orderBy($sortField, $sortType)->orderBy('id', 'desc');

        $limit = (int) $request->input('limit', 10);
        if ($limit === -1) {
            $discounts = $query->get();
            $totalRows = $discounts->count();
        } else {
            $limit = max(1, min($limit, 100));
            $page = $query->paginate($limit);
            $discounts = $page->getCollection();
            $totalRows = $page->total();
        }

        return response()->json([
            'discounts' => $discounts->map(fn (PurchaseDiscount $discount) => $this->serialize($discount))->values(),
            'totalRows' => $totalRows,
            'categories' => $this->categories(),
        ]);
    }

    public function store(SavePurchaseDiscountRequest $request)
    {
        $this->permit($request, 'purchase_discounts.create');
        $data = $request->validated();
        $data['category'] = $data['category'] ?? null;
        $discount = PurchaseDiscount::create($data);

        return response()->json([
            'message' => 'Purchase discount created successfully.',
            'discount' => $this->serialize($discount->loadCount('transactionUsages')),
        ], 201);
    }

    public function import(Request $request)
    {
        $this->permit($request, 'purchase_discounts.create');

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ]);

        $file = $request->file('file');
        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Unable to read the uploaded Excel file. Please upload a valid .xlsx, .xls, or .csv file.',
            ], 422);
        }

        if (empty($rows)) {
            return response()->json(['message' => 'The uploaded file is empty.'], 422);
        }

        // Detect header row (Name mandatory, Description optional)
        $firstRow = array_map(fn ($v) => strtolower(trim((string) $v)), $rows[0]);
        $nameCol = null;
        $descCol = null;
        $startIndex = 0;

        foreach ($firstRow as $idx => $header) {
            if ($nameCol === null && in_array($header, ['name', 'discount name', 'discount_name', 'title'], true)) {
                $nameCol = $idx;
            } elseif ($descCol === null && in_array($header, ['description', 'desc', 'notes', 'details'], true)) {
                $descCol = $idx;
            }
        }

        if ($nameCol !== null) {
            $startIndex = 1;
        } else {
            // Assume column 0 = Name, column 1 = Description if no header row matched
            $nameCol = 0;
            $descCol = 1;
        }

        $imported = 0;
        $skipped = 0;
        $errors = [];

        $existingNames = PurchaseDiscount::whereNull('deleted_at')
            ->pluck('name')
            ->map(fn ($n) => mb_strtolower(trim((string) $n)))
            ->flip()
            ->all();

        for ($i = $startIndex; $i < count($rows); $i++) {
            $row = $rows[$i];
            $rawName = trim((string) ($row[$nameCol] ?? ''));
            $rawDesc = $descCol !== null ? trim((string) ($row[$descCol] ?? '')) : '';

            // Skip completely blank rows
            if ($rawName === '' && $rawDesc === '') {
                continue;
            }

            if ($rawName === '') {
                $errors[] = 'Row ' . ($i + 1) . ': Name is required.';
                continue;
            }

            $cleanName = mb_substr(preg_replace('/\s+/', ' ', $rawName), 0, 120);
            $key = mb_strtolower($cleanName);

            if (isset($existingNames[$key])) {
                $skipped++;
                continue;
            }

            PurchaseDiscount::create([
                'name' => $cleanName,
                'category' => null,
                'description' => $rawDesc !== '' ? mb_substr($rawDesc, 0, 2000) : null,
                'status' => 'active',
            ]);
            $existingNames[$key] = true;
            $imported++;
        }

        return response()->json([
            'success' => true,
            'message' => "Import completed: {$imported} added, {$skipped} duplicate(s) skipped" . (count($errors) ? ', ' . count($errors) . ' row(s) with errors.' : '.'),
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => array_slice($errors, 0, 20),
        ]);
    }

    public function show(Request $request, PurchaseDiscount $purchaseDiscount)
    {
        $this->permit($request, 'purchase_discounts.view');

        return response()->json([
            'discount' => $this->serialize($purchaseDiscount->loadCount('transactionUsages')),
        ]);
    }

    public function update(SavePurchaseDiscountRequest $request, PurchaseDiscount $purchaseDiscount)
    {
        $this->permit($request, 'purchase_discounts.update');
        $purchaseDiscount->update($request->validated());

        return response()->json([
            'message' => 'Purchase discount updated successfully.',
            'discount' => $this->serialize($purchaseDiscount->fresh()->loadCount('transactionUsages')),
        ]);
    }

    public function destroy(Request $request, PurchaseDiscount $purchaseDiscount)
    {
        $this->permit($request, 'purchase_discounts.delete');
        if ($purchaseDiscount->transactionUsages()->exists()) {
            return response()->json([
                'message' => 'This discount is already used by a purchase transaction and cannot be deleted. Set it to inactive instead.',
            ], 422);
        }

        $purchaseDiscount->delete();

        return response()->json([
            'success' => true,
            'message' => 'Purchase discount deleted successfully.',
        ]);
    }

    private function serialize(PurchaseDiscount $discount): array
    {
        return [
            'id' => $discount->id,
            'name' => $discount->name,
            'category' => $discount->category,
            'category_label' => $discount->category_label,
            'description' => $discount->description,
            'status' => $discount->status,
            'status_label' => ucfirst($discount->status),
            'created_at' => optional($discount->created_at)->toDateTimeString(),
            'updated_at' => optional($discount->updated_at)->toDateTimeString(),
            'is_used' => (int) ($discount->transaction_usages_count ?? 0) > 0,
        ];
    }

    private function categories(): array
    {
        return [
            ['value' => 'on_invoice', 'text' => 'On Invoice Discount'],
            ['value' => 'further_discount', 'text' => 'Further Discount'],
        ];
    }

    private function permit(Request $request, string $permission): void
    {
        $user = $request->user('api');
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->effectivePermissionNames()->contains($permission)),
            403,
            'You do not have permission to manage purchase discounts.'
        );
    }
}
