<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseReturnDetails extends Model
{
    protected $fillable = [
        'id', 'product_id', 'purchase_return_id', 'purchase_unit_id', 'total', 'quantity',
        'credited_qty', 'returned_back_qty', 'pending_qty', 'product_variant_id',
        'cost', 'original_cost', 'TaxNet', 'discount', 'discount_method', 'tax_method', 'imei_number',
    ];

    protected $casts = [
        'total' => 'double',
        'quantity' => 'double',
        'credited_qty' => 'double',
        'returned_back_qty' => 'double',
        'pending_qty' => 'double',
        'purchase_return_id' => 'integer',
        'purchase_unit_id' => 'integer',
        'product_id' => 'integer',
        'product_variant_id' => 'integer',
        'cost' => 'double',
        'original_cost' => 'double',
        'TaxNet' => 'double',
        'discount' => 'double',
    ];

    public function PurchaseReturn()
    {
        return $this->belongsTo('App\Models\PurchaseReturn');
    }

    public function product()
    {
        return $this->belongsTo('App\Models\Product');
    }
}
