<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_return_details', function (Blueprint $table) {
            if (! Schema::hasColumn('purchase_return_details', 'original_cost')) {
                $table->double('original_cost')->nullable()->after('cost');
            }
            if (! Schema::hasColumn('purchase_return_details', 'credited_qty')) {
                $table->double('credited_qty')->default(0)->after('quantity');
            }
            if (! Schema::hasColumn('purchase_return_details', 'returned_back_qty')) {
                $table->double('returned_back_qty')->default(0)->after('credited_qty');
            }
            if (! Schema::hasColumn('purchase_return_details', 'pending_qty')) {
                $table->double('pending_qty')->default(0)->after('returned_back_qty');
            }
        });

        // Backfill existing purchase return details so historical returns remain 100% consistent
        DB::table('purchase_return_details')
            ->whereNull('original_cost')
            ->update([
                'original_cost' => DB::raw('cost'),
                'credited_qty' => DB::raw('quantity'),
                'returned_back_qty' => 0,
                'pending_qty' => 0,
            ]);

        if (! Schema::hasTable('purchase_return_resolutions')) {
            Schema::create('purchase_return_resolutions', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('purchase_return_id')->index();
                $table->unsignedInteger('purchase_return_detail_id')->index();
                $table->unsignedInteger('purchase_id')->nullable()->index();
                $table->unsignedInteger('product_id')->index();
                $table->unsignedInteger('product_variant_id')->nullable();
                $table->unsignedInteger('user_id')->nullable();
                $table->string('action', 32); // received_back | credited
                $table->double('quantity')->default(0);
                $table->double('unit_cost')->default(0);
                $table->double('credit_amount')->default(0);
                $table->text('notes')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_resolutions');

        Schema::table('purchase_return_details', function (Blueprint $table) {
            foreach (['original_cost', 'credited_qty', 'returned_back_qty', 'pending_qty'] as $col) {
                if (Schema::hasColumn('purchase_return_details', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
