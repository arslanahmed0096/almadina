<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierFollowup extends Model
{
    protected $table = 'supplier_followups';

    protected $fillable = [
        'provider_id',
        'purchase_id',
        'user_id',
        'contact_method',
        'outcome',
        'scheduled_amount',
        'scheduled_date',
        'next_follow_up_date',
        'notes',
    ];

    protected $casts = [
        'provider_id' => 'integer',
        'purchase_id' => 'integer',
        'user_id' => 'integer',
        'scheduled_amount' => 'double',
        'scheduled_date' => 'date:Y-m-d',
        'next_follow_up_date' => 'date:Y-m-d',
    ];

    public function provider()
    {
        return $this->belongsTo(Provider::class, 'provider_id');
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class, 'purchase_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
