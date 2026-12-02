<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardTodaysDueCustomersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->createTables();
    }

    protected function tearDown(): void
    {
        Auth::logout();
        Carbon::setTestNow();
        foreach (['sale_exchanges', 'sale_returns', 'sales', 'warehouses', 'clients', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    public function test_groups_customers_with_todays_due_balance_and_excludes_non_due_invoices(): void
    {
        $this->actingAsUser(1, true);

        DB::table('warehouses')->insert([
            ['id' => 1, 'name' => 'Main Branch'],
            ['id' => 2, 'name' => 'Second Branch'],
        ]);

        DB::table('clients')->insert([
            ['id' => 1, 'name' => 'Alpha Traders', 'code' => 'C-001', 'phone' => '03001111111'],
            ['id' => 2, 'name' => 'Beta Mart', 'code' => 'C-002', 'phone' => '03002222222'],
            ['id' => 3, 'name' => 'Gamma Paid', 'code' => 'C-003', 'phone' => '03003333333'],
            ['id' => 4, 'name' => 'Delta Returned', 'code' => 'C-004', 'phone' => '03004444444'],
        ]);

        // Alpha Traders: two unpaid/partial invoices due today -> total due 750
        DB::table('sales')->insert([
            [
                'id' => 101,
                'Ref' => 'SL_101',
                'date' => '2026-11-02',
                'client_id' => 1,
                'warehouse_id' => 1,
                'user_id' => 1,
                'GrandTotal' => 500,
                'paid_amount' => 100,
                'payment_statut' => 'partial',
                'statut' => 'completed',
                'credit_days' => 30,
                'credit_due_date' => '2026-12-02',
                'deleted_at' => null,
            ],
            [
                'id' => 102,
                'Ref' => 'SL_102',
                'date' => '2026-11-17',
                'client_id' => 1,
                'warehouse_id' => 1,
                'user_id' => 1,
                'GrandTotal' => 350,
                'paid_amount' => 0,
                'payment_statut' => 'unpaid',
                'statut' => 'completed',
                'credit_days' => 15,
                'credit_due_date' => '2026-12-02',
                'deleted_at' => null,
            ],
            // Beta Mart: one unpaid invoice due today -> due 1200 (should sort first)
            [
                'id' => 103,
                'Ref' => 'SL_103',
                'date' => '2026-11-22',
                'client_id' => 2,
                'warehouse_id' => 2,
                'user_id' => 1,
                'GrandTotal' => 1200,
                'paid_amount' => 0,
                'payment_statut' => 'unpaid',
                'statut' => 'completed',
                'credit_days' => 10,
                'credit_due_date' => '2026-12-02',
                'deleted_at' => null,
            ],
            // Gamma Paid: due today but already paid -> excluded
            [
                'id' => 104,
                'Ref' => 'SL_104',
                'date' => '2026-11-02',
                'client_id' => 3,
                'warehouse_id' => 1,
                'user_id' => 1,
                'GrandTotal' => 400,
                'paid_amount' => 400,
                'payment_statut' => 'paid',
                'statut' => 'completed',
                'credit_days' => 30,
                'credit_due_date' => '2026-12-02',
                'deleted_at' => null,
            ],
            // Yesterday & tomorrow due dates -> excluded
            [
                'id' => 105,
                'Ref' => 'SL_105',
                'date' => '2026-11-01',
                'client_id' => 3,
                'warehouse_id' => 1,
                'user_id' => 1,
                'GrandTotal' => 600,
                'paid_amount' => 0,
                'payment_statut' => 'unpaid',
                'statut' => 'completed',
                'credit_days' => 30,
                'credit_due_date' => '2026-12-01',
                'deleted_at' => null,
            ],
            [
                'id' => 106,
                'Ref' => 'SL_106',
                'date' => '2026-11-03',
                'client_id' => 3,
                'warehouse_id' => 1,
                'user_id' => 1,
                'GrandTotal' => 600,
                'paid_amount' => 0,
                'payment_statut' => 'unpaid',
                'statut' => 'completed',
                'credit_days' => 30,
                'credit_due_date' => '2026-12-03',
                'deleted_at' => null,
            ],
            // Cancelled & deleted -> excluded
            [
                'id' => 107,
                'Ref' => 'SL_107',
                'date' => '2026-11-02',
                'client_id' => 3,
                'warehouse_id' => 1,
                'user_id' => 1,
                'GrandTotal' => 500,
                'paid_amount' => 0,
                'payment_statut' => 'unpaid',
                'statut' => 'cancelled',
                'credit_days' => 30,
                'credit_due_date' => '2026-12-02',
                'deleted_at' => null,
            ],
            [
                'id' => 108,
                'Ref' => 'SL_108',
                'date' => '2026-11-02',
                'client_id' => 3,
                'warehouse_id' => 1,
                'user_id' => 1,
                'GrandTotal' => 500,
                'paid_amount' => 0,
                'payment_statut' => 'unpaid',
                'statut' => 'completed',
                'credit_days' => 30,
                'credit_due_date' => '2026-12-02',
                'deleted_at' => '2026-12-01 12:00:00',
            ],
            // Delta Returned: due today, but fully covered by sale return -> excluded
            [
                'id' => 109,
                'Ref' => 'SL_109',
                'date' => '2026-11-02',
                'client_id' => 4,
                'warehouse_id' => 1,
                'user_id' => 1,
                'GrandTotal' => 300,
                'paid_amount' => 0,
                'payment_statut' => 'unpaid',
                'statut' => 'completed',
                'credit_days' => 30,
                'credit_due_date' => '2026-12-02',
                'deleted_at' => null,
            ],
        ]);

        DB::table('sale_returns')->insert([
            'id' => 201,
            'sale_id' => 109,
            'GrandTotal' => 300,
            'paid_amount' => 0,
            'statut' => 'received',
            'deleted_at' => null,
        ]);

        $controller = new DashboardController;
        $rows = $controller->TodaysDueCustomers(0, [1, 2]);

        $this->assertCount(2, $rows);

        $this->assertSame(2, $rows[0]['client_id']);
        $this->assertSame('Beta Mart', $rows[0]['customer_name']);
        $this->assertSame(1200.0, $rows[0]['due_balance']);
        $this->assertSame(1, $rows[0]['invoices_count']);

        $this->assertSame(1, $rows[1]['client_id']);
        $this->assertSame('Alpha Traders', $rows[1]['customer_name']);
        $this->assertSame(850.0, $rows[1]['invoice_total']);
        $this->assertSame(100.0, $rows[1]['paid_amount']);
        $this->assertSame(750.0, $rows[1]['due_balance']);
        $this->assertSame(2, $rows[1]['invoices_count']);

        // Warehouse filter returns only branch 1 customer
        $branchOneRows = $controller->TodaysDueCustomers(1, [1, 2]);
        $this->assertCount(1, $branchOneRows);
        $this->assertSame(1, $branchOneRows[0]['client_id']);

        // Date range filter (e.g. full year) includes Gamma Paid's unpaid invoices due on 2026-12-01 and 2026-12-03
        $yearRows = $controller->TodaysDueCustomers(0, [1, 2], '2026-01-01', '2026-12-31');
        $this->assertCount(3, $yearRows);
        $gamma = collect($yearRows)->firstWhere('client_id', 3);
        $this->assertNotNull($gamma);
        $this->assertSame(1200.0, $gamma['due_balance']);
        $this->assertSame(['2026-12-01', '2026-12-03'], $gamma['due_dates']);
        $this->assertSame('2026-12-01', $gamma['due_date']);
        $this->assertSame(2, $gamma['invoices_count']);
    }

    public function test_respects_user_record_view_permission(): void
    {
        $this->actingAsUser(2, false);

        DB::table('warehouses')->insert(['id' => 1, 'name' => 'Main Branch']);
        DB::table('clients')->insert([
            ['id' => 1, 'name' => 'User 1 Customer', 'code' => 'C-01', 'phone' => '111'],
            ['id' => 2, 'name' => 'User 2 Customer', 'code' => 'C-02', 'phone' => '222'],
        ]);

        DB::table('sales')->insert([
            [
                'id' => 201,
                'Ref' => 'SL_201',
                'date' => '2026-11-02',
                'client_id' => 1,
                'warehouse_id' => 1,
                'user_id' => 1,
                'GrandTotal' => 500,
                'paid_amount' => 0,
                'payment_statut' => 'unpaid',
                'statut' => 'completed',
                'credit_days' => 30,
                'credit_due_date' => '2026-12-02',
                'deleted_at' => null,
            ],
            [
                'id' => 202,
                'Ref' => 'SL_202',
                'date' => '2026-11-02',
                'client_id' => 2,
                'warehouse_id' => 1,
                'user_id' => 2,
                'GrandTotal' => 250,
                'paid_amount' => 50,
                'payment_statut' => 'partial',
                'statut' => 'completed',
                'credit_days' => 30,
                'credit_due_date' => '2026-12-02',
                'deleted_at' => null,
            ],
        ]);

        $rows = (new DashboardController)->TodaysDueCustomers(0, [1]);

        $this->assertCount(1, $rows);
        $this->assertSame(2, $rows[0]['client_id']);
        $this->assertSame(200.0, $rows[0]['due_balance']);
    }

    private function actingAsUser(int $id, bool $recordView): void
    {
        DB::table('users')->insert([
            'id' => $id,
            'username' => 'user'.$id,
            'email' => "user{$id}@example.com",
            'password' => 'secret',
            'record_view' => $recordView ? 1 : 0,
            'is_all_warehouses' => 1,
        ]);

        Auth::login(User::findOrFail($id));
    }

    private function createTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->boolean('record_view')->default(1);
            $table->boolean('is_all_warehouses')->default(1);
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('phone')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('Ref');
            $table->date('date');
            $table->unsignedBigInteger('client_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->decimal('GrandTotal', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('payment_statut')->default('unpaid');
            $table->string('statut')->default('completed');
            $table->unsignedInteger('credit_days')->nullable();
            $table->date('credit_due_date')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->decimal('GrandTotal', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('statut')->default('received');
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
