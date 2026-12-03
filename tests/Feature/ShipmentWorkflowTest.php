<?php

namespace Tests\Feature;

use App\Http\Controllers\ShipmentController;
use App\Models\Sale;
use App\Models\ShipmentItem;
use App\Models\User;
use App\Services\CommissionService;
use App\Services\SaleReturnEligibilityService;
use App\Services\ShipmentEligibilityService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class ShipmentWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $commission = Mockery::mock(CommissionService::class);
        $commission->shouldReceive('calculateForSale')->zeroOrMoreTimes()->andReturn([]);
        $this->app->instance(CommissionService::class, $commission);

        $this->createTables();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('shipment_items');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('sale_return_details');
        Schema::dropIfExists('sale_returns');
        Schema::dropIfExists('sale_details');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('products');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('users');
        parent::tearDown();
    }

    public function test_already_shipped_item_cannot_be_shipped_again(): void
    {
        [$sale, $detailIds] = $this->seedSale([6000, 5000], 11000, 11000, 10000);
        $service = app(ShipmentEligibilityService::class);

        $service->shipSelectedItems($sale, [$detailIds[0]], [], 1);

        try {
            $service->shipSelectedItems($sale->fresh(), [$detailIds[0]], ['eligible' => true], 1);
            $this->fail('A duplicate shipment should have been rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('already been shipped', $e->getMessage());
        }

        $this->assertSame(1, ShipmentItem::count());
        $this->assertSame('ordered', $sale->fresh()->statut);
    }

    public function test_partial_then_final_shipment_updates_sale_status_from_ordered_to_completed(): void
    {
        [$sale, $detailIds] = $this->seedSale([6000, 5000], 11000, 11000, 10000);
        $service = app(ShipmentEligibilityService::class);

        $first = $service->shipSelectedItems($sale, [$detailIds[0]], [], 1);
        $this->assertFalse($first['all_shipped']);
        $this->assertSame('ordered', $sale->fresh()->statut);

        $second = $service->shipSelectedItems($sale->fresh(), [$detailIds[1]], [], 1);
        $this->assertTrue($second['all_shipped']);
        $this->assertSame('completed', $sale->fresh()->statut);
        $this->assertSame('shipped', $sale->fresh()->shipping_status);
        $this->assertSame(2, ShipmentItem::count());
    }

    public function test_one_of_nine_units_can_be_shipped_and_eight_remain(): void
    {
        [$sale, $detailIds] = $this->seedSale([9000], 9000, 9000, 0);
        DB::table('sale_details')->where('id', $detailIds[0])->update(['quantity' => 9]);
        $service = app(ShipmentEligibilityService::class);

        $result = $service->shipSelectedItems($sale->fresh(), [$detailIds[0]], [
            'quantities' => [$detailIds[0] => 1],
        ], 1);

        $this->assertFalse($result['all_shipped']);
        $this->assertSame(1.0, (float) ShipmentItem::first()->quantity);
        $this->assertSame(1.0, (float) $result['receipt']['items'][0]['picked_quantity']);
        $this->assertSame(8.0, (float) $result['receipt']['items'][0]['remaining_quantity']);
        $this->assertSame(8.0, (float) $service->forSale($sale->fresh())['items'][0]['remaining_quantity']);
        $this->assertSame('ordered', $sale->fresh()->statut);
    }

    public function test_fully_paid_discounted_partial_deliveries_do_not_leave_rounding_cent_outstanding(): void
    {
        // Reproduces real-world rounding drift: discounted GrandTotal = 188,500.00 fully paid,
        // customer has 0 credit limit, last line has qty 2 split 1 + 1 across two deliveries.
        [$sale, $detailIds] = $this->seedSale([15000, 32500, 92000, 41000, 5000, 7000], 188500.00, 188500.00, 0);
        DB::table('sale_details')->where('id', $detailIds[3])->update(['quantity' => 2]);
        DB::table('sale_details')->where('id', $detailIds[4])->update(['quantity' => 2]);
        DB::table('sale_details')->where('id', $detailIds[5])->update(['quantity' => 2]);

        $service = app(ShipmentEligibilityService::class);

        // First delivery: ship lines 0..4 in full, and 1 of 2 units of line 5 (plus simulate legacy +0.02 rounding drift)
        $service->shipSelectedItems($sale->fresh(), $detailIds, [
            'quantities' => [
                $detailIds[0] => 1,
                $detailIds[1] => 1,
                $detailIds[2] => 1,
                $detailIds[3] => 2,
                $detailIds[4] => 2,
                $detailIds[5] => 1,
            ],
        ], 1);

        // Even if an earlier shipment_item rounded up by +0.02 in item_total and paid_amount:
        DB::table('shipment_items')->where('sale_detail_id', $detailIds[5])->update([
            'item_total' => DB::raw('item_total + 0.02'),
            'paid_amount' => DB::raw('paid_amount + 0.02'),
        ]);

        $state = $service->forSale($sale->fresh());
        $this->assertCount(1, $state['items']);
        $this->assertSame([15000.0, 32500.0, 92000.0, 41000.0, 5000.0, 3500.0], array_column($state['delivered_items'], 'item_total'));
        $lastItem = $state['items'][0];
        $this->assertSame(3500.0, (float) $lastItem['item_total']);
        $this->assertSame(3500.0, (float) $lastItem['paid_amount']);
        $this->assertSame(0.0, (float) $lastItem['outstanding_amount']);
        $this->assertTrue($lastItem['eligible']);
        $this->assertSame('paid', $lastItem['eligibility_type']);

        // Shipping the final unit succeeds with 0 credit limit and completes the sale
        $final = $service->shipSelectedItems($sale->fresh(), [$detailIds[5]], [
            'quantities' => [$detailIds[5] => 1],
        ], 1);
        $this->assertTrue($final['all_shipped']);
        $this->assertSame('completed', $sale->fresh()->statut);
    }

    public function test_unpaid_discounted_sale_keeps_item_totals_and_caps_credit_at_grand_total(): void
    {
        [$sale, $detailIds] = $this->seedSale([15000, 5000], 18000, 0, 0);
        $service = app(ShipmentEligibilityService::class);

        $blockedView = $service->forSale($sale);
        $this->assertSame(15000.0, (float) $blockedView['items'][0]['item_total']);
        $this->assertSame(5000.0, (float) $blockedView['items'][1]['item_total']);
        $this->assertFalse($blockedView['items'][1]['eligible']);

        DB::table('clients')->where('id', 1)->update(['credit_limit' => 18000]);
        $result = $service->shipSelectedItems($sale->fresh(), $detailIds, [], 1);

        $this->assertTrue($result['all_shipped']);
        $this->assertSame('completed', $sale->fresh()->statut);
        $this->assertSame(18000.0, round((float) ShipmentItem::sum('outstanding_amount'), 2));
    }

    public function test_combined_credit_failure_rolls_back_every_shipment_change(): void
    {
        [$sale, $detailIds] = $this->seedSale([6000, 5000], 11000, 0, 10000);
        $service = app(ShipmentEligibilityService::class);

        try {
            $service->shipSelectedItems($sale, $detailIds, ['eligible' => true], 1);
            $this->fail('Combined credit above the limit should have been rejected.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('exceed', $e->getMessage());
        }

        $this->assertSame(0, DB::table('shipments')->count());
        $this->assertSame(0, ShipmentItem::count());
        $this->assertSame('ordered', $sale->fresh()->statut);
        $this->assertNull($sale->fresh()->shipping_status);
    }

    public function test_existing_credit_reservation_reduces_credit_for_remaining_items(): void
    {
        [$sale, $detailIds] = $this->seedSale([6000, 5000], 11000, 0, 10000);
        $service = app(ShipmentEligibilityService::class);

        $service->shipSelectedItems($sale, [$detailIds[0]], [], 1);
        $view = $service->forSale($sale->fresh());

        $this->assertSame(4000.0, $view['credit']['available_credit']);
        $this->assertCount(1, $view['items']);
        $this->assertFalse($view['items'][0]['eligible']);
        $this->assertSame(1000.0, $view['items'][0]['additional_required']);
    }

    public function test_eligibility_view_keeps_shipped_items_visible_separately_from_remaining_items(): void
    {
        [$sale, $detailIds] = $this->seedSale([6000, 5000], 11000, 11000, 10000);
        $service = app(ShipmentEligibilityService::class);

        $service->shipSelectedItems($sale, [$detailIds[0]], [], 1);
        $view = $service->forSale($sale->fresh());

        $this->assertCount(2, $view['all_items']);
        $this->assertCount(1, $view['items']);
        $this->assertTrue($view['all_items'][0]['is_shipped']);
        $this->assertFalse($view['all_items'][1]['is_shipped']);
        $this->assertSame(1, $view['shipped_count']);
        $this->assertSame(1, $view['unshipped_count']);
    }

    public function test_partial_sale_return_allows_only_shipped_sale_lines(): void
    {
        [$sale, $detailIds] = $this->seedSale([6000, 5000], 11000, 11000, 10000);
        app(ShipmentEligibilityService::class)->shipSelectedItems($sale, [$detailIds[0]], [], 1);

        $eligibility = app(SaleReturnEligibilityService::class);
        $available = $eligibility->returnableQuantities($sale->fresh()->load('details'));

        $this->assertSame(1.0, $available[$detailIds[0]]);
        $this->assertSame(0.0, $available[$detailIds[1]]);
        $this->assertTrue($eligibility->hasDeliveredItems($sale->fresh()->load('details.shipmentItem')));

        $validated = $eligibility->validateDetails($sale->fresh()->load('details'), [[
            'id' => $detailIds[0],
            'product_id' => 1,
            'product_variant_id' => null,
            'sale_unit_id' => null,
            'quantity' => 1,
        ]]);
        $this->assertSame($detailIds[0], $validated->first()['sale_detail_id']);

        $this->expectException(ValidationException::class);
        $eligibility->validateDetails($sale->fresh()->load('details'), [[
            'id' => $detailIds[1],
            'product_id' => 1,
            'product_variant_id' => null,
            'sale_unit_id' => null,
            'quantity' => 1,
        ]]);
    }

    public function test_return_details_use_the_original_sale_price_and_tax_instead_of_submitted_values(): void
    {
        [$sale, $detailIds] = $this->seedSale([100], 100, 100, 0);
        DB::table('sales')->where('id', $sale->id)->update(['statut' => 'completed']);
        DB::table('sale_details')->where('id', $detailIds[0])->update([
            'price' => 100,
            'TaxNet' => 5,
            'tax_method' => '1',
            'discount' => 10,
            'discount_method' => '1',
        ]);

        $validated = app(SaleReturnEligibilityService::class)
            ->validateDetails($sale->fresh()->load('details'), [[
                'id' => $detailIds[0],
                'product_id' => 1,
                'product_variant_id' => null,
                'sale_unit_id' => null,
                'quantity' => 1,
                'Unit_price' => 1,
                'tax_percent' => 100,
                'tax_method' => '2',
                'discount' => 0,
                'discount_Method' => '2',
                'subtotal' => 999,
            ]])
            ->first();

        $this->assertSame(100.0, $validated['Unit_price']);
        $this->assertSame(5.0, $validated['tax_percent']);
        $this->assertSame(10.0, $validated['discount']);
        $this->assertSame(94.5, $validated['subtotal']);
    }

    public function test_existing_return_quantity_cannot_be_returned_again(): void
    {
        [$sale, $detailIds] = $this->seedSale([6000], 6000, 6000, 0);
        app(ShipmentEligibilityService::class)->shipSelectedItems($sale, [$detailIds[0]], [], 1);
        DB::table('sale_returns')->insert([
            'id' => 1,
            'client_id' => 1,
            'sale_id' => $sale->id,
            'GrandTotal' => 6000,
            'paid_amount' => 0,
            'deleted_at' => null,
        ]);
        DB::table('sale_return_details')->insert([
            'sale_return_id' => 1,
            'sale_detail_id' => $detailIds[0],
            'product_id' => 1,
            'quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $available = app(SaleReturnEligibilityService::class)
            ->returnableQuantities($sale->fresh()->load('details'));

        $this->assertSame(0.0, $available[$detailIds[0]]);
    }

    public function test_selected_item_uses_sale_payment_before_unshipped_items(): void
    {
        [$sale, $detailIds] = $this->seedSale([33000, 88000, 15500], 136500, 135000, 0);
        $service = app(ShipmentEligibilityService::class);

        $service->shipSelectedItems($sale, [$detailIds[2]], [], 1);

        $shipped = ShipmentItem::where('sale_detail_id', $detailIds[2])->firstOrFail();
        $this->assertSame('15500.00', $shipped->paid_amount);
        $this->assertSame('0.00', $shipped->outstanding_amount);

        $view = $service->forSale($sale->fresh());
        $this->assertSame(119500.0, $view['available_paid_amount']);
        $this->assertSame(1500.0, $view['sale_balance']);
        $this->assertCount(2, $view['items']);
        $this->assertTrue($view['items'][0]['eligible']);
        $this->assertTrue($view['items'][1]['eligible']);

        try {
            $service->shipSelectedItems($sale->fresh(), [$detailIds[0], $detailIds[1]], [], 1);
            $this->fail('The remaining items should require the final 1500 payment when selected together.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('unpaid', $e->getMessage());
        }

        $this->assertSame(1, ShipmentItem::count());
    }

    public function test_delivery_method_and_driver_name_are_saved_with_the_shipment(): void
    {
        [$sale, $detailIds] = $this->seedSale([6000, 5000], 11000, 11000, 0);
        $service = app(ShipmentEligibilityService::class);

        $service->shipSelectedItems($sale, [$detailIds[0]], [
            'delivery_method' => 'almadina_driver',
            'driver_name' => 'Muhammad Ali',
        ], 1);

        $this->assertDatabaseHas('shipments', [
            'sale_id' => $sale->id,
            'delivery_method' => 'almadina_driver',
            'driver_name' => 'Muhammad Ali',
        ]);
        $this->assertDatabaseHas('shipment_items', [
            'sale_detail_id' => $detailIds[0],
            'delivery_method' => 'almadina_driver',
            'driver_name' => 'Muhammad Ali',
        ]);

        $service->shipSelectedItems($sale->fresh(), [$detailIds[1]], [
            'delivery_method' => 'self_delivery',
            'driver_name' => 'Must be cleared',
        ], 1);

        $this->assertDatabaseHas('shipments', [
            'sale_id' => $sale->id,
            'delivery_method' => 'self_delivery',
            'driver_name' => null,
        ]);
        $this->assertDatabaseHas('shipment_items', [
            'sale_detail_id' => $detailIds[1],
            'delivery_method' => 'self_delivery',
            'driver_name' => null,
        ]);
        $this->assertDatabaseHas('shipment_items', [
            'sale_detail_id' => $detailIds[0],
            'delivery_method' => 'almadina_driver',
            'driver_name' => 'Muhammad Ali',
        ]);
    }

    public function test_completed_sale_does_not_count_its_own_receivable_twice(): void
    {
        [$sale] = $this->seedSale([6000], 6000, 0, 6000);
        DB::table('sales')->where('id', $sale->id)->update(['statut' => 'completed']);

        $view = app(ShipmentEligibilityService::class)->forSale($sale->fresh());

        $this->assertSame(6000.0, $view['credit']['available_credit']);
        $this->assertTrue($view['items'][0]['eligible']);
    }

    public function test_zero_credit_limit_is_not_treated_as_unlimited(): void
    {
        [$sale] = $this->seedSale([1000], 1000, 0, 0);

        $view = app(ShipmentEligibilityService::class)->forSale($sale);

        $this->assertFalse($view['credit']['unlimited']);
        $this->assertSame(0.0, $view['credit']['available_credit']);
        $this->assertFalse($view['items'][0]['eligible']);
    }

    public function test_unique_item_marker_prevents_concurrent_duplicate_insert(): void
    {
        [$sale, $detailIds] = $this->seedSale([6000, 5000], 11000, 11000, 10000);
        app(ShipmentEligibilityService::class)->shipSelectedItems($sale, [$detailIds[0]], [], 1);
        $existing = ShipmentItem::firstOrFail();

        $this->expectException(QueryException::class);
        DB::table('shipment_items')->insert([
            'shipment_id' => $existing->shipment_id,
            'sale_detail_id' => $existing->sale_detail_id,
            'shipped_by' => 1,
            'item_total' => 6000,
            'paid_amount' => 6000,
            'outstanding_amount' => 0,
            'credit_amount' => 0,
            'shipped_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_unauthorized_user_is_rejected_before_shipment_data_is_read(): void
    {
        $controller = new class extends ShipmentController
        {
            public function authorizeForUser($user, $ability, $arguments = [])
            {
                throw new AuthorizationException('Forbidden');
            }
        };
        $request = Request::create('/api/shipments/1', 'GET');
        $request->setUserResolver(fn () => new User);

        $this->expectException(AuthorizationException::class);
        $controller->show($request, 1, app(ShipmentEligibilityService::class));
    }

    private function seedSale(array $totals, float $grandTotal, float $paid, float $creditLimit): array
    {
        DB::table('users')->insert(['id' => 1]);
        DB::table('clients')->insert([
            'id' => 1,
            'name' => 'Test Customer',
            'opening_balance' => 0,
            'credit_limit' => $creditLimit,
            'points' => 0,
            'is_royalty_eligible' => 0,
            'deleted_at' => null,
        ]);
        DB::table('products')->insert([
            'id' => 1,
            'name' => 'Service Item',
            'code' => 'SRV-1',
            'type' => 'is_service',
            'unit_sale_id' => null,
            'points' => 0,
            'is_batch_tracked' => 0,
            'is_active' => 1,
            'deleted_at' => null,
        ]);
        DB::table('sales')->insert([
            'id' => 1,
            'Ref' => 'SL_1',
            'client_id' => 1,
            'warehouse_id' => 1,
            'user_id' => 1,
            'GrandTotal' => $grandTotal,
            'paid_amount' => $paid,
            'statut' => 'ordered',
            'payment_statut' => $paid > 0 ? 'partial' : 'unpaid',
            'shipping_status' => null,
            'earned_points' => 0,
            'sales_agent_id' => null,
            'quickbooks_realm_id' => null,
            'deleted_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $detailIds = [];
        foreach ($totals as $index => $total) {
            $detailIds[] = DB::table('sale_details')->insertGetId([
                'sale_id' => 1,
                'product_id' => 1,
                'product_variant_id' => null,
                'sale_unit_id' => null,
                'quantity' => 1,
                'total' => $total,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [Sale::findOrFail(1), $detailIds];
    }

    private function createTables(): void
    {
        Schema::create('users', fn (Blueprint $table) => $table->increments('id'));
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->decimal('credit_limit', 15, 2)->default(0);
            $table->decimal('points', 15, 2)->default(0);
            $table->boolean('is_royalty_eligible')->default(false);
            $table->softDeletes();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('type');
            $table->unsignedInteger('unit_sale_id')->nullable();
            $table->decimal('points', 15, 2)->default(0);
            $table->boolean('is_batch_tracked')->default(false);
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });
        Schema::create('sales', function (Blueprint $table) {
            $table->increments('id');
            $table->string('Ref');
            $table->unsignedInteger('client_id');
            $table->unsignedInteger('warehouse_id');
            $table->unsignedInteger('user_id');
            $table->decimal('GrandTotal', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('statut');
            $table->string('payment_statut');
            $table->string('shipping_status')->nullable();
            $table->decimal('earned_points', 15, 2)->default(0);
            $table->unsignedInteger('sales_agent_id')->nullable();
            $table->string('quickbooks_realm_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('sale_details', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('sale_id');
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('product_variant_id')->nullable();
            $table->unsignedInteger('sale_unit_id')->nullable();
            $table->decimal('quantity', 15, 2);
            $table->decimal('total', 15, 2);
            $table->decimal('price', 15, 2)->default(0);
            $table->decimal('TaxNet', 8, 2)->default(0);
            $table->string('tax_method')->default('1');
            $table->decimal('discount', 8, 2)->default(0);
            $table->string('discount_method')->default('2');
            $table->string('imei_number')->nullable();
            $table->timestamps();
        });
        Schema::create('sale_returns', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('client_id');
            $table->unsignedInteger('sale_id')->nullable();
            $table->decimal('GrandTotal', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->softDeletes();
        });
        Schema::create('sale_return_details', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('sale_return_id');
            $table->unsignedInteger('sale_detail_id')->nullable();
            $table->unsignedInteger('product_id');
            $table->decimal('quantity', 15, 2);
            $table->timestamps();
        });
        Schema::create('shipments', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->timestamp('date')->useCurrent();
            $table->string('Ref');
            $table->unsignedInteger('sale_id');
            $table->string('delivered_to')->nullable();
            $table->text('shipping_address')->nullable();
            $table->string('status');
            $table->text('shipping_details')->nullable();
            $table->string('delivery_method', 32)->default('self_delivery');
            $table->string('driver_name', 192)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('shipment_items', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('shipment_id');
            $table->unsignedInteger('sale_detail_id')->unique();
            $table->decimal('quantity', 15, 2)->nullable();
            $table->unsignedInteger('shipped_by');
            $table->string('delivery_method', 32)->default('self_delivery');
            $table->string('driver_name', 192)->nullable();
            $table->decimal('item_total', 15, 2);
            $table->decimal('paid_amount', 15, 2);
            $table->decimal('outstanding_amount', 15, 2);
            $table->decimal('credit_amount', 15, 2);
            $table->timestamp('shipped_at');
            $table->timestamps();
        });
    }
}
