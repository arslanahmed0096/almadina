<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseReturnResolution extends Model
{
    protected $table = 'purchase_return_resolutions';

    protected $fillable = [
        'purchase_return_id',
        'purchase_return_detail_id',
        'purchase_id',
        'product_id',
        'product_variant_id',
        'user_id',
        'action',
        'quantity',
        'unit_cost',
        'credit_amount',
        'bilty_number',
        'delivery_number',
        'vehicle_number',
        'notes',
        'resolved_at',
    ];

    protected $casts = [
        'purchase_return_id' => 'integer',
        'purchase_return_detail_id' => 'integer',
        'purchase_id' => 'integer',
        'product_id' => 'integer',
        'product_variant_id' => 'integer',
        'user_id' => 'integer',
        'quantity' => 'double',
        'unit_cost' => 'double',
        'credit_amount' => 'double',
        'resolved_at' => 'datetime',
    ];

    public function purchaseReturn()
    {
        return $this->belongsTo(PurchaseReturn::class, 'purchase_return_id');
    }

    public function detail()
    {
        return $this->belongsTo(PurchaseReturnDetails::class, 'purchase_return_detail_id');
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class, 'purchase_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
