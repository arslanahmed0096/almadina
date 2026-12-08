<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Product;
use App\Models\product_warehouse;
use App\Models\Sale;
use App\Models\SaleDetail;
use App\Models\SaleExchange;
use App\Models\SaleReturn;
use App\Models\Shipment;
use App\Models\ShipmentItem;
use App\Models\Unit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ShipmentEligibilityService
{
    private const MONEY_SCALE = 2;

    /**
     * Build the server-authoritative item eligibility view used by both shipment UIs.
     */
    public function forSale(Sale $sale): array
    {
        $sale->loadMissing([
            'client',
            'details' => fn ($query) => $query->orderBy('id'),
            'details.product:id,name,code,type,unit_sale_id,points,is_batch_tracked,is_active,deleted_at',
            'details.productVariant:id,name,code,deleted_at',
            'shipments.items',
        ]);

        $shippedItems = $sale->shipments
            ->flatMap(fn ($shipment) => $shipment->items)
            ->keyBy(fn ($item) => (int) $item->sale_detail_id);
        $shippedIds = $shippedItems->filter(function ($item) use ($sale) {
            $detail = $sale->details->firstWhere('id', $item->sale_detail_id);
            return (float) ($item->quantity ?? optional($detail)->quantity ?? 0) > 0;
        })->keys()->map(fn ($id) => (int) $id)->values();

        // Before shipment_items existed, a shipped/delivered header represented every
        // line. The migration backfills these rows, and this fallback protects databases
        // where the legacy data was added during a rolling deployment.
        if ($shippedIds->isEmpty() && $sale->shipments->contains(
            fn ($shipment) => in_array($shipment->status, ['shipped', 'delivered'], true)
        )) {
            $shippedIds = $sale->details->pluck('id')->map(fn ($id) => (int) $id);
        }

        // Money paid against a sale follows the items that were physically shipped
        // first. The remaining paid pool can fund any one unshipped item; it is not
        // permanently tied to the earliest sale-detail row.
        $allocations = $this->allocateSalePayments($sale, $shippedIds->all());
        $lineSplits = $this->splitLineTotalsCents($sale, $shippedItems);
        $availableStockByDetail = $this->availableQuantitiesForSale($sale);

        $saleTotalCents = max(0, $this->toCents($sale->GrandTotal));
        $exchangeCreditCents = $this->exchangeCreditCentsForSale($sale);
        $salePaidCents = min($saleTotalCents, max(0, $this->toCents($sale->paid_amount)) + $exchangeCreditCents);
        $saleBalanceCents = max(0, $saleTotalCents - $salePaidCents);
        $totalShippedGoodsCents = array_sum(array_column($lineSplits, 'shipped'));
        $shippedCashUsedCents = min($totalShippedGoodsCents, $salePaidCents);
        $availablePaidCents = max(0, $salePaidCents - $shippedCashUsedCents);
        $shippedUnpaidCents = min($saleBalanceCents, max(0, $totalShippedGoodsCents - $shippedCashUsedCents));
        $remainingSaleBalanceCents = max(0, $saleBalanceCents - $shippedUnpaidCents);

        $credit = $this->calculateCustomerAvailableCredit($sale->client, $sale);
        $overdueInvoices = app(CustomerCreditService::class)->overdueInvoices($sale->client);
        $saleIsShippable = ! $sale->deleted_at
            && ! in_array($sale->statut, ['cancelled', 'canceled'], true)
            && ! SaleReturn::where('sale_id', $sale->id)->whereNull('deleted_at')->exists();
        $items = [];
        foreach ($sale->details as $detail) {
            $allocation = $allocations[(int) $detail->id];
            $shippedItem = $shippedItems->get((int) $detail->id);
            $orderedQuantity = (float) $detail->quantity;
            $shippedQuantity = min($orderedQuantity, (float) ($shippedItem->quantity ?? ($shippedItem ? $orderedQuantity : 0)));
            $remainingQuantity = max(0, $orderedQuantity - $shippedQuantity);
            $isShipped = $remainingQuantity <= 0.000001;
            if (! $isShipped) {
                // Keep each product at its actual invoice line total without distributing
                // order-level discounts across items, while capping outstanding at the
                // remaining unpaid invoice balance.
                $itemTotalCents = $lineSplits[(int) $detail->id]['remaining'] ?? 0;
                $uncoveredCents = max(0, $itemTotalCents - $availablePaidCents);
                $itemOutstandingCents = min($uncoveredCents, $remainingSaleBalanceCents);
                $itemPaidCents = max(0, $itemTotalCents - $itemOutstandingCents);
                $allocation['item_total'] = $this->fromCents($itemTotalCents);
                $allocation['paid_amount'] = $this->fromCents($itemPaidCents);
                $allocation['outstanding_amount'] = $this->fromCents($itemOutstandingCents);
            } else {
                $allocation['item_total'] = 0.0;
            }
            $eligibility = $this->evaluateItemEligibility(
                $allocation['outstanding_amount'],
                $credit['available_credit'],
                $credit['unlimited']
            );
            if ((float) $allocation['outstanding_amount'] > 0.009 && $overdueInvoices->isNotEmpty()) {
                $overdue = $overdueInvoices->first();
                $eligibility = [
                    'eligible' => false,
                    'eligibility_type' => 'overdue_credit_invoice',
                    'eligibility_message' => 'Cannot be shipped — Customer has overdue invoice '.$overdue['invoice_reference'].'. Outstanding amount: '.$this->money($overdue['outstanding_amount']).'. Due date: '.$overdue['credit_due_date'].'.',
                    'additional_required' => 0.0,
                ];
            }
            if (! $saleIsShippable) {
                $eligibility = [
                    'eligible' => false,
                    'eligibility_type' => 'sale_not_shippable',
                    'eligibility_message' => 'Cannot be shipped — This sale is cancelled, returned, deleted, or otherwise unavailable.',
                    'additional_required' => 0.0,
                ];
            }

            $product = $detail->product;
            $variant = $detail->productVariant;
            if (! $product || $product->deleted_at || ! $product->is_active || ($variant && $variant->deleted_at)) {
                $eligibility = [
                    'eligible' => false,
                    'eligibility_type' => 'product_not_shippable',
                    'eligibility_message' => 'Cannot be shipped — This product is archived, deleted, or inactive.',
                    'additional_required' => 0.0,
                ];
            }
            $stockInfo = $availableStockByDetail[(int) $detail->id] ?? ['available_quantity' => null, 'unit_name' => ''];
            if (
                ! $isShipped
                && $sale->statut !== 'completed'
                && $stockInfo['available_quantity'] !== null
                && $stockInfo['available_quantity'] + 0.000001 < min(1.0, $remainingQuantity)
            ) {
                $unitSuffix = $stockInfo['unit_name'] ? ' '.$stockInfo['unit_name'] : '';
                $availFormatted = abs($stockInfo['available_quantity'] - round($stockInfo['available_quantity'])) < 0.0001
                    ? (string) (int) round($stockInfo['available_quantity'])
                    : rtrim(rtrim(number_format($stockInfo['available_quantity'], 2, '.', ''), '0'), '.');
                $eligibility = [
                    'eligible' => false,
                    'eligibility_type' => 'insufficient_stock',
                    'eligibility_message' => 'Cannot be shipped — Out of stock in this warehouse (Available: '.$availFormatted.$unitSuffix.').',
                    'additional_required' => 0.0,
                ];
            }
            $items[] = array_merge($allocation, $eligibility, [
                'sale_detail_id' => (int) $detail->id,
                'product_name' => trim(($product->name ?? 'Deleted product').($variant ? ' - '.$variant->name : '')),
                'product_code' => (string) ($variant->code ?? $product->code ?? ''),
                'quantity' => $remainingQuantity,
                'ordered_quantity' => $orderedQuantity,
                'shipped_quantity' => $shippedQuantity,
                'remaining_quantity' => $remainingQuantity,
                'available_quantity' => $stockInfo['available_quantity'],
                'unit_name' => $stockInfo['unit_name'],
                'is_shipped' => $isShipped,
                'shipped_at' => $this->shippedAt($sale, (int) $detail->id),
                'delivery_method' => $isShipped
                    ? (string) (optional($shippedItem)->delivery_method ?: 'self_delivery')
                    : null,
                'driver_name' => $isShipped
                    ? (string) (optional($shippedItem)->driver_name ?: '')
                    : null,
                'available_credit' => $credit['available_credit'],
            ]);
        }

        $unshipped = array_values(array_filter($items, fn ($item) => $item['remaining_quantity'] > 0.000001));
        $deliveredPaidRemaining = $salePaidCents;
        $deliveredBalanceRemaining = $saleBalanceCents;
        $delivered = [];
        foreach ($items as $item) {
            if ($item['shipped_quantity'] <= 0.000001) {
                continue;
            }
            $detailId = (int) $item['sale_detail_id'];
            $dTotalCents = $lineSplits[$detailId]['shipped'] ?? 0;
            $dCashCents = min($dTotalCents, $deliveredPaidRemaining);
            $deliveredPaidRemaining -= $dCashCents;
            $dUncoveredCents = max(0, $dTotalCents - $dCashCents);
            $dOutstandingCents = min($dUncoveredCents, $deliveredBalanceRemaining);
            $deliveredBalanceRemaining -= $dOutstandingCents;
            $dPaidCents = max(0, $dTotalCents - $dOutstandingCents);

            $copy = $item;
            $copy['quantity'] = $item['shipped_quantity'];
            $copy['item_total'] = $this->fromCents($dTotalCents);
            $copy['paid_amount'] = $this->fromCents($dPaidCents);
            $copy['outstanding_amount'] = $this->fromCents($dOutstandingCents);
            $delivered[] = $copy;
        }

        return [
            'sale_id' => (int) $sale->id,
            'sale_ref' => (string) $sale->Ref,
            'sale_status' => (string) $sale->statut,
            'sale_total' => $this->fromCents($saleTotalCents),
            'sale_discount' => $this->fromCents(max(0, $this->toCents($sale->discount ?? 0))),
            'sale_paid_amount' => $this->fromCents($salePaidCents),
            'sale_balance' => $this->fromCents($saleBalanceCents),
            'remaining_sale_balance' => $this->fromCents($remainingSaleBalanceCents),
            'shipment_status' => (string) ($sale->shipping_status ?: 'ordered'),
            'customer' => [
                'id' => (int) $sale->client_id,
                'name' => (string) ($sale->client->name ?? ''),
                'phone' => (string) ($sale->client->phone ?? $sale->client->mobile ?? ''),
            ],
            'credit' => $credit,
            'available_paid_amount' => $this->fromCents($availablePaidCents),
            // Keep every sale line available to edit-shipment screens so previously
            // shipped lines remain visible and can be distinguished from remaining
            // lines. `items` retains the existing unshipped-only API contract.
            'all_items' => $items,
            'items' => $unshipped,
            'delivered_items' => $delivered,
            'shipped_count' => count($delivered),
            'unshipped_count' => count($unshipped),
            'total_count' => count($items),
            'shipped_quantity_total' => array_sum(array_column($items, 'shipped_quantity')),
            'remaining_quantity_total' => array_sum(array_column($items, 'remaining_quantity')),
        ];
    }

    /**
     * Allocate the sale-level paid amount to priority details first, then FIFO by stable
     * sale-detail ID. Each line keeps its own invoice line total (order-level discounts
     * are never divided across individual products), while total outstanding across the
     * sale is capped at the net unpaid invoice balance (GrandTotal - paid_amount).
     */
    public function allocateSalePayments(Sale $sale, array $priorityDetailIds = []): array
    {
        $details = $sale->relationLoaded('details')
            ? $sale->details->sortBy('id')->values()
            : $sale->details()->orderBy('id')->get();

        $itemTotals = [];
        foreach ($details as $detail) {
            $itemTotals[(int) $detail->id] = max(0, $this->toCents($detail->total));
        }

        $detailIds = $details->pluck('id')->map(fn ($id) => (int) $id);
        $priorityIds = collect($priorityDetailIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $detailIds->contains($id))
            ->unique()
            ->values();
        $allocationOrder = $priorityIds
            ->concat($detailIds->reject(fn ($id) => $priorityIds->contains($id)))
            ->values();

        $saleTotalCents = max(0, $this->toCents($sale->GrandTotal));
        $paidRemaining = max(0, $this->toCents($sale->paid_amount));
        $balanceRemaining = max(0, $saleTotalCents - $paidRemaining);
        $result = [];

        foreach ($allocationOrder as $detailId) {
            $itemTotal = $itemTotals[$detailId] ?? 0;
            $cashApplied = min($itemTotal, $paidRemaining);
            $paidRemaining -= $cashApplied;
            $uncovered = max(0, $itemTotal - $cashApplied);
            $outstanding = min($uncovered, $balanceRemaining);
            $balanceRemaining -= $outstanding;
            $settled = max(0, $itemTotal - $outstanding);

            $result[$detailId] = [
                'item_total' => $this->fromCents($itemTotal),
                'paid_amount' => $this->fromCents($settled),
                'outstanding_amount' => $this->fromCents($outstanding),
            ];
        }

        return $result;
    }

    /** @return array{eligible: bool, eligibility_type: string, eligibility_message: string, additional_required: float} */
    public function evaluateItemEligibility(float $outstanding, ?float $availableCredit, bool $unlimited = false): array
    {
        $outstandingCents = max(0, $this->toCents($outstanding));
        $availableCents = $unlimited ? PHP_INT_MAX : max(0, $this->toCents($availableCredit ?? 0));

        if ($outstandingCents === 0) {
            return [
                'eligible' => true,
                'eligibility_type' => 'paid',
                'eligibility_message' => 'Eligible for shipment — This item is fully paid.',
                'additional_required' => 0.0,
            ];
        }

        if ($unlimited || $availableCents >= $outstandingCents) {
            return [
                'eligible' => true,
                'eligibility_type' => 'credit',
                'eligibility_message' => 'Eligible for shipment — The outstanding amount is within the customer’s available credit.',
                'additional_required' => 0.0,
            ];
        }

        return [
            'eligible' => false,
            'eligibility_type' => 'insufficient_credit',
            'eligibility_message' => 'Cannot be shipped — The item is unpaid and the customer does not have sufficient available credit.',
            'additional_required' => $this->fromCents($outstandingCents - $availableCents),
        ];
    }

    /**
     * Existing credit usage is the same net-balance definition used by ClientController,
     * plus unpaid portions of lines already shipped from sales that are still Ordered.
     */
    public function calculateCustomerAvailableCredit(?Client $client, ?Sale $currentSale = null): array
    {
        if (! $client) {
            return [
                'credit_limit' => 0.0,
                'current_usage' => 0.0,
                'available_credit' => 0.0,
                'unlimited' => false,
            ];
        }

        return app(CustomerCreditService::class)->availableCredit($client, $currentSale);
    }

    /**
     * Validate and ship selected lines atomically. All eligibility values are recomputed
     * after locking the sale, client, details, shipment rows, and item markers.
     */
    public function shipSelectedItems(Sale $sale, array $saleDetailIds, array $attributes, int $userId): array
    {
        $selectedIds = collect($saleDetailIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $requestedQuantities = collect($attributes['quantities'] ?? [])->mapWithKeys(
            fn ($quantity, $detailId) => [(int) $detailId => (float) $quantity]
        );
        if ($selectedIds->isEmpty()) {
            throw ValidationException::withMessages([
                'sale_detail_ids' => ['Select at least one eligible, unshipped item.'],
            ]);
        }

        $result = DB::transaction(function () use ($sale, $selectedIds, $requestedQuantities, $attributes, $userId) {
            $lockedSale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $client = Client::whereKey($lockedSale->client_id)->lockForUpdate()->firstOrFail();

            if ($lockedSale->deleted_at || in_array($lockedSale->statut, ['cancelled', 'canceled'], true)) {
                throw ValidationException::withMessages(['sale_id' => ['This sale is not eligible for shipment.']]);
            }
            if (SaleReturn::where('sale_id', $lockedSale->id)->whereNull('deleted_at')->exists()) {
                throw ValidationException::withMessages(['sale_id' => ['A returned sale cannot be shipped.']]);
            }

            $details = SaleDetail::with(['product', 'productVariant'])
                ->where('sale_id', $lockedSale->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $lockedSale->setRelation('details', $details);
            $lockedSale->setRelation('client', $client);

            $selectedDetails = $details->whereIn('id', $selectedIds);
            if ($selectedDetails->count() !== $selectedIds->count()) {
                throw ValidationException::withMessages([
                    'sale_detail_ids' => ['One or more selected items do not belong to this sale.'],
                ]);
            }

            $existingShipmentItems = ShipmentItem::whereIn('sale_detail_id', $details->pluck('id'))
                ->lockForUpdate()
                ->get();
            $existingByDetail = $existingShipmentItems->keyBy(fn ($item) => (int) $item->sale_detail_id);
            $pickedQuantities = [];
            foreach ($selectedDetails as $detail) {
                $existing = $existingByDetail->get((int) $detail->id);
                $alreadyShipped = (float) ($existing->quantity ?? ($existing ? $detail->quantity : 0));
                $remaining = max(0, (float) $detail->quantity - $alreadyShipped);
                if ($remaining <= 0.000001) {
                    throw ValidationException::withMessages([
                        'sale_detail_ids' => ['One or more selected items have already been shipped. Refresh and try again.'],
                    ]);
                }
                $picked = $requestedQuantities->has((int) $detail->id)
                    ? (float) $requestedQuantities->get((int) $detail->id)
                    : $remaining;
                if ($picked <= 0 || $picked > $remaining + 0.000001) {
                    throw ValidationException::withMessages([
                        'quantities.'.$detail->id => ['Pick quantity must be greater than zero and cannot exceed the remaining quantity.'],
                    ]);
                }
                $pickedQuantities[(int) $detail->id] = $picked;
            }

            $lineSplits = $this->splitLineTotalsCents($lockedSale, $existingByDetail);
            $saleTotalCents = max(0, $this->toCents($lockedSale->GrandTotal));
            $salePaidCents = max(0, $this->toCents($lockedSale->paid_amount));
            $saleBalanceCents = max(0, $saleTotalCents - $salePaidCents);
            $totalShippedGoodsCents = array_sum(array_column($lineSplits, 'shipped'));
            $shippedCashUsedCents = min($totalShippedGoodsCents, $salePaidCents);
            $availablePaidCents = max(0, $salePaidCents - $shippedCashUsedCents);
            $shippedUnpaidCents = min($saleBalanceCents, max(0, $totalShippedGoodsCents - $shippedCashUsedCents));
            $remainingSaleBalanceCents = max(0, $saleBalanceCents - $shippedUnpaidCents);
            $credit = $this->calculateCustomerAvailableCredit($client, $lockedSale);
            $overdueInvoices = app(CustomerCreditService::class)->overdueInvoices($client);
            $creditRequiredCents = 0;
            $selectedOutstanding = [];
            $pickedFinancials = [];
            foreach ($selectedDetails as $detail) {
                if (! $detail->product || $detail->product->deleted_at || ! $detail->product->is_active
                    || ($detail->productVariant && $detail->productVariant->deleted_at)) {
                    throw ValidationException::withMessages([
                        'sale_detail_ids' => ['A selected product is archived, deleted, or inactive and cannot be shipped.'],
                    ]);
                }
                $detailId = (int) $detail->id;
                $existing = $existingByDetail->get($detailId);
                $alreadyShipped = (float) ($existing->quantity ?? ($existing ? $detail->quantity : 0));
                $remaining = max(0.0, (float) $detail->quantity - $alreadyShipped);
                $picked = $pickedQuantities[$detailId];
                $remainingTotalCents = $lineSplits[$detailId]['remaining'] ?? 0;

                if ($picked + 0.000001 >= $remaining) {
                    $pickedTotalCents = $remainingTotalCents;
                } else {
                    $pickedTotalCents = $remaining > 0
                        ? (int) round($remainingTotalCents * ($picked / $remaining), 0, PHP_ROUND_HALF_UP)
                        : 0;
                }
                $cashAppliedCents = min($pickedTotalCents, $availablePaidCents);
                $availablePaidCents -= $cashAppliedCents;
                $uncoveredCents = max(0, $pickedTotalCents - $cashAppliedCents);
                $pickedOutstandingCents = min($uncoveredCents, $remainingSaleBalanceCents);
                $remainingSaleBalanceCents -= $pickedOutstandingCents;
                $pickedPaidCents = max(0, $pickedTotalCents - $pickedOutstandingCents);

                $pickedFinancials[$detailId] = [
                    'item_total' => $this->fromCents($pickedTotalCents),
                    'paid_amount' => $this->fromCents($pickedPaidCents),
                    'outstanding_amount' => $this->fromCents($pickedOutstandingCents),
                ];

                $outstanding = $pickedFinancials[$detailId]['outstanding_amount'];
                $selectedOutstanding[] = $outstanding;
                if ((float) $outstanding > 0.009 && $overdueInvoices->isNotEmpty()) {
                    $overdue = $overdueInvoices->first();
                    throw ValidationException::withMessages([
                        'sale_detail_ids' => ['Shipment blocked because this customer has an overdue credit invoice: '.$overdue['invoice_reference'].'. Outstanding amount: PKR '.$this->money($overdue['outstanding_amount']).'. Due date: '.$overdue['credit_due_date'].'.'],
                    ]);
                }
                $evaluation = $this->evaluateItemEligibility($outstanding, $credit['available_credit'], $credit['unlimited']);
                if (! $evaluation['eligible']) {
                    throw ValidationException::withMessages([
                        'sale_detail_ids' => [$evaluation['eligibility_message']],
                    ]);
                }
                $creditRequiredCents += $pickedOutstandingCents;
            }

            if (! $this->selectionFitsAvailableCredit($selectedOutstanding, $credit['available_credit'], $credit['unlimited'])) {
                $difference = $this->fromCents($creditRequiredCents - $this->toCents($credit['available_credit']));
                throw ValidationException::withMessages([
                    'sale_detail_ids' => ['The selected items exceed the customer’s available credit by '.$this->money($difference).'.'],
                ]);
            }

            $shipment = Shipment::where('sale_id', $lockedSale->id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();
            if (! $shipment) {
                $shipment = new Shipment;
                $shipment->sale_id = $lockedSale->id;
                $shipment->user_id = $userId;
                $shipment->Ref = $attributes['Ref'] ?? $this->nextShipmentReference();
            }
            $shipment->delivered_to = $attributes['delivered_to'] ?? $shipment->delivered_to;
            $shipment->shipping_address = $attributes['shipping_address'] ?? $shipment->shipping_address;
            $shipment->shipping_details = $attributes['shipping_details'] ?? $shipment->shipping_details;
            $shipment->delivery_method = $attributes['delivery_method'] ?? ($shipment->delivery_method ?: 'self_delivery');
            $shipment->driver_name = $shipment->delivery_method === 'almadina_driver'
                ? ($attributes['driver_name'] ?? $shipment->driver_name)
                : null;
            $shipment->status = 'ordered';
            $shipment->save();

            $inventoryWasAlreadyConsumed = $lockedSale->statut === 'completed';
            foreach ($selectedDetails as $detail) {
                $detailId = (int) $detail->id;
                $pickedQuantity = $pickedQuantities[$detailId];
                $existingItem = $existingByDetail->get($detailId);
                $pickedTotal = $pickedFinancials[$detailId]['item_total'];
                $pickedPaid = $pickedFinancials[$detailId]['paid_amount'];
                $pickedOutstanding = $pickedFinancials[$detailId]['outstanding_amount'];
                $previousShippedTotal = $this->fromCents($lineSplits[$detailId]['shipped'] ?? 0);
                $newCumulativeTotal = round($previousShippedTotal + $pickedTotal, 2);
                $previousOutstanding = round((float) ($existingItem->outstanding_amount ?? 0), 2);
                $newCumulativeOutstanding = round(min($newCumulativeTotal, $previousOutstanding + $pickedOutstanding), 2);
                $newCumulativePaid = round(max(0, $newCumulativeTotal - $newCumulativeOutstanding), 2);
                ShipmentItem::updateOrCreate(['sale_detail_id' => $detail->id], [
                    'shipment_id' => $shipment->id,
                    'quantity' => (float) ($existingItem->quantity ?? 0) + $pickedQuantity,
                    'shipped_by' => $userId,
                    'delivery_method' => $attributes['delivery_method'] ?? 'self_delivery',
                    'driver_name' => ($attributes['delivery_method'] ?? 'self_delivery') === 'almadina_driver'
                        ? ($attributes['driver_name'] ?? null)
                        : null,
                    'item_total' => $newCumulativeTotal,
                    'paid_amount' => $newCumulativePaid,
                    'outstanding_amount' => $newCumulativeOutstanding,
                    'credit_amount' => $newCumulativeOutstanding,
                    'shipped_at' => now(),
                ]);

                if (! $inventoryWasAlreadyConsumed) {
                    $this->consumeInventory($lockedSale, $detail, $pickedQuantity);
                }
            }

            $shippedCount = (float) ShipmentItem::whereIn('sale_detail_id', $details->pluck('id'))->sum('quantity');
            $totalCount = (float) $details->sum('quantity');
            $allShipped = $totalCount > 0 && $shippedCount + 0.000001 >= $totalCount;
            $shipment->status = $allShipped ? 'shipped' : 'ordered';
            $shipment->save();

            if ($allShipped) {
                $lockedSale->statut = 'completed';
                $lockedSale->shipping_status = 'shipped';
                $this->awardPendingLoyaltyPoints($lockedSale, $client, $details);
            } elseif (! $inventoryWasAlreadyConsumed) {
                $lockedSale->statut = 'ordered';
                $lockedSale->shipping_status = 'ordered';
            }
            if ($creditRequiredCents > 0 && ! $lockedSale->credit_due_date) {
                app(CustomerCreditService::class)->applySnapshot($lockedSale);
            }
            $lockedSale->save();

            $receiptMeta = $this->receiptMetadata($lockedSale);

            return [
                'sale' => $lockedSale->fresh(),
                'shipment' => $shipment->fresh(),
                'all_shipped' => $allShipped,
                'shipped_count' => $shippedCount,
                'total_count' => $totalCount,
                'receipt' => [
                    'sale_ref' => (string) $lockedSale->Ref,
                    'shipment_ref' => (string) $shipment->Ref,
                    'branch_name' => $receiptMeta['branch_name'],
                    'salesman_name' => $receiptMeta['salesman_name'],
                    'customer_name' => (string) ($client->name ?? ''),
                    'customer_mobile' => (string) ($client->phone ?? $client->mobile ?? ''),
                    'items' => $selectedDetails->map(function ($detail) use ($pickedQuantities, $existingByDetail) {
                        $picked = $pickedQuantities[(int) $detail->id];
                        $previous = (float) (optional($existingByDetail->get((int) $detail->id))->quantity ?? 0);
                        return [
                            'product_name' => trim(($detail->product->name ?? '').($detail->productVariant ? ' - '.$detail->productVariant->name : '')),
                            'picked_quantity' => $picked,
                            'remaining_quantity' => max(0, (float) $detail->quantity - $previous - $picked),
                        ];
                    })->values()->all(),
                ],
            ];
        }, 10);

        if ($result['all_shipped']) {
            try {
                app(CommissionService::class)->calculateForSale($result['sale']);
            } catch (\Throwable $e) {
                report($e);
            }

            if (class_exists(\App\Jobs\SyncSaleToQuickBooks::class)) {
                $realm = $result['sale']->quickbooks_realm_id ?: env('QUICKBOOKS_REALM_ID');
                \App\Jobs\SyncSaleToQuickBooks::dispatch($result['sale']->id, $realm)->afterCommit();
            }
        }

        return $result;
    }

    public function determineSaleShipmentStatus(int $shippedCount, int $totalCount): string
    {
        return $totalCount > 0 && $shippedCount >= $totalCount ? 'completed' : 'ordered';
    }

    public function selectionFitsAvailableCredit(array $outstandingAmounts, ?float $availableCredit, bool $unlimited = false): bool
    {
        if ($unlimited) {
            return true;
        }

        $required = array_sum(array_map(fn ($amount) => max(0, $this->toCents($amount)), $outstandingAmounts));

        return $required <= max(0, $this->toCents($availableCredit ?? 0));
    }

    private function calculateOrderedShipmentCreditUsage(int $clientId): float
    {
        if (! Schema::hasTable('shipment_items')) {
            return 0.0;
        }

        $saleIds = DB::table('shipment_items')
            ->join('shipments', 'shipments.id', '=', 'shipment_items.shipment_id')
            ->join('sales', 'sales.id', '=', 'shipments.sale_id')
            ->whereNull('shipments.deleted_at')
            ->whereNull('sales.deleted_at')
            ->where('sales.client_id', $clientId)
            ->whereNotIn('sales.statut', ['completed', 'cancelled', 'canceled'])
            ->distinct()
            ->pluck('sales.id');

        $reservedCents = 0;
        foreach ($saleIds as $saleId) {
            $orderedSale = Sale::with(['details' => fn ($query) => $query->orderBy('id')])->find($saleId);
            if (! $orderedSale) {
                continue;
            }
            $shippedIds = DB::table('shipment_items')
                ->join('shipments', 'shipments.id', '=', 'shipment_items.shipment_id')
                ->where('shipments.sale_id', $saleId)
                ->whereNull('shipments.deleted_at')
                ->pluck('shipment_items.sale_detail_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $allocations = $this->allocateSalePayments($orderedSale, $shippedIds);
            foreach ($shippedIds as $detailId) {
                if (isset($allocations[$detailId])) {
                    $reservedCents += $this->toCents($allocations[$detailId]['outstanding_amount']);
                }
            }
        }

        return $this->fromCents($reservedCents);
    }

    /**
     * Split each sale line's actual invoice total into already-shipped and remaining
     * amounts in cents without distributing order-level discounts onto product prices.
     *
     * @return array<int, array{full: int, shipped: int, remaining: int}>
     */
    private function splitLineTotalsCents(Sale $sale, Collection $shippedItems): array
    {
        $result = [];
        foreach ($sale->details as $detail) {
            $detailId = (int) $detail->id;
            $fullLineCents = max(0, $this->toCents($detail->total));
            $orderedQuantity = (float) $detail->quantity;
            $shippedItem = $shippedItems->get($detailId);
            $shippedQuantity = min($orderedQuantity, (float) ($shippedItem->quantity ?? ($shippedItem ? $orderedQuantity : 0)));
            $remainingQuantity = max(0.0, $orderedQuantity - $shippedQuantity);

            if ($shippedQuantity <= 0.000001 || $orderedQuantity <= 0.000001) {
                $shippedCents = 0;
                $remainingCents = $fullLineCents;
            } elseif ($remainingQuantity <= 0.000001) {
                $shippedCents = $fullLineCents;
                $remainingCents = 0;
            } else {
                $shippedCents = (int) round($fullLineCents * ($shippedQuantity / $orderedQuantity), 0, PHP_ROUND_HALF_UP);
                $remainingCents = max(0, $fullLineCents - $shippedCents);
            }

            $result[$detailId] = [
                'full' => $fullLineCents,
                'shipped' => $shippedCents,
                'remaining' => $remainingCents,
            ];
        }

        return $result;
    }

    /**
     * Load current available warehouse stock for every sale line in the sale's warehouse.
     *
     * @return array<int, array{available_quantity: ?float, unit_name: string}>
     */
    private function availableQuantitiesForSale(Sale $sale): array
    {
        if (! Schema::hasTable('product_warehouse') || ! $sale->warehouse_id) {
            return [];
        }

        $productIds = $sale->details->pluck('product_id')->filter()->unique()->values();
        if ($productIds->isEmpty()) {
            return [];
        }

        $stockMap = product_warehouse::whereNull('deleted_at')
            ->where('warehouse_id', $sale->warehouse_id)
            ->whereIn('product_id', $productIds)
            ->get(['product_id', 'product_variant_id', 'qte'])
            ->keyBy(fn ($row) => ((int) $row->product_id).':'.($row->product_variant_id ? (int) $row->product_variant_id : 'null'));

        $unitIds = $sale->details
            ->map(fn ($d) => $d->sale_unit_id ?: optional($d->product)->unit_sale_id)
            ->filter()
            ->unique()
            ->values();
        $units = Schema::hasTable('units') && $unitIds->isNotEmpty()
            ? Unit::whereIn('id', $unitIds)->get(['id', 'ShortName', 'operator', 'operator_value'])->keyBy('id')
            : collect();

        $result = [];
        foreach ($sale->details as $detail) {
            $product = $detail->product;
            if ($product && $product->type === 'is_service') {
                $result[(int) $detail->id] = [
                    'available_quantity' => null,
                    'unit_name' => '',
                ];
                continue;
            }

            $key = ((int) $detail->product_id).':'.($detail->product_variant_id ? (int) $detail->product_variant_id : 'null');
            $baseQte = (float) (optional($stockMap->get($key))->qte ?? 0);

            $unitId = $detail->sale_unit_id ?: optional($product)->unit_sale_id;
            $unit = $unitId ? $units->get($unitId) : null;
            $available = $baseQte;
            if ($unit && (float) $unit->operator_value > 0) {
                $available = $unit->operator === '/'
                    ? $baseQte * (float) $unit->operator_value
                    : $baseQte / (float) $unit->operator_value;
            }

            $result[(int) $detail->id] = [
                'available_quantity' => round($available, 2),
                'unit_name' => (string) (optional($unit)->ShortName ?? ''),
            ];
        }

        return $result;
    }

    private function reconcileItemTotals(array $rawTotals, int $saleTotal): array
    {
        if (! $rawTotals) {
            return [];
        }
        $rawSum = array_sum($rawTotals);
        if ($rawSum <= 0) {
            return array_fill(0, count($rawTotals), 0);
        }

        $result = [];
        $allocated = 0;
        $last = count($rawTotals) - 1;
        foreach ($rawTotals as $index => $rawTotal) {
            $amount = $index === $last
                ? max($saleTotal - $allocated, 0)
                : (int) round($saleTotal * ($rawTotal / $rawSum), 0, PHP_ROUND_HALF_UP);
            $amount = min($amount, max($saleTotal - $allocated, 0));
            $result[] = $amount;
            $allocated += $amount;
        }

        return $result;
    }

    private function consumeInventory(Sale $sale, SaleDetail $detail, float $quantity): void
    {
        $product = $detail->product ?: Product::find($detail->product_id);
        if (! $product || $product->type === 'is_service') {
            return;
        }

        $unitId = $detail->sale_unit_id ?: $product->unit_sale_id;
        $unit = $unitId ? Unit::find($unitId) : null;
        if (! $unit) {
            return;
        }

        $warehouseStock = product_warehouse::whereNull('deleted_at')
            ->where('warehouse_id', $sale->warehouse_id)
            ->where('product_id', $detail->product_id)
            ->when($detail->product_variant_id, fn ($query) => $query->where('product_variant_id', $detail->product_variant_id))
            ->when(! $detail->product_variant_id, fn ($query) => $query->whereNull('product_variant_id'))
            ->lockForUpdate()
            ->first();

        if ($warehouseStock) {
            $baseQuantity = $unit->operator === '/'
                ? $quantity / (float) $unit->operator_value
                : $quantity * (float) $unit->operator_value;
            if ((float) $warehouseStock->qte + 0.000001 < $baseQuantity) {
                $availInUnit = (float) $unit->operator_value > 0
                    ? ($unit->operator === '/' ? (float) $warehouseStock->qte * (float) $unit->operator_value : (float) $warehouseStock->qte / (float) $unit->operator_value)
                    : (float) $warehouseStock->qte;
                $availText = (int) round($availInUnit).($unit->ShortName ? ' '.$unit->ShortName : '');
                $reqText = (int) round($quantity).($unit->ShortName ? ' '.$unit->ShortName : '');
                throw ValidationException::withMessages([
                    'quantities' => ['Insufficient stock for '.$product->name.' — requested '.$reqText.', available '.$availText.' in this warehouse.'],
                ]);
            }
            $warehouseStock->qte = (float) $warehouseStock->qte - $baseQuantity;
            $warehouseStock->save();
        }

        app(BatchService::class)->applyForShippedSaleDetail($sale, $detail, $quantity);
    }

    private function awardPendingLoyaltyPoints(Sale $sale, Client $client, Collection $details): void
    {
        if ((float) $sale->earned_points > 0 || ! $client->is_royalty_eligible) {
            return;
        }

        $earned = $details->sum(function (SaleDetail $detail) {
            return (float) $detail->quantity * (float) ($detail->product->points ?? 0);
        });
        if ($earned <= 0) {
            return;
        }

        $client->increment('points', $earned);
        $sale->earned_points = $earned;
    }

    private function nextShipmentReference(): string
    {
        $last = Shipment::lockForUpdate()->orderByDesc('id')->first();
        if (! $last || ! preg_match('/^(.*_)(\d+)$/', (string) $last->Ref, $matches)) {
            return 'SM_1111';
        }

        return $matches[1].((int) $matches[2] + 1);
    }

    /**
     * Resolve branch (warehouse) and salesman names for the printable shipment receipt.
     *
     * @return array{branch_name: string, salesman_name: string}
     */
    private function receiptMetadata(Sale $sale): array
    {
        $branchName = '';
        if ($sale->warehouse_id && Schema::hasTable('warehouses')) {
            $branchName = (string) (DB::table('warehouses')->where('id', $sale->warehouse_id)->value('name') ?? '');
        }

        $salesmanName = '';
        if ($sale->sales_agent_id && Schema::hasTable('sales_agents')) {
            $salesmanName = (string) (DB::table('sales_agents')->where('id', $sale->sales_agent_id)->value('name') ?? '');
        }
        if ($salesmanName === '' && $sale->user_id && Schema::hasTable('users')) {
            $userRow = DB::table('users')->where('id', $sale->user_id)->first(['firstname', 'lastname', 'username']);
            if ($userRow) {
                $full = trim(((string) ($userRow->firstname ?? '')).' '.((string) ($userRow->lastname ?? '')));
                $salesmanName = $full !== '' ? $full : (string) ($userRow->username ?? '');
            }
        }

        return [
            'branch_name' => $branchName !== '' ? $branchName : '-',
            'salesman_name' => $salesmanName !== '' ? $salesmanName : '-',
        ];
    }

    private function shippedAt(Sale $sale, int $detailId): ?string
    {
        foreach ($sale->shipments as $shipment) {
            $item = $shipment->items->firstWhere('sale_detail_id', $detailId);
            if ($item) {
                return optional($item->shipped_at)->toIso8601String();
            }
        }

        return null;
    }

    private function toCents($amount): int
    {
        return (int) round((float) $amount * 100, 0, PHP_ROUND_HALF_UP);
    }

    private function fromCents(int $amount): float
    {
        return round($amount / 100, self::MONEY_SCALE);
    }

    private function money(float $amount): string
    {
        return number_format(round($amount), 0, '.', ',');
    }

    private function exchangeCreditCentsForSale(Sale $sale): int
    {
        if (! Schema::hasTable('sale_exchanges')) {
            return 0;
        }

        $exchange = SaleExchange::with(['saleReturn', 'originalSale'])
            ->where('replacement_sale_id', $sale->id)
            ->where('status', 'completed')
            ->first();

        return $exchange ? max(0, $this->toCents($exchange->availableCredit())) : 0;
    }
}
