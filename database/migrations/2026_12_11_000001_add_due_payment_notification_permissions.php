<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permissions = [
        'notify_supplier_payment_due' => [
            'label' => 'Supplier Payment Due Notifications',
            'description' => 'Receive notifications when supplier purchase payments are due in 2 days, due today, or overdue.',
            'default_roles' => ['Super Admin'],
        ],
        'notify_sale_payment_due' => [
            'label' => 'Sale Payment Due Notifications',
            'description' => 'Receive notifications when customer credit sale payments are due in 2 days, due today, or overdue.',
            'default_roles' => ['Super Admin', 'Branch Manager', 'Cashier', 'Accountant'],
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->permissions as $name => $meta) {
            $existing = DB::table('permissions')->where('name', $name)->first();
            $permissionId = $existing?->id ?: DB::table('permissions')->insertGetId([
                'name' => $name,
                'label' => $meta['label'],
                'description' => $meta['description'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('permissions')->where('id', $permissionId)->update([
                'label' => $meta['label'],
                'description' => $meta['description'],
                'deleted_at' => null,
                'updated_at' => now(),
            ]);

            if (Schema::hasTable('permission_role') && Schema::hasTable('roles')) {
                $roleIds = DB::table('roles')
                    ->where('id', 1)
                    ->orWhereIn('name', $meta['default_roles'])
                    ->pluck('id');

                foreach ($roleIds as $roleId) {
                    DB::table('permission_role')->updateOrInsert([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('name', array_keys($this->permissions))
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
