<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_details') && ! Schema::hasColumn('purchase_details', 'on_invoice_discounts')) {
            Schema::table('purchase_details', function (Blueprint $table) {
                $table->json('on_invoice_discounts')->nullable()->after('discount_method');
            });
        }

        if (Schema::hasTable('purchase_discount_usages')) {
            Schema::table('purchase_discount_usages', function (Blueprint $table) {
                if (! Schema::hasColumn('purchase_discount_usages', 'discount_type')) {
                    $table->string('discount_type', 20)->nullable()->after('purchase_detail_id');
                }
                if (! Schema::hasColumn('purchase_discount_usages', 'discount_value')) {
                    $table->decimal('discount_value', 15, 4)->nullable()->after('discount_type');
                }
                if (! Schema::hasColumn('purchase_discount_usages', 'discount_amount')) {
                    $table->decimal('discount_amount', 15, 4)->nullable()->after('discount_value');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('purchase_details') && Schema::hasColumn('purchase_details', 'on_invoice_discounts')) {
            Schema::table('purchase_details', function (Blueprint $table) {
                $table->dropColumn('on_invoice_discounts');
            });
        }

        if (Schema::hasTable('purchase_discount_usages')) {
            Schema::table('purchase_discount_usages', function (Blueprint $table) {
                foreach (['discount_amount', 'discount_value', 'discount_type'] as $col) {
                    if (Schema::hasColumn('purchase_discount_usages', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
