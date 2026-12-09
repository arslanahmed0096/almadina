<?php

namespace App\Http\Controllers;

use App\Models\PricingLevel;
use App\Models\PricingLevelDetail;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ProductMarginPricingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PricingLevelController extends Controller
{
    private const PRICE_FIELDS = [
        'invoice_print_price',
        'company_rb_price',
        'mrp_price',
        'cost',
        'fix_price',
        'price',
        'wholesale_price',
        'min_price',
    ];

    public function index(Request $request)
    {
        $this->authorizePricingLevel($request, 'pricing_level_view');

        $user = $request->user('api');
        $requestedLimit = (int) $request->input('limit', 10);
        $showAll = $requestedLimit === -1;
        $limit = $showAll ? null : max(1, min($requestedLimit, 100));
        $sortField = (string) $request->input('SortField', 'id');
        $sortType = strtolower((string) $request->input('SortType', 'desc'));
        $allowedSorts = ['id', 'date', 'brand_id', 'category_id', 'total_products', 'created_at'];
        if (! in_array($sortField, $allowedSorts, true)) {
            $sortField = 'id';
        }
        if (! in_array($sortType, ['asc', 'desc'], true)) {
            $sortType = 'desc';
        }

        $query = PricingLevel::query()
            ->with(['brand:id,name', 'category:id,name', 'user:id,username'])
            ->whereNull('deleted_at');

        if (Schema::hasColumn('pricing_levels', 'entry_type')) {
            $entryType = $request->input('entry_type', 'standard') === 'fix_price' ? 'fix_price' : 'standard';
            $query->where('entry_type', $entryType);
        }

        if (! $user->hasRecordView()) {
            $query->where('user_id', $user->id);
        }

        if ($request->filled('date')) {
            $query->whereDate('date', $request->input('date'));
        }
        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->integer('brand_id'));
        }
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($subQuery) use ($search) {
                $subQuery->whereHas('brand', fn ($brand) => $brand->where('name', 'LIKE', "%{$search}%"))
                    ->orWhereHas('category', fn ($category) => $category->where('name', 'LIKE', "%{$search}%"))
                    ->orWhere('total_products', $search);
            });
        }

        $totalRows = (clone $query)->count();
        if ($showAll) {
            $limit = max($totalRows, 1);
        }

        $entries = $query->orderBy($sortField, $sortType)
            ->paginate($limit);

        $rows = $entries->getCollection()->map(fn (PricingLevel $entry) => [
            'id' => $entry->id,
            'date' => $entry->date ? $entry->date->toDateString() : null,
            'created_at' => $entry->created_at?->toIso8601String(),
            'brand' => $entry->brand?->name ?: 'N/D',
            'category' => $entry->category?->name ?: 'N/D',
            'brand_id' => $entry->brand_id,
            'category_id' => $entry->category_id,
            'total_products' => $entry->total_products,
            'created_by' => $entry->user?->username ?: 'N/D',
        ])->values();

        return response()->json([
            'pricing_levels' => $rows,
            'totalRows' => $totalRows,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizePricingLevel($request, 'pricing_level_add');
        $validated = $this->validateEntry($request);
        $prepared = $this->prepareDetails($validated, $request->user('api'));

        $entry = DB::transaction(function () use ($request, $validated, $prepared) {
            $entry = PricingLevel::create(array_filter([
                'entry_type' => Schema::hasColumn('pricing_levels', 'entry_type') ? 'standard' : null,
                'date' => now()->toDateString(),
                'time' => now()->toTimeString(),
                'brand_id' => $validated['brand_id'],
                'category_id' => $validated['category_id'],
                'user_id' => $request->user('api')->id,
                'total_products' => collect($prepared)->pluck('product_id')->unique()->count(),
            ], fn ($value) => $value !== null));

            $this->applyAndStoreDetails($entry, $prepared);

            return $entry;
        });

        return response()->json([
            'success' => true,
            'id' => $entry->id,
            'message' => 'Pricing level entry created successfully.',
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $this->authorizePricingLevel($request, ['pricing_level_view', 'pricing_level_edit']);
        $entry = $this->findVisibleEntry($request, $id);
        $entry->load(['brand:id,name', 'category:id,name']);

        $details = PricingLevelDetail::query()
            ->with(['product.brand', 'product.category', 'product.categories', 'variant'])
            ->whereHas('product', fn ($productQuery) => $productQuery
                ->visibleTo($request->user('api'))
                ->where('is_active', 1))
            ->where('pricing_level_id', $entry->id)
            ->orderBy(
                Product::select('name')->whereColumn('products.id', 'pricing_level_details.product_id')
            )
            ->orderBy('product_variant_id')
            ->get();

        $products = $details->groupBy('product_id')->map(function ($productDetails) {
            $first = $productDetails->first();
            $product = $first->product;
            if (! $product) {
                return null;
            }

            $payload = [
                'id' => $product->id,
                'name' => $product->name,
                'code' => $product->code,
                'product_type' => $product->type,
                'created_at' => $product->created_at?->toIso8601String(),
                'brand_id' => $product->brand_id,
                'brand' => $product->brand?->name ?: 'N/D',
                'category_id' => $product->category_id,
                'category' => $product->category?->name,
                'categories_display' => $product->categories->isNotEmpty()
                    ? $product->categories->pluck('name')->filter()->unique()->values()->implode("\n")
                    : $product->category?->name,
                'pricing_variants' => [],
            ];

            if ($product->type === 'is_variant') {
                $payload['pricing_variants'] = $productDetails->map(function ($detail) {
                    $variant = $detail->variant;
                    $row = [
                        'id' => $detail->product_variant_id,
                        'name' => $variant?->name ?: 'Deleted variant',
                        'code' => $variant?->code ?: '',
                    ];
                    return array_merge($row, $this->currentPrices($variant, $detail));
                })->values()->all();
            } else {
                $payload = array_merge($payload, $this->currentPrices($product, $first));
            }

            return $payload;
        })->filter()->values();

        return response()->json([
            'entry' => [
                'id' => $entry->id,
                'entry_type' => $entry->entry_type ?? 'standard',
                'date' => $entry->date?->toDateString(),
                'brand_id' => $entry->brand_id,
                'brand' => $entry->brand?->name ?: 'N/D',
                'category_id' => $entry->category_id,
                'category' => $entry->category?->name ?: 'N/D',
                'total_products' => $entry->total_products,
            ],
            'products' => $products,
        ]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizePricingLevel($request, 'pricing_level_edit');
        $entry = $this->findVisibleEntry($request, $id);
        $validated = $this->validateEntry($request);

        if ((int) $entry->brand_id !== (int) $validated['brand_id'] ||
            (int) $entry->category_id !== (int) $validated['category_id']) {
            throw ValidationException::withMessages([
                'entry' => ['The brand and category of an existing pricing level entry cannot be changed.'],
            ]);
        }

        $prepared = $this->prepareDetails($validated, $request->user('api'));
        $existingKeys = $entry->details()->get()->map(fn ($detail) => $this->detailKey(
            $detail->product_id,
            $detail->product_variant_id
        ))->sort()->values()->all();
        $requestedKeys = collect($prepared)->map(fn ($detail) => $this->detailKey(
            $detail['product_id'],
            $detail['product_variant_id']
        ))->sort()->values()->all();

        if ($existingKeys !== $requestedKeys) {
            throw ValidationException::withMessages([
                'details' => ['Editing must retain the same products and variants as the original pricing level entry.'],
            ]);
        }

        DB::transaction(function () use ($entry, $prepared) {
            $entry->details()->delete();
            $entry->update([
                'total_products' => collect($prepared)->pluck('product_id')->unique()->count(),
            ]);
            $this->applyAndStoreDetails($entry, $prepared);
        });

        return response()->json([
            'success' => true,
            'message' => 'Pricing level entry updated successfully.',
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $this->authorizePricingLevel($request, 'pricing_level_delete');
        $entry = $this->findVisibleEntry($request, $id);
        $entry->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Create a new Fix Price Level entry, updating only Fixed Price (invoice_print_price)
     * on matching products/variants without altering any other pricing level fields.
     */
    public function storeFixPrice(Request $request)
    {
        $this->authorizePricingLevel($request, ['pricing_level_add', 'pricing_level_edit']);
        $validated = $this->validateFixPriceEntry($request);
        $prepared = $this->prepareFixPriceDetails($validated, $request->user('api'));

        $entry = DB::transaction(function () use ($request, $validated, $prepared) {
            $entry = PricingLevel::create(array_filter([
                'entry_type' => Schema::hasColumn('pricing_levels', 'entry_type') ? 'fix_price' : null,
                'date' => now()->toDateString(),
                'time' => now()->toTimeString(),
                'brand_id' => $validated['brand_id'],
                'category_id' => $validated['category_id'],
                'user_id' => $request->user('api')->id,
                'total_products' => collect($prepared)->pluck('product_id')->unique()->count(),
            ], fn ($value) => $value !== null));

            $this->applyAndStoreFixPriceDetails($entry, $prepared);

            return $entry;
        });

        return response()->json([
            'success' => true,
            'id' => $entry->id,
            'updated_count' => count($prepared),
            'message' => 'Fix price level entry created successfully.',
        ], 201);
    }

    /**
     * Update an existing Fix Price Level entry, updating only Fixed Price (invoice_print_price).
     */
    public function updateFixPrice(Request $request, $id)
    {
        $this->authorizePricingLevel($request, ['pricing_level_edit', 'pricing_level_add']);
        $entry = $this->findVisibleEntry($request, $id);
        $validated = $this->validateFixPriceEntry($request);

        if ((int) $entry->brand_id !== (int) $validated['brand_id'] ||
            (int) $entry->category_id !== (int) $validated['category_id']) {
            throw ValidationException::withMessages([
                'entry' => ['The brand and category of an existing fix price level entry cannot be changed.'],
            ]);
        }

        $prepared = $this->prepareFixPriceDetails($validated, $request->user('api'));

        DB::transaction(function () use ($entry, $prepared) {
            $entry->details()->delete();
            $entry->update([
                'total_products' => collect($prepared)->pluck('product_id')->unique()->count(),
            ]);
            $this->applyAndStoreFixPriceDetails($entry, $prepared);
        });

        return response()->json([
            'success' => true,
            'updated_count' => count($prepared),
            'message' => 'Fix price level entry updated successfully.',
        ]);
    }

    private function validateFixPriceEntry(Request $request): array
    {
        return $request->validate([
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'details.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'details.*.invoice_print_price' => ['required', 'numeric', 'min:0'],
        ]);
    }

    private function prepareFixPriceDetails(array $validated, $user): array
    {
        $productIds = collect($validated['details'])->pluck('product_id')->unique()->values();
        $products = Product::query()
            ->visibleTo($user)
            ->whereIn('id', $productIds)
            ->whereNull('deleted_at')
            ->where('is_active', 1)
            ->get()
            ->keyBy('id');

        if ($products->count() !== $productIds->count()) {
            throw ValidationException::withMessages(['details' => ['One or more products are unavailable.']]);
        }

        $seen = [];
        $rows = [];
        foreach ($validated['details'] as $detail) {
            $product = $products->get((int) $detail['product_id']);
            if ((int) $product->brand_id !== (int) $validated['brand_id'] ||
                (int) $product->category_id !== (int) $validated['category_id']) {
                throw ValidationException::withMessages([
                    'details' => ['Every product must belong to the selected brand and category.'],
                ]);
            }

            $variantId = $detail['product_variant_id'] ?? null;
            if ($product->type === 'is_variant') {
                if (! $variantId || ! ProductVariant::where('id', $variantId)
                    ->where('product_id', $product->id)
                    ->whereNull('deleted_at')
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'details' => ["A valid variant is required for {$product->name}."],
                    ]);
                }
            } elseif ($variantId) {
                throw ValidationException::withMessages([
                    'details' => ["{$product->name} does not accept variant pricing."],
                ]);
            }

            $key = $this->detailKey($product->id, $variantId);
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['details' => ['Duplicate product rows are not allowed.']]);
            }
            $seen[$key] = true;

            $rows[] = [
                'product_id' => $product->id,
                'product_variant_id' => $variantId ? (int) $variantId : null,
                'invoice_print_price' => (float) $detail['invoice_print_price'],
            ];
        }

        return $rows;
    }

    private function applyAndStoreFixPriceDetails(PricingLevel $entry, array $rows): void
    {
        $pricingService = app(ProductMarginPricingService::class);

        foreach ($rows as $row) {
            if ($row['product_variant_id']) {
                $model = ProductVariant::where('product_id', $row['product_id'])
                    ->whereNull('deleted_at')
                    ->findOrFail($row['product_variant_id']);
            } else {
                $model = Product::whereNull('deleted_at')->findOrFail($row['product_id']);
            }

            $purchasePrice = (float) $pricingService->effectivePurchasePrice($model)['price'];
            $furtherDiscountedPrice = (float) ($model->further_discounted_price ?? $purchasePrice);
            $wholesale = (float) ($model instanceof ProductVariant ? ($model->wholesale ?? 0) : ($model->wholesale_price ?? 0));

            $model->invoice_print_price = $row['invoice_print_price'];
            $model->save();

            PricingLevelDetail::create([
                'pricing_level_id' => $entry->id,
                'product_id' => $row['product_id'],
                'product_variant_id' => $row['product_variant_id'],
                'company_rb_price' => (float) ($model->company_rb_price ?? 0),
                'mrp_price' => (float) ($model->mrp_price ?? 0),
                'cost' => (float) ($model->cost ?? 0),
                'purchase_price' => $purchasePrice,
                'pricing_margins' => $model->pricing_margins ?: [],
                'further_discounts' => $model->further_discounts ?: [],
                'further_discounted_price' => $furtherDiscountedPrice,
                'fix_price' => (float) ($model->fix_price ?? 0),
                'invoice_print_price' => (float) $model->invoice_print_price,
                'price' => (float) ($model->price ?? 0),
                'wholesale_price' => $wholesale,
                'min_price' => (float) ($model->min_price ?? 0),
                'previous_company_rb_price' => (float) ($model->company_rb_price ?? 0),
                'previous_mrp_price' => (float) ($model->mrp_price ?? 0),
                'previous_cost' => (float) ($model->cost ?? 0),
                'previous_purchase_price' => $purchasePrice,
                'previous_pricing_margins' => $model->pricing_margins ?: [],
                'previous_further_discounts' => $model->further_discounts ?: [],
                'previous_further_discounted_price' => $furtherDiscountedPrice,
                'previous_fix_price' => (float) ($model->fix_price ?? 0),
                'previous_price' => (float) ($model->price ?? 0),
                'previous_wholesale_price' => $wholesale,
                'previous_min_price' => (float) ($model->min_price ?? 0),
            ]);
        }
    }

    private function validateEntry(Request $request): array
    {
        $rules = [
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'details.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'details.*.pricing_margins' => ['nullable', 'array'],
            'details.*.pricing_margins.*.type' => ['required', 'in:percentage,fixed'],
            'details.*.pricing_margins.*.value' => ['required', 'numeric', 'min:0'],
            'details.*.pricing_margins.*.label' => ['nullable', 'string', 'max:100'],
            'details.*.pricing_margins.*.round_to' => ['nullable', 'integer', 'in:1,10,50,100,500,1000'],
            'details.*.further_discounts' => ['nullable', 'array'],
            'details.*.further_discounts.*.label' => ['required', 'string', 'max:100'],
            'details.*.further_discounts.*.type' => ['required', 'in:percentage,fixed'],
            'details.*.further_discounts.*.value' => ['required', 'numeric', 'min:0'],
            'details.*.cost_updated' => ['sometimes', 'boolean'],
        ];
        foreach (self::PRICE_FIELDS as $field) {
            $rules["details.*.{$field}"] = $field === 'invoice_print_price'
                ? ['nullable', 'numeric', 'min:0']
                : ['required', 'numeric', 'min:0'];
        }

        return $request->validate($rules);
    }

    private function prepareDetails(array $validated, $user): array
    {
        $productIds = collect($validated['details'])->pluck('product_id')->unique()->values();
        $products = Product::query()
            ->visibleTo($user)
            ->whereIn('id', $productIds)
            ->whereNull('deleted_at')
            ->where('is_active', 1)
            ->get()
            ->keyBy('id');

        if ($products->count() !== $productIds->count()) {
            throw ValidationException::withMessages(['details' => ['One or more products are unavailable.']]);
        }

        $seen = [];
        $prepared = [];
        foreach ($validated['details'] as $detail) {
            $product = $products->get((int) $detail['product_id']);
            if ((int) $product->brand_id !== (int) $validated['brand_id'] ||
                (int) $product->category_id !== (int) $validated['category_id']) {
                throw ValidationException::withMessages([
                    'details' => ['Every product must belong to the selected brand and category.'],
                ]);
            }

            $variantId = $detail['product_variant_id'] ?? null;
            if ($product->type === 'is_variant') {
                if (! $variantId || ! ProductVariant::where('id', $variantId)
                    ->where('product_id', $product->id)
                    ->whereNull('deleted_at')
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'details' => ["A valid variant is required for {$product->name}."],
                    ]);
                }
            } elseif ($variantId) {
                throw ValidationException::withMessages([
                    'details' => ["{$product->name} does not accept variant pricing."],
                ]);
            }

            $key = $this->detailKey($product->id, $variantId);
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['details' => ['Duplicate product pricing rows are not allowed.']]);
            }
            $seen[$key] = true;

            $row = [
                'product_id' => $product->id,
                'product_variant_id' => $variantId ? (int) $variantId : null,
            ];
            foreach (self::PRICE_FIELDS as $field) {
                if ($field === 'invoice_print_price' && ! array_key_exists($field, $detail)) {
                    continue;
                }
                $row[$field] = (float) $detail[$field];
            }
            $row['cost_updated'] = (bool) ($detail['cost_updated'] ?? false);
            $row['pricing_margins'] = array_key_exists('pricing_margins', $detail)
                ? collect($detail['pricing_margins'] ?? [])->map(fn ($margin) => [
                    'type' => $margin['type'],
                    'value' => (float) $margin['value'],
                    'label' => trim((string) ($margin['label'] ?? '')),
                    'round_to' => (int) ($margin['round_to'] ?? 1),
                ])->values()->all()
                : null;
            $row['further_discounts'] = array_key_exists('further_discounts', $detail)
                ? collect($detail['further_discounts'] ?? [])->map(fn ($discount) => [
                    'label' => trim((string) ($discount['label'] ?? '')),
                    'type' => $discount['type'],
                    'value' => (float) $discount['value'],
                ])->values()->all()
                : null;
            $prepared[] = $row;
        }

        return $prepared;
    }

    private function applyAndStoreDetails(PricingLevel $entry, array $details): void
    {
        $pricingService = app(ProductMarginPricingService::class);

        foreach ($details as $detail) {
            $prices = collect($detail)->only(self::PRICE_FIELDS)->all();
            if ($detail['product_variant_id']) {
                $model = ProductVariant::where('product_id', $detail['product_id'])
                    ->whereNull('deleted_at')
                    ->findOrFail($detail['product_variant_id']);
                $attributes = [
                    'company_rb_price' => $prices['company_rb_price'],
                    'mrp_price' => $prices['mrp_price'],
                    'cost' => $prices['cost'],
                    'fix_price' => $prices['fix_price'],
                    'price' => $prices['price'],
                    'wholesale' => $prices['wholesale_price'],
                    'min_price' => $prices['min_price'],
                ];
                if (array_key_exists('invoice_print_price', $prices)) {
                    $attributes['invoice_print_price'] = $prices['invoice_print_price'];
                }
            } else {
                $model = Product::whereNull('deleted_at')->findOrFail($detail['product_id']);
                $attributes = $prices;
            }

            $previousPrices = [
                'company_rb_price' => (float) ($model->company_rb_price ?? 0),
                'mrp_price' => (float) ($model->mrp_price ?? 0),
                'cost' => (float) ($model->cost ?? 0),
                'purchase_price' => (float) $pricingService->effectivePurchasePrice($model)['price'],
                'further_discounted_price' => (float) ($model->further_discounted_price
                    ?? $pricingService->effectivePurchasePrice($model)['price']),
                'fix_price' => (float) ($model->fix_price ?? 0),
                'price' => (float) ($model->price ?? 0),
                'wholesale_price' => (float) ($model instanceof ProductVariant
                    ? ($model->wholesale ?? 0)
                    : ($model->wholesale_price ?? 0)),
                'min_price' => (float) ($model->min_price ?? 0),
            ];
            $previousMargins = $model->pricing_margins ?: [];
            $previousFurtherDiscounts = $model->further_discounts ?: [];

            $model->fill($attributes);
            // Product Cost is an independent pricing-level field. The purchase
            // price displayed here is always the invoice total divided by qty.
            $model->purchase_price = $pricingService->effectivePurchasePrice($model)['price'];
            $margins = $detail['pricing_margins'] ?? ($model->pricing_margins ?: []);
            $model->further_discounts = $detail['further_discounts'] ?? ($model->further_discounts ?: []);
            $pricingService->apply($model, $margins);
            $model->save();

            PricingLevelDetail::create([
                'pricing_level_id' => $entry->id,
                'product_id' => $detail['product_id'],
                'product_variant_id' => $detail['product_variant_id'],
                'company_rb_price' => $model->company_rb_price,
                'mrp_price' => $model->mrp_price,
                'cost' => $model->cost,
                'purchase_price' => $model->purchase_price,
                'pricing_margins' => $model->pricing_margins,
                'further_discounts' => $model->further_discounts,
                'further_discounted_price' => $model->further_discounted_price,
                'fix_price' => $model->fix_price,
                'invoice_print_price' => $model->invoice_print_price,
                'price' => $model->price,
                'wholesale_price' => $model instanceof ProductVariant
                    ? $model->wholesale
                    : $model->wholesale_price,
                'min_price' => $model->min_price,
                'previous_company_rb_price' => $previousPrices['company_rb_price'],
                'previous_mrp_price' => $previousPrices['mrp_price'],
                'previous_cost' => $previousPrices['cost'],
                'previous_purchase_price' => $previousPrices['purchase_price'],
                'previous_pricing_margins' => $previousMargins,
                'previous_further_discounts' => $previousFurtherDiscounts,
                'previous_further_discounted_price' => $previousPrices['further_discounted_price'],
                'previous_fix_price' => $previousPrices['fix_price'],
                'previous_price' => $previousPrices['price'],
                'previous_wholesale_price' => $previousPrices['wholesale_price'],
                'previous_min_price' => $previousPrices['min_price'],
            ]);
        }
    }

    /**
     * Pricing Level is a current-price editor. Saved details remain snapshots
     * for history, while purchases can reprice a product after entry creation.
     */
    private function currentPrices($model, PricingLevelDetail $detail): array
    {
        $pricingService = app(ProductMarginPricingService::class);
        if ($model) {
            $pricingService->syncIfStale($model);
        }

        $prices = [];
        foreach (self::PRICE_FIELDS as $field) {
            $modelField = $model instanceof ProductVariant && $field === 'wholesale_price'
                ? 'wholesale'
                : $field;
            $prices[$field] = (float) ($model ? $model->{$modelField} : $detail->{$field});
        }

        $prices['purchase_price'] = $model
            ? (float) $pricingService->effectivePurchasePrice($model)['price']
            : (float) ($detail->purchase_price ?? 0);
        $prices['pricing_margins'] = $model
            ? ($model->pricing_margins ?: [])
            : ($detail->pricing_margins ?: []);
        $prices['further_discounts'] = $model
            ? ($model->further_discounts ?: [])
            : ($detail->further_discounts ?: []);
        $prices['further_discounted_price'] = $model
            ? (float) ($model->further_discounted_price ?? $prices['purchase_price'])
            : (float) ($detail->further_discounted_price ?? $prices['purchase_price']);

        return $prices;
    }

    private function findVisibleEntry(Request $request, $id): PricingLevel
    {
        $user = $request->user('api');
        $query = PricingLevel::query()->whereNull('deleted_at');
        if (! $user->hasRecordView()) {
            $query->where('user_id', $user->id);
        }

        return $query->findOrFail($id);
    }

    private function authorizePricingLevel(Request $request, array|string $requiredPermissions): void
    {
        $user = $request->user('api');
        $requiredPermissions = (array) $requiredPermissions;
        $hasPermission = $user
            && $user->effectivePermissionNames()->intersect($requiredPermissions)->isNotEmpty();

        abort_unless(
            $hasPermission,
            403,
            'Permission denied: '.implode(' or ', $requiredPermissions)
        );
    }

    private function detailKey($productId, $variantId): string
    {
        return (int) $productId.':'.($variantId ? (int) $variantId : 0);
    }
}
