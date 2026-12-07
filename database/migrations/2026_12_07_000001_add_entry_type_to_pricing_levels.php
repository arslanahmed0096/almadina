<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pricing_levels') && ! Schema::hasColumn('pricing_levels', 'entry_type')) {
            Schema::table('pricing_levels', function (Blueprint $table) {
                $table->string('entry_type', 32)->default('standard')->after('id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pricing_levels') && Schema::hasColumn('pricing_levels', 'entry_type')) {
            Schema::table('pricing_levels', function (Blueprint $table) {
                $table->dropIndex(['entry_type']);
                $table->dropColumn('entry_type');
            });
        }
    }
};
