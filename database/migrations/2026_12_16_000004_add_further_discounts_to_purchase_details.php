<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_details')) {
            Schema::table('purchase_details', function (Blueprint $table) {
                if (! Schema::hasColumn('purchase_details', 'further_discounts')) {
                    $table->json('further_discounts')->nullable()->after('on_invoice_discounts');
                }
                if (! Schema::hasColumn('purchase_details', 'further_discount_total')) {
                    $table->decimal('further_discount_total', 15, 2)->default(0)->after('further_discounts');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('purchase_details')) {
            Schema::table('purchase_details', function (Blueprint $table) {
                if (Schema::hasColumn('purchase_details', 'further_discount_total')) {
                    $table->dropColumn('further_discount_total');
                }
                if (Schema::hasColumn('purchase_details', 'further_discounts')) {
                    $table->dropColumn('further_discounts');
                }
            });
        }
    }
};
