<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'choki_product_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->integer('choki_product_id')->nullable()->index()->after('sub_category_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'choki_product_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropIndex(['choki_product_id']);
                $table->dropColumn('choki_product_id');
            });
        }
    }
};
