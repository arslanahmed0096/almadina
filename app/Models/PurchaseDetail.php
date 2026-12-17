<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseDetail extends Model
{
    protected $fillable = [
        'id', 'purchase_id', 'purchase_order_item_id', 'purchase_unit_id', 'quantity', 'gate_pass_quantity',
        'invoice_excess_quantity', 'product_id', 'total', 'product_variant_id',
        'cost', 'company_rb_price', 'mrp_price', 'TaxNet', 'sales_tax', 'withholding_tax', 'discount', 'discount_method', 'on_invoice_discounts', 'further_discounts', 'further_discount_total', 'tax_method',
    ];

    protected $casts = [
        'total' => 'double',
        'cost' => 'double',
        'company_rb_price' => 'double',
        'mrp_price' => 'double',
        'TaxNet' => 'double',
        'sales_tax' => 'double',
        'withholding_tax' => 'double',
        'discount' => 'double',
        'quantity' => 'double',
        'gate_pass_quantity' => 'double',
        'invoice_excess_quantity' => 'double',
        'purchase_id' => 'integer',
        'purchase_order_item_id' => 'integer',
        'purchase_unit_id' => 'integer',
        'product_id' => 'integer',
        'product_variant_id' => 'integer',
        'on_invoice_discounts' => 'array',
        'further_discounts' => 'array',
        'further_discount_total' => 'double',
    ];

    public function purchase()
    {
        return $this->belongsTo('App\Models\Purchase');
    }

    public function product()
    {
        return $this->belongsTo('App\Models\Product');
    }

    public function variant()
    {
        return $this->belongsTo('App\Models\ProductVariant', 'product_variant_id');
    }

    public function purchaseOrderItem()
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function batches()
    {
        return $this->hasMany(PurchaseDetailBatch::class, 'purchase_detail_id');
    }
}
