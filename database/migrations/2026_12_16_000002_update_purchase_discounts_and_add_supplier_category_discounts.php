<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_discounts') && Schema::hasColumn('purchase_discounts', 'category')) {
            DB::statement('ALTER TABLE `purchase_discounts` MODIFY `category` VARCHAR(64) NULL DEFAULT NULL');
        }

        if (! Schema::hasTable('supplier_category_discounts')) {
            Schema::create('supplier_category_discounts', function (Blueprint $table) {
                $table->id();
                $table->integer('provider_id')->index();
                $table->integer('category_id')->index();
                $table->unsignedBigInteger('purchase_discount_id')->index();
                $table->string('discount_type', 32); // 'on_invoice' | 'further_discount'
                $table->timestamps();

                $table->unique(
                    ['provider_id', 'category_id', 'purchase_discount_id', 'discount_type'],
                    'scd_prov_cat_disc_type_unique'
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_category_discounts');
    }
};
