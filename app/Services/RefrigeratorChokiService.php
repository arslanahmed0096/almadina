<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\product_warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RefrigeratorChokiService
{
    /**
     * Determine whether a product is a Refrigerator (and not itself a Ref Stand / Choki).
     */
    public static function isRefrigerator(?Product $product): bool
    {
        if (! $product) {
            return false;
        }

        $catName = strtoupper((string) optional($product->category)->name);
        if ($catName === '' && $product->category_id) {
            $catName = strtoupper((string) Category::where('id', $product->category_id)->value('name'));
        }

        if (str_contains($catName, 'STAND') || str_contains($catName, 'CHOKI')) {
            return false;
        }

        if (str_contains($catName, 'REFRIGERATOR') || $catName === 'REF') {
            return true;
        }

        // Also check multi-category pivot if loaded/present
        if (DB::table('category_product')
            ->join('categories', 'categories.id', '=', 'category_product.category_id')
            ->where('category_product.product_id', $product->id)
            ->whereNull('categories.deleted_at')
            ->where('categories.name', 'like', '%REFRIGERATOR%')
            ->exists()) {
            return true;
        }

        return false;
    }

    /**
     * List all active REF STAND {Choki} products for dropdown selection.
     */
    public static function listChokiProducts(): Collection
    {
        $chokiCatIds = Category::whereNull('deleted_at')
            ->where(function ($q) {
                $q->where('name', 'like', '%CHOKI%')
                    ->orWhere('name', 'like', '%REF STAND%');
            })
            ->pluck('id');

        $query = Product::whereNull('deleted_at')
            ->where('is_active', 1);

        if ($chokiCatIds->isNotEmpty()) {
            $query->whereIn('category_id', $chokiCatIds);
        } else {
            $query->where('name', 'like', '%REF STAND%');
        }

        return $query->orderBy('name')->get(['id', 'code', 'alt_model_number', 'name', 'cost', 'purchase_price', 'price']);
    }

    /**
     * Resolve the matching Choki (Ref Stand) product for a given Refrigerator product
     * and return a cart-ready payload for Create Sale & POS.
     */
    public static function resolveChokiForProduct(Product $refProduct, ?int $warehouseId = null): ?array
    {
        if (! self::isRefrigerator($refProduct)) {
            return null;
        }

        $choki = null;

        // 1. Explicit mapping on the refrigerator product
        if (! empty($refProduct->choki_product_id)) {
            $choki = Product::with('unitSale')
                ->whereNull('deleted_at')
                ->where('id', (int) $refProduct->choki_product_id)
                ->first();
        }

        // 2. Smart auto-match by refrigerator model/size hint when not explicitly mapped
        if (! $choki) {
            $chokis = self::listChokiProducts();
            if ($chokis->isEmpty()) {
                return null;
            }

            $refName = strtoupper((string) $refProduct->name);
            $preferredSizePattern = self::inferStandSizePattern($refName);

            // Prefer matching size (and Plastic standard over fancy/wood unless only wood exists)
            $matched = $chokis->first(function ($c) use ($preferredSizePattern) {
                $n = strtoupper((string) $c->name);
                return str_contains($n, $preferredSizePattern) && str_contains($n, 'PLASTIC') && ! str_contains($n, 'FANCY') && ! str_contains($n, 'WHEEL');
            }) ?: $chokis->first(function ($c) use ($preferredSizePattern) {
                return str_contains(strtoupper((string) $c->name), $preferredSizePattern);
            }) ?: $chokis->first(function ($c) {
                return str_contains(strtoupper((string) $c->name), '23*25') && str_contains(strtoupper((string) $c->name), 'PLASTIC');
            }) ?: $chokis->first();

            if ($matched) {
                $choki = Product::with('unitSale')->where('id', $matched->id)->first();
            }
        }

        if (! $choki) {
            return null;
        }

        // Resolve effective cost of the Choki (purchase_price -> latest purchase -> cost -> price)
        $pricingService = app(ProductMarginPricingService::class);
        $effectivePurchase = $pricingService->effectivePurchasePrice($choki);
        $chokiCost = (float) ($effectivePurchase['price'] ?? 0);
        if ($chokiCost <= 0) {
            $chokiCost = (float) ($choki->purchase_price ?: $choki->cost ?: $choki->price ?: 0);
        }
        $chokiCost = round(max(0, $chokiCost), 2);

        // Current stock in selected warehouse
        $stock = 0.0;
        if ($warehouseId) {
            $pw = product_warehouse::where('warehouse_id', $warehouseId)
                ->where('product_id', $choki->id)
                ->whereNull('deleted_at')
                ->first();
            if ($pw) {
                $stock = (float) $pw->qte;
            }
        } else {
            $stock = (float) product_warehouse::where('product_id', $choki->id)
                ->whereNull('deleted_at')
                ->sum('qte');
        }

        return [
            'id' => (int) $choki->id,
            'code' => (string) $choki->code,
            'alt_model_number' => (string) ($choki->alt_model_number ?: $choki->code),
            'name' => (string) $choki->name,
            'product_type' => (string) ($choki->type ?: 'is_single'),
            'sale_unit_id' => $choki->unit_sale_id ?: $choki->unit_id,
            'unitSale' => optional($choki->unitSale)->ShortName ?: 'Pc',
            'choki_cost' => $chokiCost,
            'stock' => $stock,
            'is_imei' => (bool) $choki->is_imei,
        ];
    }

    /**
     * Infer the most appropriate Ref Stand size pattern (e.g. 22*22, 23*25, 24*27, 26*29)
     * from a refrigerator model name when choki_product_id is not manually assigned.
     */
    private static function inferStandSizePattern(string $refNameUpper): string
    {
        // Extra-large / Side-by-Side / 4-Door / French Door
        if (preg_match('/(SBS|SIDE\s*BY\s*SIDE|4\s*DOOR|FRENCH|T-DOOR|7650|628|676|700|650|580|600)/', $refNameUpper)) {
            return '26*29';
        }

        // Mini / Compact / Single Door
        if (preg_match('/(MINI|SINGLE\s*DOOR|BAR\s*FRIDGE|4890|9101|9106|9110|9115|14\*14|22\*22)/', $refNameUpper)) {
            return '22*22';
        }

        // Large double-door models (15–18 CFT / 9191 / 9193 / 91999 / 458 / 438 / 418 / 21960 etc.)
        if (preg_match('/(9191|9193|9195|9199|91999|458|438|478|538|578|418|21960|16\s*CFT|17\s*CFT|18\s*CFT|LARGE)/', $refNameUpper)) {
            return '24*27';
        }

        // Standard medium refrigerator stand (most common — 23*25 Plastic)
        return '23*25';
    }
}
