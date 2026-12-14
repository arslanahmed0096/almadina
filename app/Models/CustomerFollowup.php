<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerFollowup extends Model
{
    protected $table = 'customer_followups';

    protected $fillable = [
        'client_id',
        'sale_id',
        'user_id',
        'contact_method',
        'outcome',
        'promised_amount',
        'promised_date',
        'next_follow_up_date',
        'notes',
    ];

    protected $casts = [
        'client_id' => 'integer',
        'sale_id' => 'integer',
        'user_id' => 'integer',
        'promised_amount' => 'double',
        'promised_date' => 'date:Y-m-d',
        'next_follow_up_date' => 'date:Y-m-d',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }
}
