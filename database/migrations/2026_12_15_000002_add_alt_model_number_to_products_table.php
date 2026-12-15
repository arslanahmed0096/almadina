<?php

use App\Services\AltModelNumberGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'alt_model_number')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('alt_model_number', 64)->nullable()->unique()->after('code');
            });
        }

        // Backfill all existing products that don't have an alt_model_number yet
        $brands = DB::table('brands')->pluck('name', 'id');

        DB::table('products')
            ->where(function ($q) {
                $q->whereNull('alt_model_number')->orWhere('alt_model_number', '');
            })
            ->orderBy('id')
            ->chunkById(200, function ($products) use ($brands) {
                foreach ($products as $p) {
                    $brandName = $p->brand_id ? ($brands[$p->brand_id] ?? null) : null;
                    $alt = AltModelNumberGenerator::generate(
                        (string) $p->name,
                        (string) ($p->code ?? ''),
                        $brandName,
                        $p->brand_id ? (int) $p->brand_id : null,
                        (int) $p->id
                    );

                    DB::table('products')
                        ->where('id', $p->id)
                        ->update(['alt_model_number' => $alt]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'alt_model_number')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropUnique(['alt_model_number']);
                $table->dropColumn('alt_model_number');
            });
        }
    }
};
