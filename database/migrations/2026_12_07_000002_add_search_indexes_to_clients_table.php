<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('clients')) {
            return;
        }

        $existing = $this->existingIndexNames('clients');

        Schema::table('clients', function (Blueprint $table) use ($existing) {
            if (! in_array('clients_deleted_id_idx', $existing, true)) {
                $table->index(['deleted_at', 'id'], 'clients_deleted_id_idx');
            }
            if (! in_array('clients_deleted_code_idx', $existing, true)) {
                $table->index(['deleted_at', 'code'], 'clients_deleted_code_idx');
            }
            if (! in_array('clients_deleted_phone_idx', $existing, true)) {
                $table->index(['deleted_at', 'phone'], 'clients_deleted_phone_idx');
            }
            if (! in_array('clients_deleted_name_idx', $existing, true)) {
                $table->index(['deleted_at', 'name'], 'clients_deleted_name_idx');
            }
            if (! in_array('clients_deleted_email_idx', $existing, true)) {
                $table->index(['deleted_at', 'email'], 'clients_deleted_email_idx');
            }
            if (DB::getDriverName() === 'mysql' && ! in_array('clients_search_cover_idx', $existing, true)) {
                $table->index(['deleted_at', 'code', 'phone', 'name', 'email'], 'clients_search_cover_idx');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('clients')) {
            return;
        }

        $existing = $this->existingIndexNames('clients');

        Schema::table('clients', function (Blueprint $table) use ($existing) {
            foreach ([
                'clients_search_cover_idx',
                'clients_deleted_email_idx',
                'clients_deleted_name_idx',
                'clients_deleted_phone_idx',
                'clients_deleted_code_idx',
                'clients_deleted_id_idx',
            ] as $indexName) {
                if (in_array($indexName, $existing, true)) {
                    $table->dropIndex($indexName);
                }
            }
        });
    }

    private function existingIndexNames(string $table): array
    {
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            return collect(DB::select("SHOW INDEX FROM `{$table}`"))
                ->pluck('Key_name')
                ->unique()
                ->values()
                ->all();
        }
        if ($driver === 'sqlite') {
            return collect(DB::select("PRAGMA index_list('{$table}')"))
                ->pluck('name')
                ->unique()
                ->values()
                ->all();
        }

        return [];
    }
};
