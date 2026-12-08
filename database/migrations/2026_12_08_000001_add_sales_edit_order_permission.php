<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private string $permissionName = 'Sales_edit_order';

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permission = DB::table('permissions')->where('name', $this->permissionName)->first();
        $permissionId = $permission?->id ?: DB::table('permissions')->insertGetId([
            'name' => $this->permissionName,
            'label' => 'Edit Order Sale',
            'description' => 'Allows a user to edit unshipped, uncompleted order sales to swap or exchange products.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('permissions')->where('id', $permissionId)->update([
            'label' => 'Edit Order Sale',
            'description' => 'Allows a user to edit unshipped, uncompleted order sales to swap or exchange products.',
            'deleted_at' => null,
            'updated_at' => now(),
        ]);

        if (Schema::hasTable('permission_role') && Schema::hasTable('roles')) {
            $roleIds = DB::table('roles')
                ->where('id', 1)
                ->orWhere('name', 'Super Admin')
                ->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('permission_role')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->where('name', $this->permissionName)
            ->pluck('id');

        if (Schema::hasTable('permission_user')) {
            DB::table('permission_user')->whereIn('permission_id', $permissionIds)->delete();
        }
        if (Schema::hasTable('permission_role')) {
            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        }
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
