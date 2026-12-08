<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Provider;
use App\Models\PurchaseOrder;
use App\Models\Tax;
use App\Models\UserWarehouse;
use App\Models\Warehouse;
use App\Services\Procurement\ProcurementAuditService;
use App\Services\Procurement\ProcurementNotificationService;
use App\Services\Procurement\PurchaseOrderProgressService;
use App\Services\Procurement\PurchaseOrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseOrderService $service, private PurchaseOrderProgressService $progress, private ProcurementAuditService $audit) {}

    public function index(Request $request)
    {
        $this->permit($request, 'purchase_orders_view');
        $query = PurchaseOrder::with(['provider:id,name', 'warehouse:id,name'])->withCount('gatePasses')->withSum('items as ordered_quantity', 'ordered_quantity');
        $this->scopeWarehouse($query, $request);
        $query->when(trim((string) $request->search), function ($q, $search) {
            $q->where(function ($q) use ($search) {
                $q->where('number', 'like', "%{$search}%")
                    ->orWhereHas('provider', fn ($p) => $p->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('warehouse', fn ($w) => $w->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('items', fn ($i) => $i->where('product_name', 'like', "%{$search}%")->orWhere('variant_name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                    ->orWhereHas('gatePasses', fn ($g) => $g->where('number', 'like', "%{$search}%")->orWhere('supplier_gate_pass_number', 'like', "%{$search}%")->orWhere('vehicle_number', 'like', "%{$search}%")->orWhere('bilty_number', 'like', "%{$search}%"));
            });
        })->when(trim((string) $request->reference), fn ($q, $ref) => $q->where('number', 'like', "%{$ref}%"))
            ->when($request->provider_id, fn ($q, $id) => $q->where('provider_id', $id))
            ->when($request->warehouse_id, fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->status, fn ($q, $status) => $q->where('status', $status))
            ->when($request->gate_pass_status, function ($q, $gpStatus) {
                $receivedSql = "(SELECT COALESCE(SUM(gpi.accepted_quantity), 0) FROM gate_pass_items gpi INNER JOIN gate_passes gp ON gp.id = gpi.gate_pass_id WHERE gp.purchase_order_id = purchase_orders.id AND gp.status IN ('accepted', 'partially_accepted'))";
                $orderedSql = "(SELECT COALESCE(SUM(poi.ordered_quantity), 0) FROM purchase_order_items poi WHERE poi.purchase_order_id = purchase_orders.id)";
                if ($gpStatus === 'cancelled') {
                    $q->where('status', PurchaseOrderStatus::Cancelled->value);
                } elseif ($gpStatus === 'pending_gate_pass') {
                    $q->where('status', '<>', PurchaseOrderStatus::Cancelled->value)
                        ->whereRaw("{$receivedSql} <= 0");
                } elseif ($gpStatus === 'partial_gate_pass') {
                    $q->where('status', '<>', PurchaseOrderStatus::Cancelled->value)
                        ->whereRaw("{$receivedSql} > 0 AND {$orderedSql} > 0 AND ({$receivedSql} + 0.000001) < {$orderedSql}");
                } elseif ($gpStatus === 'gate_pass_received') {
                    $q->where('status', '<>', PurchaseOrderStatus::Cancelled->value)
                        ->whereRaw("{$receivedSql} > 0 AND ({$orderedSql} <= 0 OR ({$receivedSql} + 0.000001) >= {$orderedSql})");
                }
            })
            ->when($request->date_from, fn ($q, $date) => $q->whereDate('order_date', '>=', $date))
            ->when($request->date_to, fn ($q, $date) => $q->whereDate('order_date', '<=', $date));
        $page = $query->latest('id')->paginate(min(100, max(1, (int) $request->get('limit', 20))));
        $canDelete = $request->user('api')->isSuperAdmin();
        $canEdit = $canDelete || $request->user('api')->canProcurement('purchase_orders_edit_draft');
        $page->getCollection()->transform(function ($order) use ($canDelete, $canEdit) {
            $totals = $this->progress->progress($order)['totals'];
            $ordered = (float) ($totals['ordered'] ?? 0);
            $received = (float) ($totals['received'] ?? 0);
            $gatePassStatus = 'pending_gate_pass';

            if ($order->status === PurchaseOrderStatus::Cancelled->value) {
                $gatePassStatus = 'cancelled';
            } elseif ($received > 0 && ($ordered <= 0 || $received + 0.000001 >= $ordered)) {
                $gatePassStatus = 'gate_pass_received';
            } elseif ($received > 0) {
                $gatePassStatus = 'partial_gate_pass';
            }

            return $order
                ->setAttribute('progress', $totals)
                ->setAttribute('gate_pass_status', $gatePassStatus)
                ->setAttribute('can_delete', $canDelete)
                ->setAttribute('can_edit', $canEdit);
        });

        $payload = $page->toArray();
        if ($request->boolean('with_filters')) {
            $warehouses = Warehouse::whereNull('deleted_at');
            if (! $request->user('api')->is_all_warehouses && ! $request->user('api')->isSuperAdmin()) {
                $warehouses->whereIn('id', UserWarehouse::where('user_id', $request->user('api')->id)->pluck('warehouse_id'));
            }
            $payload['filter_options'] = [
                'providers' => Provider::whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
                'warehouses' => $warehouses->orderBy('name')->get(['id', 'name']),
            ];
        }

        return response()->json($payload);
    }

    public function metadata(Request $request)
    {
        $this->permit($request, 'purchase_orders_view', 'purchase_orders_create');
        $warehouses = Warehouse::whereNull('deleted_at');
        if (! $request->user('api')->is_all_warehouses && ! $request->user('api')->isSuperAdmin()) {
            $warehouses->whereIn('id', UserWarehouse::where('user_id', $request->user('api')->id)->pluck('warehouse_id'));
        }

        return response()->json([
            'providers' => Provider::whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'phone', 'email', 'adresse', 'tax_status', 'strn_number', 'ntn_number']),
            'warehouses' => $warehouses->orderBy('name')->get(['id', 'name']),
            'products' => Product::visibleTo($request->user('api'))->whereNull('deleted_at')->with(['variants:id,product_id,name,code,cost,company_rb_price,mrp_price', 'unitPurchase:id,name,ShortName,operator,operator_value'])->orderBy('name')->get(['id', 'name', 'code', 'cost', 'company_rb_price', 'mrp_price', 'unit_purchase_id', 'is_variant']),
            'taxes' => Tax::effective()->forTransaction('purchase')->orderBy('priority')->get(['id', 'name', 'code', 'rate', 'behavior']),
            'statuses' => collect(PurchaseOrderStatus::cases())->map(fn ($case) => $case->value)->values(),
        ]);
    }

    public function store(Request $request)
    {
        $this->permit($request, 'purchase_orders_create');
        $data = $request->validate($this->rules());
        $this->ensureUniqueItemProducts($data['items']);
        $this->assertWarehouse($request, (int) $data['warehouse_id']);

        return response()->json(['purchase_order' => $this->service->create($data, $request->user('api'))], 201);
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->permit($request, 'purchase_orders_view');
        $this->assertWarehouse($request, $purchaseOrder->warehouse_id);
        $purchaseOrder->load(['provider', 'warehouse', 'creator', 'items', 'gatePasses.items', 'supplierInvoices.purchase', 'purchases', 'audits.user']);

        return response()->json(['purchase_order' => $purchaseOrder, 'progress' => $this->progress->progress($purchaseOrder)]);
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder)
    {
        if (! $request->user('api')->isSuperAdmin()) {
            $this->permit($request, 'purchase_orders_edit_draft');
        }
        $this->assertWarehouse($request, $purchaseOrder->warehouse_id);

        $data = $request->validate($this->rules());
        $this->ensureUniqueItemProducts($data['items']);
        $this->assertWarehouse($request, (int) $data['warehouse_id']);

        return response()->json(['purchase_order' => $this->service->update($purchaseOrder, $data, $request->user('api')->isSuperAdmin())]);
    }

    public function issue(Request $request, PurchaseOrder $purchaseOrder, ProcurementNotificationService $notifications)
    {
        $this->permit($request, 'purchase_orders_issue');
        $this->assertWarehouse($request, $purchaseOrder->warehouse_id);
        $order = $this->service->issue($purchaseOrder, $request->user('api'));
        $notifications->send('purchase_orders_view', $order->warehouse_id, 'purchase_order_issued', "Purchase Order {$order->number} was issued.", $order->number, '/app/procurement/purchase-orders/'.$order->id);

        return response()->json(['purchase_order' => $order]);
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->permit($request, 'purchase_orders_cancel');
        $this->assertWarehouse($request, $purchaseOrder->warehouse_id);
        $data = $request->validate(['reason' => 'required|string|max:2000']);
        DB::transaction(function () use ($purchaseOrder, $request, $data) {
            $order = PurchaseOrder::lockForUpdate()->findOrFail($purchaseOrder->id);
            if ($order->gatePasses()->whereIn('status', ['accepted', 'partially_accepted'])->exists()) {
                throw ValidationException::withMessages(['status' => ['A Purchase Order with received stock cannot be cancelled without a controlled stock reversal.']]);
            }
            $old = ['status' => $order->status];
            $order->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $request->user('api')->id, 'cancellation_reason' => $data['reason']]);
            $this->audit->record($order, 'cancelled', $old, ['status' => 'cancelled'], $data['reason']);
        });

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request, PurchaseOrder $purchaseOrder)
    {
        $user = $request->user('api');
        abort_unless($user && $user->isSuperAdmin(), 403, 'Only the Super Admin can delete Purchase Orders.');

        if ($purchaseOrder->gatePasses()->exists()) {
            throw ValidationException::withMessages([
                'purchase_order' => ['Delete the related Gate Pass first before deleting this Purchase Order.'],
            ]);
        }

        if (DB::table('supplier_invoices')->where('purchase_order_id', $purchaseOrder->id)->exists()
            || DB::table('purchases')->where('purchase_order_id', $purchaseOrder->id)->exists()) {
            throw ValidationException::withMessages([
                'purchase_order' => ['A Purchase Order with a linked invoice or purchase cannot be deleted.'],
            ]);
        }

        DB::transaction(function () use ($purchaseOrder) {
            $order = PurchaseOrder::lockForUpdate()->findOrFail($purchaseOrder->id);
            if (DB::table('gate_passes')->where('purchase_order_id', $order->id)->exists()) {
                throw ValidationException::withMessages([
                    'purchase_order' => ['Delete the related Gate Pass first before deleting this Purchase Order.'],
                ]);
            }

            DB::table('procurement_audits')->where('purchase_order_id', $order->id)->update(['purchase_order_id' => null]);
            DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->delete();
            $order->delete();
        });

        return response()->json(['message' => 'Purchase Order deleted successfully.']);
    }

    public function pdf(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->permit($request, 'purchase_orders_pdf', 'purchase_orders_view');
        $this->assertWarehouse($request, $purchaseOrder->warehouse_id);
        $purchaseOrder->load(['provider', 'warehouse', 'items']);

        return Pdf::loadView('pdf.purchase_order', ['order' => $purchaseOrder, 'setting' => \App\Models\Setting::whereNull('deleted_at')->first()])
            ->setPaper('a4')->download($purchaseOrder->number.'.pdf');
    }

    private function rules(): array
    {
        return [
            'order_date' => 'required|date', 'expected_delivery_date' => 'nullable|date|after_or_equal:order_date',
            'provider_id' => 'required|integer|exists:providers,id', 'warehouse_id' => 'required|integer|exists:warehouses,id',
            'notes' => 'nullable|string|max:5000', 'terms' => 'nullable|string|max:10000', 'reason' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1', 'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.product_variant_id' => 'nullable|integer|exists:product_variants,id', 'items.*.unit_id' => 'nullable|integer|exists:units,id',
            'items.*.quantity' => 'required|integer|min:1', 'items.*.unit_price' => 'nullable|numeric|min:0|decimal:0,6',
            'items.*.discount' => 'nullable|numeric|min:0|decimal:0,6', 'items.*.discount_method' => ['nullable', Rule::in(['fixed', 'percentage'])],
            'items.*.tax_id' => 'nullable|integer|exists:taxes,id', 'items.*.notes' => 'nullable|string|max:1000',
        ];
    }

    private function ensureUniqueItemProducts(array $items): void
    {
        $seen = [];
        foreach ($items as $item) {
            $key = (int) $item['product_id'].':'.((int) ($item['product_variant_id'] ?? 0));
            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    'items' => ['The same product/model can only be added once. Change its quantity on the existing line.'],
                ]);
            }
            $seen[$key] = true;
        }
    }

    private function permit(Request $request, string ...$permissions): void
    {
        if (! collect($permissions)->contains(fn ($permission) => $request->user('api')->canProcurement($permission))) {
            abort(403);
        }
    }

    private function assertWarehouse(Request $request, int $warehouseId): void
    {
        $user = $request->user('api');
        if ($user->isSuperAdmin() || $user->is_all_warehouses) {
            return;
        }
        abort_unless(UserWarehouse::where('user_id', $user->id)->where('warehouse_id', $warehouseId)->exists(), 403);
    }

    private function scopeWarehouse($query, Request $request): void
    {
        $user = $request->user('api');
        if ($user->isSuperAdmin() || $user->is_all_warehouses) {
            return;
        }
        $query->whereIn('warehouse_id', UserWarehouse::where('user_id', $user->id)->pluck('warehouse_id'));
    }
}
