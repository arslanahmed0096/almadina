<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\StoreSetting;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StorefrontCatalogSyncSeeder extends Seeder
{
    /**
     * Populate storefront settings, homepage collections, and accurate category-matched
     * dummy product images for all products that currently have no real photo.
     */
    public function run(): void
    {
        $this->assignCategoryDummyImages();
        $this->populateHomepageCollectionsAndSettings();
    }

    private function assignCategoryDummyImages(): void
    {
        $categoriesById = DB::table('categories')->pluck('name', 'id');

        $updated = 0;

        DB::table('products')
            ->whereNull('deleted_at')
            ->select('id', 'name', 'category_id', 'image')
            ->orderBy('id')
            ->chunkById(500, function ($products) use ($categoriesById, &$updated) {
                foreach ($products as $product) {
                    $currentImage = trim((string) ($product->image ?? ''));
                    $isPlaceholder = $currentImage === ''
                        || stripos($currentImage, 'no-image') !== false
                        || str_starts_with($currentImage, 'dummy-');

                    if (! $isPlaceholder) {
                        continue;
                    }

                    $catName = strtoupper((string) ($categoriesById[$product->category_id] ?? ''));
                    $prodName = strtoupper((string) ($product->name ?? ''));

                    $dummyFile = $this->resolveDummyImage($catName, $prodName);

                    if ($currentImage !== $dummyFile) {
                        DB::table('products')
                            ->where('id', $product->id)
                            ->update(['image' => $dummyFile]);
                        $updated++;
                    }
                }
            });

        if ($this->command) {
            $this->command->info("Updated dummy product images for {$updated} product(s).");
        }
    }

    private function resolveDummyImage(string $catName, string $prodName): string
    {
        // Match category name first (highest accuracy), then fall back to product name.
        foreach ([$catName, $prodName] as $text) {
            if (trim($text) === '') {
                continue;
            }
            $matched = $this->matchApplianceImage($text);
            if ($matched !== null) {
                return $matched;
            }
        }

        return 'dummy-home-appliance.jpg';
    }

    private function matchApplianceImage(string $text): ?string
    {
        // Strip AC/DC power label so fans & air coolers are never confused with air conditioners
        $clean = preg_replace('/\bAC\s*\/\s*DC\b/i', '', $text);

        if (preg_match('/ROOM AIR COOLER|AIR COOLER|ROOM COOLER|AIR PURIFIER|\bRAC\b|COOLER/', $clean)) {
            return 'dummy-air-cooler.jpg';
        }
        if (preg_match('/CEILING FAN|PEDESTAL FAN|BRACKET FAN|EXHAUST FAN|LOUVER FAN|TABLE FAN|\bCF-|FAN\b/', $clean)) {
            return 'dummy-ceiling-fan.jpg';
        }
        if (preg_match('/REFRIGERATOR|SIDE BY SIDE|\bSBS-|FRIDGE|DEEP FREEZER|FREEZER|CHILLER|VISI COOLER|\bREF-/', $clean)) {
            return 'dummy-refrigerator.jpg';
        }
        if (preg_match('/DC INVERTER|DC INV|AIR CONDITIONER|SPLIT AC|WINDOW AC|FLOOR STANDING|\bFSU-|AIR CURTAIN/', $clean)) {
            return 'dummy-ac-inverter.jpg';
        }
        if (preg_match('/LED\s*TV|SMART\s*TV|TELEVISION|ANDROID\s*TV|QLED|OLED|UHD\s*TV|\bLED-|\bTV\b/', $clean)) {
            return 'dummy-led-tv.jpg';
        }
        if (preg_match('/WASHING|WASHER|DRYER|SPINNER|LAUNDRY|\bWM-/', $clean)) {
            return 'dummy-washing-machine.jpg';
        }
        if (preg_match('/KITCHEN HOOD|\bKHD-|CHIMNEY|RANGE HOOD|HOT PLATE|INDUCATION COOKER|INDUCTION COOKER|ROTI MAKER|HOB|STOVE|COOKING RANGE|BURNER|\bKHB-/', $clean)) {
            return 'dummy-kitchen-hob.jpg';
        }
        if (preg_match('/MICROWAVE|OVEN|TOASTER|BAKING|\bMWO-/', $clean)) {
            return 'dummy-microwave-oven.jpg';
        }
        if (preg_match('/WATER DISPENSER|DISPENSER/', $clean)) {
            return 'dummy-water-dispenser.jpg';
        }
        if (preg_match('/VOLTAGE STAB|\bVS-|STABILIZER/', $clean)) {
            return 'dummy-stabilizer.jpg';
        }
        if (preg_match('/VACUUM CLEANER|VACUUM/', $clean)) {
            return 'dummy-vacuum.jpg';
        }
        if (preg_match('/AIR FRYER|SANDWICH\s*MAKER|MEAT MINCER|MINCER|KITCHEN ROBOT|DOUGH MAKER|VEGETABLE CUTTER|CHOPPER|BLENDER|JUICER|JUICE EXTRACTOR|FOOD PROCESSOR|MIXER|GRINDER|EGG BEATER|COFFEE|ESPRESSO|HAND BEATER|GRILL/', $clean)) {
            return 'dummy-kitchen-small.jpg';
        }
        if (preg_match('/GEYSER|WATER HEATER|ROOM HEATER|GAS HEATER|ELECTRIC HEATER|HEATER|\bEG-/', $clean)) {
            return 'dummy-geyser-heater.jpg';
        }
        if (preg_match('/ELECTRIC KETTLE|KETTLE/', $clean)) {
            return 'dummy-home-appliance.jpg';
        }

        return null;
    }

    private function populateHomepageCollectionsAndSettings(): void
    {
        $now = now();

        // Pick top flagship categories by active priced product count
        $topCategoryIds = DB::table('categories')
            ->join('products', function ($j) {
                $j->on('products.category_id', '=', 'categories.id')
                    ->whereNull('products.deleted_at')
                    ->where('products.is_active', 1)
                    ->where('products.hide_from_online_store', 0)
                    ->where('products.price', '>', 0);
            })
            ->whereNull('categories.deleted_at')
            ->select('categories.id', DB::raw('COUNT(products.id) as cnt'))
            ->groupBy('categories.id')
            ->orderByDesc('cnt')
            ->limit(6)
            ->pluck('categories.id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        // Base eligible online products: active, visible, priced > 0, in stock
        $inStockProductIds = DB::table('product_warehouse')
            ->whereNull('deleted_at')
            ->where('qte', '>', 0)
            ->distinct()
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Categories with exact dedicated studio photos so homepage cards always match their photo
        $exactVisualCategoryIds = DB::table('categories')
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $patterns = [
                    'REFRIGERATOR', 'SIDE BY SIDE', 'DEEP FREEZER', 'DC INVERTER', 'FLOOR STANDING',
                    'LED', 'WASHING', 'DRYER', 'KITCHEN HOB', 'GAS STOVE', 'MICROWAVE',
                    'ROOM AIR COOLER', 'WATER DISPENSER', 'CEILING FAN', 'ELECTRIC GEYSER',
                    'AIR FRYER', 'VOLTAGE STABLIZER', 'VACUUM CLEANER', 'ELECTRIC KETTLE',
                ];
                foreach ($patterns as $p) {
                    $q->orWhere('name', 'LIKE', '%' . $p . '%');
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $baseQuery = fn () => DB::table('products')
            ->whereNull('deleted_at')
            ->where('is_active', 1)
            ->where('hide_from_online_store', 0)
            ->where('price', '>', 0)
            ->when(! empty($exactVisualCategoryIds), fn ($q) => $q->whereIn('category_id', $exactVisualCategoryIds))
            ->when(! empty($inStockProductIds), fn ($q) => $q->whereIn('id', $inStockProductIds));

        // 1. Featured Products ('feature'): diverse picks across top categories
        $featuredIds = [];
        foreach ($topCategoryIds as $catId) {
            $picks = $baseQuery()
                ->where('category_id', $catId)
                ->orderByDesc('price')
                ->limit(2)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $featuredIds = array_merge($featuredIds, $picks);
        }
        $featuredIds = array_values(array_unique($featuredIds));
        if (count($featuredIds) < 12) {
            $extra = $baseQuery()
                ->whereNotIn('id', $featuredIds)
                ->orderByDesc('updated_at')
                ->limit(12 - count($featuredIds))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $featuredIds = array_values(array_unique(array_merge($featuredIds, $extra)));
        }

        // 2. Top Selling Products ('best-sellers'): actual highest-sold products
        $bestSellerIds = DB::table('sale_details')
            ->join('sales', 'sales.id', '=', 'sale_details.sale_id')
            ->join('products', 'products.id', '=', 'sale_details.product_id')
            ->whereNull('sales.deleted_at')
            ->where('sales.statut', 'completed')
            ->whereNull('products.deleted_at')
            ->where('products.is_active', 1)
            ->where('products.hide_from_online_store', 0)
            ->where('products.price', '>', 0)
            ->when(! empty($exactVisualCategoryIds), fn ($q) => $q->whereIn('products.category_id', $exactVisualCategoryIds))
            ->select('products.id', DB::raw('SUM(sale_details.quantity) as total_sold'))
            ->groupBy('products.id')
            ->orderByDesc('total_sold')
            ->limit(12)
            ->pluck('products.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($bestSellerIds) < 8) {
            $extra = $baseQuery()
                ->whereNotIn('id', $bestSellerIds)
                ->orderByDesc('id')
                ->limit(12 - count($bestSellerIds))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $bestSellerIds = array_values(array_unique(array_merge($bestSellerIds, $extra)));
        }

        // 3. On Sale ('on-sale'): products with fix_price > price (shows strikethrough savings)
        $onSaleIds = [];
        if (Schema::hasColumn('products', 'fix_price')) {
            $onSaleIds = $baseQuery()
                ->whereNotNull('fix_price')
                ->whereRaw('fix_price > price')
                ->whereNotIn('id', array_slice($featuredIds, 0, 4))
                ->orderByRaw('(fix_price - price) DESC')
                ->limit(12)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }
        if (count($onSaleIds) < 8) {
            $extra = $baseQuery()
                ->whereNotIn('id', array_merge($onSaleIds, array_slice($featuredIds, 0, 6)))
                ->orderBy('price', 'asc')
                ->limit(12 - count($onSaleIds))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $onSaleIds = array_values(array_unique(array_merge($onSaleIds, $extra)));
        }

        // 4. Deal of the Day ('deal-of-the-day'): distinct great-value picks
        $dealExclude = array_slice($onSaleIds, 0, 6);
        $dealIds = [];
        if (Schema::hasColumn('products', 'fix_price')) {
            $dealIds = $baseQuery()
                ->whereNotNull('fix_price')
                ->whereRaw('fix_price > price')
                ->whereNotIn('id', $dealExclude)
                ->orderByRaw('((fix_price - price) / fix_price) DESC')
                ->limit(8)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }
        if (count($dealIds) < 6) {
            $extra = $baseQuery()
                ->whereNotIn('id', array_merge($dealIds, $dealExclude))
                ->orderByDesc('price')
                ->limit(8 - count($dealIds))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $dealIds = array_values(array_unique(array_merge($dealIds, $extra)));
        }

        $collectionsConfig = [
            'feature' => ['title' => 'Featured Products', 'sort_order' => 1, 'limit' => 12, 'ids' => $featuredIds],
            'best-sellers' => ['title' => 'Top Selling Products', 'sort_order' => 2, 'limit' => 12, 'ids' => $bestSellerIds],
            'deal-of-the-day' => ['title' => 'Deal of the Day', 'sort_order' => 3, 'limit' => 8, 'ids' => $dealIds],
            'on-sale' => ['title' => 'On Sale', 'sort_order' => 4, 'limit' => 12, 'ids' => $onSaleIds],
        ];

        foreach ($collectionsConfig as $slug => $cfg) {
            $collection = Collection::updateOrCreate(
                ['slug' => $slug],
                [
                    'title' => $cfg['title'],
                    'limit' => $cfg['limit'],
                    'sort_order' => $cfg['sort_order'],
                ]
            );

            DB::table('collection_product')->where('collection_id', $collection->id)->delete();

            $rows = [];
            foreach (array_values($cfg['ids']) as $idx => $productId) {
                $rows[] = [
                    'collection_id' => $collection->id,
                    'product_id' => $productId,
                    'sort_order' => $idx + 1,
                    'pinned' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            if (! empty($rows)) {
                DB::table('collection_product')->insert($rows);
            }
        }

        // Sync store_settings with real company info + populated homepage_lineup + top_category_ids
        $company = DB::table('settings')->first();
        $storeSetting = StoreSetting::first();
        if ($storeSetting) {
            $storeSetting->store_name = $company->CompanyName ?? 'Al Madina Electronics';
            $storeSetting->contact_phone = $company->CompanyPhone ?? '0314-4901626';
            $storeSetting->contact_email = $company->email ?? 'almadinaelectronicspak@gmail.com';
            $storeSetting->contact_address = $company->CompanyAdress ?? "Al Madina Plaza, People's Colony Stop, Attock";
            $storeSetting->hero_title = 'Reliable Appliances for Every Home';
            $storeSetting->hero_subtitle = 'Top brands. Latest technology. Trusted by millions of households in Pakistan.';
            $storeSetting->seo_meta_title = 'Al Madina Electronics — Home Appliances & Electronics in Pakistan';
            $storeSetting->seo_meta_description = 'Shop genuine home appliances, refrigerators, DC inverter ACs, LED TVs, washing machines and kitchen appliances at Al Madina Electronics with official brand warranty.';
            $storeSetting->topbar_text_left = 'Delivering Across Pakistan | Genuine Brand Warranty';
            $storeSetting->topbar_text_right = 'Call / WhatsApp: ' . ($company->CompanyPhone ?? '0314-4901626');
            $storeSetting->footer_text = 'Al Madina Electronics & Home Appliances — Genuine products, official brand warranty, and dependable after-sales support across Attock, Hazro & Kamra.';
            $storeSetting->top_category_ids = $topCategoryIds;
            $storeSetting->hero_product_ids = array_slice($featuredIds, 0, 2);
            $storeSetting->homepage_lineup = [
                ['type' => 'hero'],
                ['type' => 'collection', 'slug' => 'feature', 'limit' => 8, 'layout' => 'grid', 'title_override' => 'Featured Products'],
                ['type' => 'collection', 'slug' => 'best-sellers', 'limit' => 8, 'layout' => 'grid', 'title_override' => 'Top Selling Products'],
                [
                    'type' => 'collection',
                    'slug' => 'deal-of-the-day',
                    'limit' => 8,
                    'layout' => 'grid',
                    'title_override' => 'Deal of the Day',
                    'expires_at' => Carbon::now()->addDays(7)->endOfDay()->toIso8601String(),
                ],
                ['type' => 'collection', 'slug' => 'on-sale', 'limit' => 8, 'layout' => 'grid', 'title_override' => 'On Sale'],
                ['type' => 'newsletter'],
            ];
            $storeSetting->save();
        }

        if ($this->command) {
            $this->command->info('Populated homepage collections (feature, best-sellers, deal-of-the-day, on-sale) and synced Store Settings.');
        }
    }
}
