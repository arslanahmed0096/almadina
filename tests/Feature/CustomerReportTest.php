<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Reports\CustomerReportService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerReportTest extends TestCase
{
    private CustomerReportService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 12:00:00');
        $this->createTables();
        $this->seedFixtures();
        $this->service = app(CustomerReportService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (['sale_exchanges', 'sale_returns', 'sale_details', 'sales', 'product_variants', 'products', 'user_warehouse', 'warehouses', 'clients', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    public function test_filters_customers_branchwise_and_computes_due_balance_and_dates(): void
    {
        $admin = User::findOrFail(1);

        // Branch 1 only -> Alpha has SL_101 (due 400, overdue 2026-11-30), Gamma has SL_104 (paid)
        $branch1 = $this->service->customerSummary($admin, [
            'warehouse_id' => 1,
            'SortField' => 'due',
            'SortType' => 'desc',
        ]);

        $this->assertSame(2, $branch1['totalRows']);
        $this->assertSame('Alpha Traders', $branch1['report'][0]['name']);
        $this->assertSame('Branch A', $branch1['report'][0]['branches']);
        $this->assertSame(400.0, $branch1['report'][0]['due']);
        $this->assertSame('2026-11-01', $branch1['report'][0]['last_sale_date']);
        $this->assertSame(['2026-11-30'], $branch1['report'][0]['due_dates']);
        $this->assertTrue($branch1['report'][0]['has_overdue']);

        $this->assertSame('Gamma Paid', $branch1['report'][1]['name']);
        $this->assertSame(0.0, $branch1['report'][1]['due']);

        // Branch 2 only -> Alpha has SL_102 (due 300 today), Beta has SL_103 (due 600 future)
        $branch2 = $this->service->customerSummary($admin, [
            'warehouse_id' => 2,
            'SortField' => 'due',
            'SortType' => 'desc',
        ]);

        $this->assertSame(2, $branch2['totalRows']);
        $this->assertSame('Beta Mart', $branch2['report'][0]['name']);
        $this->assertSame(600.0, $branch2['report'][0]['due']);
        $this->assertSame('Alpha Traders', $branch2['report'][1]['name']);
        $this->assertSame(300.0, $branch2['report'][1]['due']);
        $this->assertSame(['2026-12-02'], $branch2['report'][1]['due_dates']);
    }

    public function test_due_status_and_date_range_and_product_filters_work_on_breakdown(): void
    {
        $admin = User::findOrFail(1);

        // Has due balance across all branches: SL_101, SL_102, SL_103 (SL_104 is paid)
        $hasDue = $this->service->dueBreakdown($admin, ['due_status' => 'has_due']);
        $this->assertSame(3, $hasDue['totalRows']);
        $this->assertSame(1300.0, $hasDue['totals']['total_due']);

        // Overdue only -> SL_101
        $overdue = $this->service->dueBreakdown($admin, ['due_status' => 'overdue']);
        $this->assertSame(1, $overdue['totalRows']);
        $this->assertSame('SL_101', $overdue['invoices'][0]['Ref']);
        $this->assertSame('2026-11-01', $overdue['invoices'][0]['sale_date']);
        $this->assertSame('2026-11-30', $overdue['invoices'][0]['credit_due_date']);
        $this->assertSame('Branch A', $overdue['invoices'][0]['warehouse_name']);
        $this->assertSame('Overdue', $overdue['invoices'][0]['credit_status']);
        $this->assertStringContainsString('AC Inverter', $overdue['invoices'][0]['products_summary']);

        // Due today -> SL_102
        $dueToday = $this->service->dueBreakdown($admin, ['due_status' => 'due_today']);
        $this->assertSame(1, $dueToday['totalRows']);
        $this->assertSame('SL_102', $dueToday['invoices'][0]['Ref']);
        $this->assertSame('Branch B', $dueToday['invoices'][0]['warehouse_name']);
        $this->assertSame('Due Today', $dueToday['invoices'][0]['credit_status']);

        // Filter by product 2 (LED TV) -> only SL_102 and SL_103
        $byProduct = $this->service->dueBreakdown($admin, ['product_id' => 2]);
        $this->assertSame(2, $byProduct['totalRows']);
        $refs = array_column($byProduct['invoices'], 'Ref');
        $this->assertContains('SL_102', $refs);
        $this->assertContains('SL_103', $refs);

        // Filter by sale date range + due date range
        $byDates = $this->service->dueBreakdown($admin, [
            'sale_from' => '2026-11-15',
            'sale_to' => '2026-11-30',
            'due_from' => '2026-12-01',
            'due_to' => '2026-12-05',
        ]);
        $this->assertSame(1, $byDates['totalRows']);
        $this->assertSame('SL_102', $byDates['invoices'][0]['Ref']);
    }

    public function test_restricted_user_only_sees_assigned_branches(): void
    {
        $branchUser = User::findOrFail(2); // assigned only to Branch 1

        $options = $this->service->filterOptions($branchUser);
        $this->assertCount(1, $options['warehouses']);
        $this->assertSame(1, $options['warehouses'][0]['id']);

        // Passing unauthorized branch 2 returns empty
        $unauthorized = $this->service->dueBreakdown($branchUser, ['warehouse_id' => 2]);
        $this->assertSame(0, $unauthorized['totalRows']);

        // Default all-allowed returns only branch 1 invoices
        $allowed = $this->service->dueBreakdown($branchUser, []);
        $this->assertSame(2, $allowed['totalRows']);
        foreach ($allowed['invoices'] as $inv) {
            $this->assertSame(1, $inv['warehouse_id']);
        }
    }

    private function seedFixtures(): void
    {
        DB::table('users')->insert([
            ['id' => 1, 'username' => 'admin', 'record_view' => 1, 'is_all_warehouses' => 1],
            ['id' => 2, 'username' => 'branch1', 'record_view' => 1, 'is_all_warehouses' => 0],
        ]);

        DB::table('warehouses')->insert([
            ['id' => 1, 'name' => 'Branch A'],
            ['id' => 2, 'name' => 'Branch B'],
        ]);

        DB::table('user_warehouse')->insert([
            ['user_id' => 2, 'warehouse_id' => 1],
        ]);

        DB::table('clients')->insert([
            ['id' => 1, 'name' => 'Alpha Traders', 'code' => 'C-01', 'phone' => '03001111111'],
            ['id' => 2, 'name' => 'Beta Mart', 'code' => 'C-02', 'phone' => '03002222222'],
            ['id' => 3, 'name' => 'Gamma Paid', 'code' => 'C-03', 'phone' => '03003333333'],
        ]);

        DB::table('products')->insert([
            ['id' => 1, 'name' => 'AC Inverter', 'code' => 'P-01'],
            ['id' => 2, 'name' => 'LED TV', 'code' => 'P-02'],
        ]);

        DB::table('sales')->insert([
            [
                'id' => 101, 'Ref' => 'SL_101', 'date' => '2026-11-01', 'client_id' => 1, 'warehouse_id' => 1,
                'user_id' => 1, 'GrandTotal' => 500, 'paid_amount' => 100, 'payment_statut' => 'partial',
                'statut' => 'completed', 'credit_due_date' => '2026-11-30',
            ],
            [
                'id' => 102, 'Ref' => 'SL_102', 'date' => '2026-11-20', 'client_id' => 1, 'warehouse_id' => 2,
                'user_id' => 1, 'GrandTotal' => 300, 'paid_amount' => 0, 'payment_statut' => 'unpaid',
                'statut' => 'completed', 'credit_due_date' => '2026-12-02',
            ],
            [
                'id' => 103, 'Ref' => 'SL_103', 'date' => '2026-11-25', 'client_id' => 2, 'warehouse_id' => 2,
                'user_id' => 1, 'GrandTotal' => 600, 'paid_amount' => 0, 'payment_statut' => 'unpaid',
                'statut' => 'completed', 'credit_due_date' => '2026-12-20',
            ],
            [
                'id' => 104, 'Ref' => 'SL_104', 'date' => '2026-11-28', 'client_id' => 3, 'warehouse_id' => 1,
                'user_id' => 1, 'GrandTotal' => 250, 'paid_amount' => 250, 'payment_statut' => 'paid',
                'statut' => 'completed', 'credit_due_date' => null,
            ],
        ]);

        DB::table('sale_details')->insert([
            ['id' => 1, 'sale_id' => 101, 'product_id' => 1, 'product_variant_id' => null, 'quantity' => 2, 'price' => 250, 'total' => 500],
            ['id' => 2, 'sale_id' => 102, 'product_id' => 2, 'product_variant_id' => null, 'quantity' => 1, 'price' => 300, 'total' => 300],
            ['id' => 3, 'sale_id' => 103, 'product_id' => 2, 'product_variant_id' => null, 'quantity' => 2, 'price' => 300, 'total' => 600],
            ['id' => 4, 'sale_id' => 104, 'product_id' => 1, 'product_variant_id' => null, 'quantity' => 1, 'price' => 250, 'total' => 250],
        ]);
    }

    private function createTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username')->nullable();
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

        Schema::create('user_warehouse', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('warehouse_id');
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('phone')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('name')->nullable();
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
            $table->date('credit_due_date')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('sale_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->decimal('quantity', 15, 3)->default(1);
            $table->decimal('price', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->date('date')->nullable();
            $table->decimal('GrandTotal', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('statut')->default('received');
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
