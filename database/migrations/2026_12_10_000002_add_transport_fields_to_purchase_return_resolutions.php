<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_return_resolutions', function (Blueprint $table) {
            if (! Schema::hasColumn('purchase_return_resolutions', 'bilty_number')) {
                $table->string('bilty_number', 100)->nullable()->after('credit_amount');
            }
            if (! Schema::hasColumn('purchase_return_resolutions', 'delivery_number')) {
                $table->string('delivery_number', 100)->nullable()->after('bilty_number');
            }
            if (! Schema::hasColumn('purchase_return_resolutions', 'vehicle_number')) {
                $table->string('vehicle_number', 100)->nullable()->after('delivery_number');
            }
        });
    }

    public function down(): void
    {
        Schema::table('purchase_return_resolutions', function (Blueprint $table) {
            foreach (['bilty_number', 'delivery_number', 'vehicle_number'] as $col) {
                if (Schema::hasColumn('purchase_return_resolutions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
