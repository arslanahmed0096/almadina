<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\GatePass;
use App\Models\Provider;
use App\Models\PurchaseOrder;
use App\Models\UserWarehouse;
use App\Models\Warehouse;
use App\Services\Procurement\GatePassService;
use App\Services\Procurement\ProcurementAuditService;
use App\Services\Procurement\PurchaseOrderProgressService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GatePassController extends Controller
{
    public function __construct(
        private GatePassService $service,
        private ProcurementAuditService $audit,
        private PurchaseOrderProgressService $progress
    ) {}

    public function index(Request $request)
    {
        $this->permit($request, 'gate_passes_view');
        $q = GatePass::with(['purchaseOrder:id,number', 'provider:id,name', 'warehouse:id,name'])->withSum('items as delivered_quantity', 'delivered_quantity')->withSum('items as accepted_quantity', 'accepted_quantity');
        $this->scope($q, $request);
        $q->when(trim((string) $request->search), fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")
            ->orWhere('supplier_gate_pass_number', 'like', "%{$s}%")
            ->orWhere('bilty_number', 'like', "%{$s}%")
            ->orWhere('vehicle_number', 'like', "%{$s}%")
            ->orWhereHas('provider', fn ($p) => $p->where('name', 'like', "%{$s}%"))
            ->orWhereHas('warehouse', fn ($w) => $w->where('name', 'like', "%{$s}%"))
            ->orWhereHas('items', fn ($i) => $i->where('product_name', 'like', "%{$s}%")->orWhere('variant_name', 'like', "%{$s}%")->orWhere('sku', 'like', "%{$s}%"))
            ->orWhereHas('purchaseOrder', fn ($p) => $p->where('number', 'like', "%{$s}%"))))
            ->when(trim((string) $request->reference), fn ($q, $ref) => $q->where(fn ($q) => $q->where('number', 'like', "%{$ref}%")->orWhere('supplier_gate_pass_number', 'like', "%{$ref}%")->orWhereHas('purchaseOrder', fn ($p) => $p->where('number', 'like', "%{$ref}%"))))
            ->when(trim((string) $request->vehicle_number), fn ($q, $v) => $q->where('vehicle_number', 'like', "%{$v}%"))
            ->when(trim((string) $request->bilty_number), fn ($q, $v) => $q->where('bilty_number', 'like', "%{$v}%"))
            ->when($request->receipt_type === 'direct', fn ($q) => $q->whereNull('purchase_order_id'))
            ->when($request->receipt_type === 'purchase_order', fn ($q) => $q->whereNotNull('purchase_order_id'))
            ->when($request->provider_id, fn ($q, $id) => $q->where('provider_id', $id))
            ->when($request->warehouse_id, fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->invoice_status, function ($q, $invStatus) {
                $acceptedSql = '(SELECT COALESCE(SUM(gpi.accepted_quantity), 0) FROM gate_pass_items gpi WHERE gpi.gate_pass_id = gate_passes.id)';
                $invoicedSql = "(COALESCE((SELECT SUM(sii.quantity) FROM supplier_invoice_items sii INNER JOIN supplier_invoices si ON si.id = sii.supplier_invoice_id INNER JOIN gate_pass_items gpi ON gpi.id = sii.gate_pass_item_id WHERE gpi.gate_pass_id = gate_passes.id AND si.status <> 'cancelled'), 0) + COALESCE((SELECT SUM(pgpi.quantity) FROM purchase_gate_pass_items pgpi INNER JOIN purchases p ON p.id = pgpi.purchase_id INNER JOIN gate_pass_items gpi ON gpi.id = pgpi.gate_pass_item_id WHERE gpi.gate_pass_id = gate_passes.id AND p.deleted_at IS NULL AND p.posting_status <> 'cancelled'), 0))";
                if ($invStatus === 'not_applicable') {
                    $q->whereIn('status', ['cancelled', 'rejected']);
                } elseif ($invStatus === 'pending_invoice') {
                    $q->whereNotIn('status', ['cancelled', 'rejected'])
                        ->whereRaw("{$invoicedSql} <= 0");
                } elseif ($invStatus === 'partial_invoice_received') {
                    $q->whereNotIn('status', ['cancelled', 'rejected'])
                        ->whereRaw("{$invoicedSql} > 0 AND {$acceptedSql} > 0 AND ({$invoicedSql} + 0.000001) < {$acceptedSql}");
                } elseif ($invStatus === 'completed_invoice') {
                    $q->whereNotIn('status', ['cancelled', 'rejected'])
                        ->whereRaw("{$invoicedSql} > 0 AND ({$acceptedSql} <= 0 OR ({$invoicedSql} + 0.000001) >= {$acceptedSql})");
                }
            })
            ->when($request->date_from, fn ($q, $date) => $q->whereDate('delivered_at', '>=', $date))
            ->when($request->date_to, fn ($q, $date) => $q->whereDate('delivered_at', '<=', $date));

        $page = $q->latest('id')->paginate(min(100, max(1, (int) $request->get('limit', 20))));
        $purchaseOrderIds = $page->getCollection()->pluck('purchase_order_id')->filter()->unique()->values();
        $gatePassIds = $page->getCollection()->pluck('id')->filter()->unique()->values();
        $remainingByOrder = collect();
        $invoiceableByGatePass = $gatePassIds->mapWithKeys(fn ($id) => [$id => false]);
        $supplierInvoiceQuantity = DB::table('supplier_invoice_items as invoice_items')
            ->join('supplier_invoices as invoices', 'invoices.id', '=', 'invoice_items.supplier_invoice_id')
            ->join('gate_pass_items as items', 'items.id', '=', 'invoice_items.gate_pass_item_id')
            ->whereIn('items.gate_pass_id', $gatePassIds)
            ->where('invoices.status', '<>', 'cancelled')
            ->selectRaw('items.gate_pass_id, SUM(invoice_items.quantity) AS quantity')
            ->groupBy('items.gate_pass_id')
            ->pluck('quantity', 'items.gate_pass_id');
        $purchaseInvoiceQuantity = DB::table('purchase_gate_pass_items as allocations')
            ->join('purchases', 'purchases.id', '=', 'allocations.purchase_id')
            ->join('gate_pass_items as items', 'items.id', '=', 'allocations.gate_pass_item_id')
            ->whereIn('items.gate_pass_id', $gatePassIds)
            ->whereNull('purchases.deleted_at')
            ->where('purchases.posting_status', '<>', 'cancelled')
            ->selectRaw('items.gate_pass_id, SUM(allocations.quantity) AS quantity')
            ->groupBy('items.gate_pass_id')
            ->pluck('quantity', 'items.gate_pass_id');
        $invoicedByGatePass = $gatePassIds->mapWithKeys(fn ($id) => [
            $id => (float) ($supplierInvoiceQuantity[$id] ?? 0) + (float) ($purchaseInvoiceQuantity[$id] ?? 0),
        ]);
        if ($purchaseOrderIds->isNotEmpty()) {
            $orderItems = DB::table('purchase_order_items')
                ->whereIn('purchase_order_id', $purchaseOrderIds)
                ->get(['id', 'purchase_order_id', 'ordered_quantity']);
            $gatePassReceived = DB::table('gate_pass_items as items')
                ->join('gate_passes as gates', 'gates.id', '=', 'items.gate_pass_id')
                ->whereIn('gates.purchase_order_id', $purchaseOrderIds)
                ->whereIn('gates.status', ['accepted', 'partially_accepted'])
                ->selectRaw('items.purchase_order_item_id, SUM(items.accepted_quantity) AS quantity')
                ->groupBy('items.purchase_order_item_id')
                ->pluck('quantity', 'items.purchase_order_item_id');

            $remainingByOrder = $orderItems->groupBy('purchase_order_id')->map(fn ($items) => (float) $items->sum(fn ($item) => max(
                0,
                (float) $item->ordered_quantity
                    - (float) ($gatePassReceived[$item->id] ?? 0)
            )));

            $purchaseInvoiced = DB::table('purchase_details as details')
                ->join('purchases', 'purchases.id', '=', 'details.purchase_id')
                ->whereIn('details.purchase_order_item_id', $orderItems->pluck('id'))
                ->whereNull('purchases.deleted_at')
                ->where('purchases.posting_status', '<>', 'cancelled')
                ->selectRaw('details.purchase_order_item_id, SUM(details.quantity) AS quantity')
                ->groupBy('details.purchase_order_item_id')
                ->pluck('quantity', 'details.purchase_order_item_id');
            $supplierInvoiceInvoiced = DB::table('supplier_invoice_items as invoice_items')
                ->join('supplier_invoices as invoices', 'invoices.id', '=', 'invoice_items.supplier_invoice_id')
                ->join('gate_pass_items as items', 'items.id', '=', 'invoice_items.gate_pass_item_id')
                ->whereIn('items.purchase_order_item_id', $orderItems->pluck('id'))
                ->where('invoices.status', '<>', 'cancelled')
                ->selectRaw('items.purchase_order_item_id, SUM(invoice_items.quantity) AS quantity')
                ->groupBy('items.purchase_order_item_id')
                ->pluck('quantity', 'items.purchase_order_item_id');
            $invoicedByItem = $orderItems->mapWithKeys(fn ($item) => [
                $item->id => (float) ($purchaseInvoiced[$item->id] ?? 0) + (float) ($supplierInvoiceInvoiced[$item->id] ?? 0),
            ]);
            $usedByGateItem = DB::table('purchase_gate_pass_items as used_items')
                ->join('purchases', 'purchases.id', '=', 'used_items.purchase_id')
                ->whereIn('used_items.gate_pass_item_id', DB::table('gate_pass_items')->whereIn('gate_pass_id', $gatePassIds)->pluck('id'))
                ->whereNull('purchases.deleted_at')
                ->where('purchases.posting_status', '<>', 'cancelled')
                ->selectRaw('used_items.gate_pass_item_id, SUM(used_items.quantity) AS quantity')
                ->groupBy('used_items.gate_pass_item_id')
                ->pluck('quantity', 'used_items.gate_pass_item_id');
            $gateItems = DB::table('gate_pass_items')
                ->whereIn('gate_pass_id', $gatePassIds)
                ->where('accepted_quantity', '>', 0)
                ->get(['id', 'gate_pass_id', 'purchase_order_item_id', 'accepted_quantity']);
            $allocatedByPoItem = [];
            foreach ($gateItems as $item) {
                $gateItemRemaining = max(0, (float) $item->accepted_quantity - (float) ($usedByGateItem[$item->id] ?? 0));
                $poInvoiceRemaining = max(
                    0,
                    (float) ($orderItems->firstWhere('id', $item->purchase_order_item_id)?->ordered_quantity ?? 0)
                        - (float) ($invoicedByItem[$item->purchase_order_item_id] ?? 0)
                        - (float) ($allocatedByPoItem[$item->purchase_order_item_id] ?? 0)
                );
                $invoiceable = min($gateItemRemaining, $poInvoiceRemaining);
                if ($invoiceable > 0) {
                    $invoiceableByGatePass[$item->gate_pass_id] = true;
                    $allocatedByPoItem[$item->purchase_order_item_id] = (float) ($allocatedByPoItem[$item->purchase_order_item_id] ?? 0) + $invoiceable;
                }
            }
        }
        $canDelete = $request->user('api')->isSuperAdmin();
        $page->getCollection()->transform(function ($gatePass) use ($remainingByOrder, $invoiceableByGatePass, $invoicedByGatePass, $canDelete) {
            $accepted = max(0, (float) ($gatePass->accepted_quantity ?? 0));
            $invoiced = max(0, (float) ($invoicedByGatePass[$gatePass->id] ?? 0));
            $invoiceStatus = 'pending_invoice';
            if (in_array($gatePass->status, ['cancelled', 'rejected'], true)) {
                $invoiceStatus = 'not_applicable';
            } elseif ($invoiced > 0 && ($accepted <= 0 || $invoiced + 0.000001 >= $accepted)) {
                $invoiceStatus = 'completed_invoice';
            } elseif ($invoiced > 0) {
                $invoiceStatus = 'partial_invoice_received';
            }

            $gatePass->setAttribute(
                'po_remaining_quantity',
                $gatePass->purchase_order_id ? (float) ($remainingByOrder[$gatePass->purchase_order_id] ?? 0) : null
            );
            $gatePass->setAttribute('invoiced_quantity', $invoiced);
            $gatePass->setAttribute('invoice_status', $invoiceStatus);
            $gatePass->setAttribute('can_invoice', ! $gatePass->purchase_order_id || (bool) ($invoiceableByGatePass[$gatePass->id] ?? false));
            $gatePass->setAttribute('can_edit', $canDelete);
            $gatePass->setAttribute('can_delete', $canDelete);

            return $gatePass;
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

    public function store(Request $request)
    {
        $this->permit($request, 'gate_passes_create');
        if (is_string($request->items)) {
            $request->merge(['items' => json_decode($request->items, true)]);
        }
        $data = $request->validate([
            'receipt_type' => ['required', Rule::in(['purchase_order', 'direct'])],
            'purchase_order_id' => 'nullable|required_if:receipt_type,purchase_order|integer|exists:purchase_orders,id',
            'provider_id' => 'nullable|required_if:receipt_type,direct|integer|exists:providers,id',
            'warehouse_id' => 'nullable|required_if:receipt_type,direct|integer|exists:warehouses,id',
            'supplier_gate_pass_number' => 'nullable|string|max:100',
            'delivered_at' => 'required|date', 'bilty_number' => 'nullable|string|max:100', 'vehicle_number' => 'nullable|string|max:80',
            'driver_name' => 'nullable|string|max:150', 'driver_phone' => 'nullable|string|max:80', 'notes' => 'nullable|string|max:5000',
            'submit_for_verification' => 'nullable|boolean', 'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
            'items' => 'required|array|min:1', 'items.*.purchase_order_item_id' => 'nullable|required_if:receipt_type,purchase_order|integer',
            'items.*.product_id' => 'nullable|required_if:receipt_type,direct|integer|exists:products,id',
            'items.*.product_variant_id' => 'nullable|integer|exists:product_variants,id',
            'items.*.unit_id' => 'nullable|integer|exists:units,id', 'items.*.unit_cost' => 'nullable|numeric|min:0|decimal:0,6',
            'items.*.delivered_quantity' => 'required|integer|gt:0', 'items.*.accepted_quantity' => 'required|integer|min:0',
            'items.*.rejected_quantity' => 'nullable|numeric|min:0|decimal:0,6', 'items.*.short_quantity' => 'nullable|numeric|min:0|decimal:0,6',
            'items.*.over_delivery_reason' => 'nullable|string|max:2000', 'items.*.notes' => 'nullable|string|max:1000',
        ]);
        $this->ensureUniqueItems($data['items'], $data['receipt_type']);
        $order = ! empty($data['purchase_order_id']) ? PurchaseOrder::findOrFail($data['purchase_order_id']) : null;
        $gatePass = $this->service->create($order, $data, $request->user('api'));
        if ($request->hasFile('attachment')) {
            $this->storeAttachment($request, $gatePass);
            $this->audit->record($gatePass, 'attachment_uploaded', [], ['attachment_name' => $gatePass->attachment_name, 'attachment_mime' => $gatePass->attachment_mime], null, $gatePass->purchase_order_id);
        }

        return response()->json(['gate_pass' => $gatePass->fresh(['items.purchaseOrderItem', 'purchaseOrder', 'provider', 'warehouse'])], 201);
    }

    public function metadata(Request $request)
    {
        $this->permit($request, 'gate_passes_create');
        $warehouses = Warehouse::whereNull('deleted_at');
        $purchaseOrders = PurchaseOrder::with(['provider:id,name', 'warehouse:id,name'])
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->whereHas('items', function ($items) {
                $items->whereRaw("purchase_order_items.ordered_quantity > COALESCE((SELECT SUM(gate_pass_items.accepted_quantity) FROM gate_pass_items INNER JOIN gate_passes ON gate_passes.id = gate_pass_items.gate_pass_id WHERE gate_pass_items.purchase_order_item_id = purchase_order_items.id AND gate_passes.status IN ('accepted', 'partially_accepted')), 0)");
            });
        if (! $request->user('api')->is_all_warehouses && ! $request->user('api')->isSuperAdmin()) {
            $warehouseIds = UserWarehouse::where('user_id', $request->user('api')->id)->pluck('warehouse_id');
            $warehouses->whereIn('id', $warehouseIds);
            $purchaseOrders->whereIn('warehouse_id', $warehouseIds);
        }

        $selectedOrder = null;
        $selectedProgress = null;
        if ($request->filled('purchase_order_id')) {
            $selectedOrder = (clone $purchaseOrders)->with(['provider', 'warehouse', 'items'])->findOrFail($request->integer('purchase_order_id'));
            $selectedProgress = $this->progress->progress($selectedOrder);
        }

        return response()->json([
            'providers' => Provider::whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
            'warehouses' => $warehouses->orderBy('name')->get(['id', 'name']),
            'purchase_orders' => $purchaseOrders->latest('id')->get(['id', 'number', 'provider_id', 'warehouse_id', 'status']),
            'purchase_order' => $selectedOrder,
            'progress' => $selectedProgress,
        ]);
    }

    public function show(Request $request, GatePass $gatePass)
    {
        $this->permit($request, 'gate_passes_view');
        $this->assertWarehouse($request, $gatePass->warehouse_id);

        $gatePass->load(['purchaseOrder', 'provider', 'warehouse', 'receiver', 'items.purchaseOrderItem', 'supplierInvoices.purchase']);
        $gatePass->setAttribute('can_invoice', $this->gatePassHasInvoiceableQuantity($gatePass));
        $gatePass->setAttribute('can_edit', $request->user('api')->isSuperAdmin());

        return response()->json(['gate_pass' => $gatePass]);
    }

    public function update(Request $request, GatePass $gatePass)
    {
        $user = $request->user('api');
        abort_unless($user && $user->isSuperAdmin(), 403, 'Only the Super Admin can edit Gate Passes.');

        $data = $request->validate([
            'delivered_at' => 'required|date',
            'supplier_gate_pass_number' => 'nullable|string|max:100',
            'bilty_number' => 'nullable|string|max:100',
            'vehicle_number' => 'nullable|string|max:80',
            'driver_name' => 'nullable|string|max:150',
            'driver_phone' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:5000',
            'items' => 'sometimes|required|array|min:1',
            'items.*.id' => 'required|integer|distinct',
            'items.*.delivered_quantity' => 'required|integer|gt:0',
        ]);

        $itemRows = $data['items'] ?? null;
        unset($data['items']);
        $fields = array_keys($data);
        DB::transaction(function () use ($gatePass, $user, $data, $fields, $itemRows) {
            $before = $gatePass->only($fields);
            if ($itemRows !== null) {
                $this->service->updateQuantities($gatePass, $itemRows, $user);
            }
            $gatePass->update($data);
            $after = $gatePass->fresh()->only($fields);
            if ($before !== $after) {
                $this->audit->record(
                    $gatePass,
                    'updated_by_super_admin',
                    $before,
                    $after,
                    'Gate Pass header details updated by Super Admin.',
                    $gatePass->purchase_order_id
                );
            }
        });

        return response()->json(['gate_pass' => $gatePass->fresh(['purchaseOrder', 'provider', 'warehouse', 'items.purchaseOrderItem'])]);
    }

    private function ensureUniqueItems(array $items, string $receiptType): void
    {
        $seen = [];
        foreach ($items as $item) {
            $key = $receiptType === 'purchase_order'
                ? 'po:'.(int) $item['purchase_order_item_id']
                : 'product:'.(int) $item['product_id'].':'.(int) ($item['product_variant_id'] ?? 0);

            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    'items' => ['The same product/model can only be added once. Change its receiving quantity on the existing line.'],
                ]);
            }
            $seen[$key] = true;
        }
    }

    private function gatePassHasInvoiceableQuantity(GatePass $gatePass): bool
    {
        if (! $gatePass->purchase_order_id) {
            return true;
        }

        $items = $gatePass->items->where('accepted_quantity', '>', 0);
        if ($items->isEmpty()) {
            return false;
        }

        $poItemIds = $items->pluck('purchase_order_item_id')->filter()->unique()->values();
        if ($poItemIds->isEmpty()) {
            return false;
        }

        $ordered = DB::table('purchase_order_items')->whereIn('id', $poItemIds)->pluck('ordered_quantity', 'id');
        $purchaseInvoiced = DB::table('purchase_details as details')
            ->join('purchases', 'purchases.id', '=', 'details.purchase_id')
            ->whereIn('details.purchase_order_item_id', $poItemIds)
            ->whereNull('purchases.deleted_at')
            ->where('purchases.posting_status', '<>', 'cancelled')
            ->selectRaw('details.purchase_order_item_id, SUM(details.quantity) AS quantity')
            ->groupBy('details.purchase_order_item_id')
            ->pluck('quantity', 'details.purchase_order_item_id');
        $supplierInvoiceInvoiced = DB::table('supplier_invoice_items as invoice_items')
            ->join('supplier_invoices as invoices', 'invoices.id', '=', 'invoice_items.supplier_invoice_id')
            ->join('gate_pass_items as items', 'items.id', '=', 'invoice_items.gate_pass_item_id')
            ->whereIn('items.purchase_order_item_id', $poItemIds)
            ->where('invoices.status', '<>', 'cancelled')
            ->selectRaw('items.purchase_order_item_id, SUM(invoice_items.quantity) AS quantity')
            ->groupBy('items.purchase_order_item_id')
            ->pluck('quantity', 'items.purchase_order_item_id');
        $purchaseGateUsed = DB::table('purchase_gate_pass_items as used_items')
            ->join('purchases', 'purchases.id', '=', 'used_items.purchase_id')
            ->whereIn('used_items.gate_pass_item_id', $items->pluck('id'))
            ->whereNull('purchases.deleted_at')
            ->where('purchases.posting_status', '<>', 'cancelled')
            ->selectRaw('used_items.gate_pass_item_id, SUM(used_items.quantity) AS quantity')
            ->groupBy('used_items.gate_pass_item_id')
            ->pluck('quantity', 'used_items.gate_pass_item_id');

        foreach ($items as $item) {
            $gateRemaining = max(0, (float) $item->accepted_quantity - (float) ($purchaseGateUsed[$item->id] ?? 0));
            $poItemId = $item->purchase_order_item_id;
            $poInvoiceRemaining = max(
                0,
                (float) ($ordered[$poItemId] ?? 0)
                    - (float) ($purchaseInvoiced[$poItemId] ?? 0)
                    - (float) ($supplierInvoiceInvoiced[$poItemId] ?? 0)
            );
            if (min($gateRemaining, $poInvoiceRemaining) > 0) {
                return true;
            }
        }

        return false;
    }
    public function confirm(Request $request, GatePass $gatePass)
    {
        $this->permit($request, 'gate_passes_confirm');

        return response()->json(['gate_pass' => $this->service->confirm($gatePass, $request->user('api'))]);
    }

    public function reject(Request $request, GatePass $gatePass)
    {
        $this->permit($request, 'gate_passes_reject');
        $data = $request->validate(['reason' => 'required|string|max:2000']);

        return response()->json(['gate_pass' => $this->service->reject($gatePass, $request->user('api'), $data['reason'])]);
    }

    public function cancel(Request $request, GatePass $gatePass)
    {
        $this->permit($request, 'gate_passes_reject');
        $data = $request->validate(['reason' => 'required|string|max:2000']);

        return response()->json(['gate_pass' => $this->service->cancel($gatePass, $request->user('api'), $data['reason'])]);
    }

    public function destroy(Request $request, GatePass $gatePass)
    {
        $user = $request->user('api');
        abort_unless($user && $user->isSuperAdmin(), 403, 'Only the Super Admin can delete Gate Passes.');

        // Duplicate Gate Passes may already have posted stock. Reverse that stock
        // first so the Super Admin can safely remove the duplicate record.
        if (DB::table('procurement_stock_movements')
            ->where('gate_pass_id', $gatePass->id)
            ->whereNull('reversed_at')
            ->exists()) {
            $this->service->cancel($gatePass, $user, 'Deleted by Super Admin as a duplicate Gate Pass.');
            $gatePass->refresh();
        }

        $attachmentPath = $gatePass->attachment_path;
        $purchaseOrderId = $gatePass->purchase_order_id;

        DB::transaction(function () use ($gatePass) {
            $gatePass = GatePass::with('items')->lockForUpdate()->findOrFail($gatePass->id);
            $gatePassItemIds = $gatePass->items->pluck('id');

            if ($gatePass->supplierInvoices()->exists()) {
                abort(422, 'This Gate Pass is linked to a supplier invoice and cannot be deleted.');
            }

            $hasPurchase = $gatePass->purchases()->exists()
                || DB::table('purchases')
                    ->whereNull('deleted_at')
                    ->where('gate_pass_id', $gatePass->id)
                    ->exists();
            if ($hasPurchase) {
                abort(422, 'This Gate Pass is linked to a purchase and cannot be deleted.');
            }

            if (DB::table('procurement_stock_movements')->where('gate_pass_id', $gatePass->id)->whereNull('reversed_at')->exists()) {
                abort(422, 'This Gate Pass still has stock that could not be reversed and cannot be deleted.');
            }

            if ($gatePassItemIds->isNotEmpty()
                && DB::table('purchase_gate_pass_items')->whereIn('gate_pass_item_id', $gatePassItemIds)->exists()) {
                abort(422, 'This Gate Pass has quantities linked to a purchase and cannot be deleted.');
            }

            $snapshot = $gatePass->toArray();
            $this->audit->record(
                $gatePass,
                'deleted_by_super_admin',
                $snapshot,
                [],
                'Removed from the Gate Pass listing by Super Admin.',
                $gatePass->purchase_order_id
            );
            DB::table('procurement_stock_movements')->where('gate_pass_id', $gatePass->id)->delete();
            $gatePass->items()->delete();
            $gatePass->delete();
        });

        if ($attachmentPath) {
            Storage::disk('local')->delete($attachmentPath);
        }
        if ($purchaseOrderId) {
            $this->progress->refreshStatus(PurchaseOrder::findOrFail($purchaseOrderId));
        }

        return response()->json(['message' => 'Gate Pass deleted successfully.']);
    }

    public function replaceAttachment(Request $request, GatePass $gatePass)
    {
        if (! $request->user('api')->isSuperAdmin()) {
            $this->permit($request, 'gate_passes_upload');
        }
        $this->assertWarehouse($request, $gatePass->warehouse_id);
        $request->validate(['attachment' => 'required|file|mimes:jpg,jpeg,png,pdf|max:10240', 'reason' => 'required|string|max:1000']);
        $old = ['attachment_name' => $gatePass->attachment_name, 'attachment_path' => $gatePass->attachment_path];
        $this->storeAttachment($request, $gatePass);
        $this->audit->record($gatePass, 'attachment_replaced', $old, ['attachment_name' => $gatePass->attachment_name], $request->reason, $gatePass->purchase_order_id);

        return response()->json(['gate_pass' => $gatePass]);
    }

    public function downloadAttachment(Request $request, GatePass $gatePass)
    {
        $this->permit($request, 'gate_passes_view');
        $this->assertWarehouse($request, $gatePass->warehouse_id);
        abort_unless($gatePass->attachment_path && Storage::disk('local')->exists($gatePass->attachment_path), 404);

        return Storage::disk('local')->download($gatePass->attachment_path, $gatePass->attachment_name);
    }

    public function pdf(Request $request, GatePass $gatePass)
    {
        $this->permit($request, 'gate_passes_view');
        $this->assertWarehouse($request, $gatePass->warehouse_id);
        $gatePass->load(['provider', 'warehouse', 'purchaseOrder', 'items.purchaseOrderItem']);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.gate_pass', [
            'gatePass' => $gatePass,
            'setting' => \App\Models\Setting::whereNull('deleted_at')->first(),
        ])->setPaper('a4')->download($gatePass->number.'.pdf');
    }

    private function storeAttachment(Request $request, GatePass $gatePass): void
    {
        if ($gatePass->attachment_path) {
            Storage::disk('local')->delete($gatePass->attachment_path);
        }
        $file = $request->file('attachment');
        $path = $file->store('procurement/gate-passes', 'local');
        $gatePass->update(['attachment_path' => $path, 'attachment_name' => $file->getClientOriginalName(), 'attachment_mime' => $file->getMimeType()]);
    }

    private function permit(Request $request, string $p): void
    {
        abort_unless($request->user('api')->canProcurement($p), 403);
    }

    private function assertWarehouse(Request $request, int $id): void
    {
        $u = $request->user('api');
        if ($u->isSuperAdmin() || $u->is_all_warehouses) {
            return;
        } abort_unless(UserWarehouse::where('user_id', $u->id)->where('warehouse_id', $id)->exists(), 403);
    }

    private function scope($q, Request $request): void
    {
        $u = $request->user('api');
        if (! $u->isSuperAdmin() && ! $u->is_all_warehouses) {
            $q->whereIn('warehouse_id', UserWarehouse::where('user_id', $u->id)->pluck('warehouse_id'));
        }
    }
}
