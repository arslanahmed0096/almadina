<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $name = 'further_discount_reminders';
        $label = 'Further Discount Reminders';
        $description = 'View Further Discount Target & Early Payment Reminders on Dashboard and dedicated page';

        $existing = DB::table('permissions')->where('name', $name)->first();
        $permissionId = $existing?->id ?: DB::table('permissions')->insertGetId([
            'name' => $name,
            'label' => $label,
            'description' => $description,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($existing) {
            DB::table('permissions')->where('id', $permissionId)->update([
                'label' => $label,
                'description' => $description,
                'deleted_at' => null,
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasTable('roles') || ! Schema::hasTable('permission_role')) {
            return;
        }

        $roleIds = DB::table('roles')
            ->whereIn('name', ['Super Admin', 'Owner', 'Admin'])
            ->orWhere('id', 1)
            ->pluck('id')
            ->unique();

        foreach ($roleIds as $roleId) {
            DB::table('permission_role')->updateOrInsert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $ids = DB::table('permissions')->where('name', 'further_discount_reminders')->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        if (Schema::hasTable('permission_user')) {
            DB::table('permission_user')->whereIn('permission_id', $ids)->delete();
        }
        if (Schema::hasTable('permission_role')) {
            DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        }
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
