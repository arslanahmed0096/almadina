<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private string $permissionName = 'Customer_Recovery_Desk';

    public function up(): void
    {
        if (! Schema::hasTable('customer_followups')) {
            Schema::create('customer_followups', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('client_id')->index();
                $table->unsignedInteger('sale_id')->nullable()->index();
                $table->unsignedInteger('user_id')->index();
                $table->string('contact_method', 32)->default('call');
                $table->string('outcome', 48)->default('promised_to_pay');
                $table->decimal('promised_amount', 15, 2)->nullable();
                $table->date('promised_date')->nullable();
                $table->date('next_follow_up_date')->nullable()->index();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('permissions')) {
            $existing = DB::table('permissions')->where('name', $this->permissionName)->first();
            $permissionId = $existing?->id ?: DB::table('permissions')->insertGetId([
                'name' => $this->permissionName,
                'label' => 'Customer Recovery & Follow-Up Desk',
                'description' => 'Allows a dedicated employee to manage outstanding customer balances, overdue/due call lists, and payment follow-ups.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('permissions')->where('id', $permissionId)->update([
                'label' => 'Customer Recovery & Follow-Up Desk',
                'description' => 'Allows a dedicated employee to manage outstanding customer balances, overdue/due call lists, and payment follow-ups.',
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
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_followups');

        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->where('name', $this->permissionName)->pluck('id');
            if (Schema::hasTable('permission_user')) {
                DB::table('permission_user')->whereIn('permission_id', $ids)->delete();
            }
            if (Schema::hasTable('permission_role')) {
                DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
    }
};
