<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ZipArchive;

class BulkProductImageController extends BaseController
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private function authorizeAccess(Request $request): void
    {
        $user = $request->user('api') ?: auth()->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $isSuperAdmin = (int) ($user->role_id ?? 0) === 1;
        $allowed = $isSuperAdmin
            || $user->effectivePermissionNames()
                ->intersect(['products_edit', 'products_add'])
                ->isNotEmpty();

        if (! $allowed) {
            abort(403, 'You do not have permission to upload product images.');
        }
    }

    public function list(Request $request)
    {
        $this->authorizeAccess($request);

        $scope = (string) $request->input('scope', 'homepage');
        $search = trim((string) $request->input('search', ''));
        $categoryId = $request->filled('category_id') ? (int) $request->input('category_id') : null;
        $perPage = min(100, max(10, (int) $request->input('per_page', 25)));

        $homepageProductIds = [];
        $collectionsByProduct = collect();
        if (Schema::hasTable('collections') && Schema::hasTable('collection_product')) {
            $rows = DB::table('collection_product')
                ->join('collections', 'collections.id', '=', 'collection_product.collection_id')
                ->whereIn('collections.slug', ['feature', 'best-sellers', 'deal-of-the-day', 'on-sale'])
                ->select('collection_product.product_id', 'collections.title')
                ->get();

            $homepageProductIds = $rows->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
            $collectionsByProduct = $rows->groupBy('product_id')->map(
                fn ($items) => $items->pluck('title')->unique()->values()->all()
            );
        }

        $query = Product::query()
            ->with(['category:id,name', 'brand:id,name', 'images:id,product_id,image_path,is_main,sort_order'])
            ->whereNull('deleted_at');

        if ($scope === 'homepage' && ! empty($homepageProductIds)) {
            $query->whereIn('id', $homepageProductIds);
        } elseif ($scope === 'dummy') {
            $query->where(function ($q) {
                $q->whereNull('image')
                    ->orWhere('image', '')
                    ->orWhere('image', 'like', '%no-image%')
                    ->orWhere('image', 'like', 'dummy-%');
            });
        } elseif ($scope === 'real') {
            $query->whereNotNull('image')
                ->where('image', '!=', '')
                ->where('image', 'not like', '%no-image%')
                ->where('image', 'not like', 'dummy-%');
        }

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('code', 'like', $like)
                    ->orWhere('name', 'like', $like);
            });
        }

        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $items = collect($paginator->items())->map(function (Product $product) use ($collectionsByProduct) {
            $filename = $product->primaryProductImageFilename() ?: (string) ($product->image ?? '');
            $isDummy = $this->isPlaceholderImage($filename);

            return [
                'id' => (int) $product->id,
                'code' => (string) ($product->code ?? ''),
                'name' => (string) ($product->name ?? ''),
                'category_name' => optional($product->category)->name ?: '-',
                'brand_name' => optional($product->brand)->name ?: '-',
                'price' => round((float) ($product->price ?? 0), 2),
                'image' => $filename ?: 'no-image.png',
                'image_url' => asset('images/products/' . ($filename ?: 'no-image.png')),
                'is_dummy' => $isDummy,
                'collections' => $collectionsByProduct->get($product->id, []),
            ];
        })->values();

        $totalProducts = DB::table('products')->whereNull('deleted_at')->count();
        $dummyCount = DB::table('products')
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('image')
                    ->orWhere('image', '')
                    ->orWhere('image', 'like', '%no-image%')
                    ->orWhere('image', 'like', 'dummy-%');
            })
            ->count();

        $categories = DB::table('categories')
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'items' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'stats' => [
                'total_products' => $totalProducts,
                'real_images' => max(0, $totalProducts - $dummyCount),
                'dummy_images' => $dummyCount,
                'homepage_products' => count($homepageProductIds),
            ],
            'categories' => $categories,
        ]);
    }

    public function uploadSingle(Request $request, $id)
    {
        $this->authorizeAccess($request);

        $request->validate([
            'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:10240',
        ]);

        $product = Product::whereNull('deleted_at')->findOrFail($id);
        $file = $request->file('image');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            $ext = 'jpg';
        }

        $filename = $this->storeImageBytes($product, file_get_contents($file->getRealPath()), $ext);

        return response()->json([
            'success' => true,
            'message' => "Updated photo for {$product->name}.",
            'product_id' => (int) $product->id,
            'image' => $filename,
            'image_url' => asset('images/products/' . $filename),
            'is_dummy' => false,
        ]);
    }

    public function uploadBulk(Request $request)
    {
        $this->authorizeAccess($request);

        $request->validate([
            'images' => 'nullable|array',
            'images.*' => 'file|mimes:jpg,jpeg,png,webp|max:10240',
            'archive' => 'nullable|file|mimes:zip|max:102400',
            'overwrite_existing' => 'nullable',
        ]);

        $overwrite = filter_var($request->input('overwrite_existing', false), FILTER_VALIDATE_BOOLEAN);

        $incoming = [];

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $file) {
                if (! $file || ! $file->isValid()) {
                    continue;
                }
                $origName = (string) $file->getClientOriginalName();
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                    continue;
                }
                $incoming[] = [
                    'original_name' => $origName,
                    'stem' => pathinfo($origName, PATHINFO_FILENAME),
                    'ext' => $ext,
                    'bytes' => file_get_contents($file->getRealPath()),
                ];
            }
        }

        if ($request->hasFile('archive')) {
            $zipFile = $request->file('archive');
            if (! class_exists(ZipArchive::class)) {
                return response()->json([
                    'success' => false,
                    'message' => 'ZIP extraction (php-zip extension) is not enabled on this server. Upload multiple image files directly instead.',
                ], 422);
            }

            $zip = new ZipArchive();
            if ($zip->open($zipFile->getRealPath()) !== true) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not open the uploaded ZIP archive.',
                ], 422);
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = (string) $zip->getNameIndex($i);
                if (str_ends_with($entryName, '/') || str_contains($entryName, '__MACOSX')) {
                    continue;
                }
                $baseName = basename($entryName);
                if (str_starts_with($baseName, '.')) {
                    continue;
                }
                $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
                if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                    continue;
                }
                $bytes = $zip->getFromIndex($i);
                if ($bytes === false || strlen($bytes) === 0) {
                    continue;
                }
                $incoming[] = [
                    'original_name' => $baseName,
                    'stem' => pathinfo($baseName, PATHINFO_FILENAME),
                    'ext' => $ext,
                    'bytes' => $bytes,
                ];
            }
            $zip->close();
        }

        if (empty($incoming)) {
            return response()->json([
                'success' => false,
                'message' => 'No valid image files (.jpg, .jpeg, .png, .webp) were found in your upload.',
            ], 422);
        }

        // Build lookup indexes for fast matching across all products
        $allProducts = Product::whereNull('deleted_at')
            ->get(['id', 'code', 'name', 'image']);

        $byCodeExact = [];
        $byNameExact = [];
        $byCodeNormalized = [];
        foreach ($allProducts as $p) {
            $codeKey = strtolower(trim((string) $p->code));
            $nameKey = strtolower(trim((string) $p->name));
            $normCode = $this->normalizeKey((string) $p->code);

            if ($codeKey !== '') {
                $byCodeExact[$codeKey] = $p;
            }
            if ($nameKey !== '') {
                $byNameExact[$nameKey] = $p;
            }
            if ($normCode !== '') {
                $byCodeNormalized[$normCode] = $p;
            }
        }

        $updated = [];
        $skipped = [];
        $unmatched = [];

        foreach ($incoming as $item) {
            $stem = trim((string) $item['stem']);
            $stemLower = strtolower($stem);
            $stemNorm = $this->normalizeKey($stem);

            $matched = $byCodeExact[$stemLower]
                ?? $byNameExact[$stemLower]
                ?? ($stemNorm !== '' ? ($byCodeNormalized[$stemNorm] ?? null) : null);

            // Fallback: unique model substring match inside product name (if stem >= 4 chars)
            if (! $matched && strlen($stem) >= 4) {
                $candidates = $allProducts->filter(function (Product $p) use ($stemLower) {
                    return str_contains(strtolower((string) $p->name), $stemLower);
                });
                if ($candidates->count() === 1) {
                    $matched = $candidates->first();
                }
            }

            if (! $matched) {
                $unmatched[] = $item['original_name'];
                continue;
            }

            if (! $overwrite && ! $this->isPlaceholderImage((string) $matched->image)) {
                $skipped[] = [
                    'file' => $item['original_name'],
                    'product_id' => (int) $matched->id,
                    'code' => (string) $matched->code,
                    'name' => (string) $matched->name,
                    'reason' => 'Already has a real image',
                ];
                continue;
            }

            $savedName = $this->storeImageBytes($matched, $item['bytes'], $item['ext']);

            $updated[] = [
                'file' => $item['original_name'],
                'product_id' => (int) $matched->id,
                'code' => (string) $matched->code,
                'name' => (string) $matched->name,
                'image' => $savedName,
                'image_url' => asset('images/products/' . $savedName),
            ];
        }

        return response()->json([
            'success' => true,
            'message' => sprintf(
                'Processed %d image(s): %d updated, %d skipped, %d unmatched.',
                count($incoming),
                count($updated),
                count($skipped),
                count($unmatched)
            ),
            'summary' => [
                'total_files' => count($incoming),
                'updated_count' => count($updated),
                'skipped_count' => count($skipped),
                'unmatched_count' => count($unmatched),
            ],
            'updated' => $updated,
            'skipped' => $skipped,
            'unmatched' => $unmatched,
        ]);
    }

    private function storeImageBytes(Product $product, string $bytes, string $ext): string
    {
        $dir = public_path('images/products');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $safeSlug = Str::slug((string) ($product->code ?: $product->id));
        $filename = 'prod_' . $product->id . '_' . $safeSlug . '_' . time() . '_' . Str::lower(Str::random(4)) . '.' . $ext;
        file_put_contents($dir . DIRECTORY_SEPARATOR . $filename, $bytes);

        $product->image = $filename;
        $product->save();

        if (Schema::hasTable('product_images')) {
            ProductImage::where('product_id', $product->id)->update(['is_main' => false]);
            ProductImage::create([
                'product_id' => $product->id,
                'image_path' => $filename,
                'is_main' => true,
                'sort_order' => 0,
            ]);
        }

        return $filename;
    }

    private function isPlaceholderImage(?string $filename): bool
    {
        $trimmed = trim((string) $filename);

        return $trimmed === ''
            || stripos($trimmed, 'no-image') !== false
            || str_starts_with(strtolower($trimmed), 'dummy-');
    }

    private function normalizeKey(string $value): string
    {
        return strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '', $value));
    }
}
