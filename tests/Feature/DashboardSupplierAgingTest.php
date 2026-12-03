<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardSupplierAgingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->createTables();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (['payment_purchases', 'purchases', 'providers', 'warehouses'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    public function test_groups_suppliers_by_due_today_overdue_and_upcoming_with_branch_filtering(): void
    {
        DB::table('warehouses')->insert([
            ['id' => 1, 'name' => 'Main Warehouse'],
            ['id' => 2, 'name' => 'Branch Plaza'],
        ]);

        DB::table('providers')->insert([
            ['id' => 1, 'name' => 'Dawlance Co', 'phone' => '03001111111', 'opening_balance' => 5000],
            ['id' => 2, 'name' => 'Haier Co', 'phone' => '03002222222', 'opening_balance' => 0],
            ['id' => 3, 'name' => 'Orient Co', 'phone' => '03003333333', 'opening_balance' => 0],
            ['id' => 4, 'name' => 'Paid Supplier', 'phone' => '03004444444', 'opening_balance' => 0],
        ]);

        DB::table('purchases')->insert([
            // Dawlance: 1 due today (1000 - 200 paid = 800) + 1 overdue 5 days (500)
            [
                'id' => 101, 'Ref' => 'PR_101', 'sales_tax_invoice_no' => 'INV-A1', 'date' => '2026-11-17',
                'provider_id' => 1, 'warehouse_id' => 1, 'GrandTotal' => 1000, 'paid_amount' => 200,
                'statut' => 'received', 'payment_due_days' => 15, 'payment_due_date' => '2026-12-02',
            ],
            [
                'id' => 102, 'Ref' => 'PR_102', 'sales_tax_invoice_no' => 'INV-A2', 'date' => '2026-11-12',
                'provider_id' => 1, 'warehouse_id' => 1, 'GrandTotal' => 500, 'paid_amount' => 0,
                'statut' => 'received', 'payment_due_days' => 15, 'payment_due_date' => '2026-11-27',
            ],
            // Haier: overdue 10 days (2000) in Branch 2
            [
                'id' => 103, 'Ref' => 'PR_103', 'sales_tax_invoice_no' => null, 'date' => '2026-11-07',
                'provider_id' => 2, 'warehouse_id' => 2, 'GrandTotal' => 2000, 'paid_amount' => 0,
                'statut' => 'received', 'payment_due_days' => 15, 'payment_due_date' => '2026-11-22',
            ],
            // Orient: upcoming in 4 days (900)
            [
                'id' => 104, 'Ref' => 'PR_104', 'sales_tax_invoice_no' => null, 'date' => '2026-11-21',
                'provider_id' => 3, 'warehouse_id' => 1, 'GrandTotal' => 900, 'paid_amount' => 0,
                'statut' => 'received', 'payment_due_days' => 15, 'payment_due_date' => '2026-12-06',
            ],
            // Paid Supplier: fully paid -> excluded
            [
                'id' => 105, 'Ref' => 'PR_105', 'sales_tax_invoice_no' => null, 'date' => '2026-11-17',
                'provider_id' => 4, 'warehouse_id' => 1, 'GrandTotal' => 700, 'paid_amount' => 700,
                'statut' => 'received', 'payment_due_days' => 15, 'payment_due_date' => '2026-12-02',
            ],
        ]);

        DB::table('payment_purchases')->insert([
            ['purchase_id' => 101, 'date' => '2026-11-20', 'montant' => 200],
            ['purchase_id' => 105, 'date' => '2026-11-25', 'montant' => 700],
        ]);

        $controller = new DashboardController;
        $result = $controller->SupplierAgingSummary(0, [1, 2], '2026-12-02', '2026-12-02');

        $this->assertSame('2026-12-02', $result['as_of']);
        $this->assertSame(800.0, $result['summary']['due_today_amount']);
        $this->assertSame(1, $result['summary']['due_today_suppliers']);
        $this->assertSame(2500.0, $result['summary']['overdue_amount']);
        $this->assertSame(2, $result['summary']['overdue_suppliers']);
        $this->assertSame(3300.0, $result['summary']['payable_now_amount']);
        $this->assertSame(900.0, $result['summary']['upcoming_7d_amount']);
        $this->assertSame(4200.0, $result['summary']['total_outstanding']);

        // Dawlance sorts first because it has an invoice due today
        $this->assertCount(3, $result['suppliers']);
        $this->assertSame('Dawlance Co', $result['suppliers'][0]['supplier_name']);
        $this->assertSame(800.0, $result['suppliers'][0]['due_today_amount']);
        $this->assertSame(500.0, $result['suppliers'][0]['overdue_amount']);
        $this->assertSame('PR_101', $result['suppliers'][0]['invoices'][0]['reference']);
        $this->assertTrue($result['suppliers'][0]['invoices'][0]['is_due_today']);
        $this->assertSame('Due Today', $result['suppliers'][0]['invoices'][0]['status_label']);
        $this->assertSame('PR_102', $result['suppliers'][0]['invoices'][1]['reference']);
        $this->assertTrue($result['suppliers'][0]['invoices'][1]['is_overdue']);
        $this->assertSame(5, $result['suppliers'][0]['invoices'][1]['days_overdue']);

        // Branch 2 filter returns only Haier Co
        $branch2 = $controller->SupplierAgingSummary(2, [1, 2], '2026-12-02', '2026-12-02');
        $this->assertCount(1, $branch2['suppliers']);
        $this->assertSame('Haier Co', $branch2['suppliers'][0]['supplier_name']);
        $this->assertSame(2000.0, $branch2['summary']['overdue_amount']);
    }

    private function createTables(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('providers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('Ref');
            $table->string('sales_tax_invoice_no')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('provider_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->decimal('GrandTotal', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('statut')->default('received');
            $table->unsignedInteger('payment_due_days')->nullable();
            $table->date('payment_due_date')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('payment_purchases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_id');
            $table->date('date');
            $table->decimal('montant', 15, 2)->default(0);
            $table->softDeletes();
            $table->timestamps();
        });
    }
}
