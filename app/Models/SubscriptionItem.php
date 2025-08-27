<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Paddle\SubscriptionItem as PaddleSubscriptionItem;
// use Illuminate\Database\Eloquent\SoftDeletes;

class SubscriptionItem extends PaddleSubscriptionItem
{   
    // use SoftDeletes;

    protected $fillable = ['subscription_id', 'product_id', 'price_id', 'status', 'quantity','next_billed_at'];

    protected $casts = [
        'next_billed_at' => 'datetime',
    ];

    public function plan()
    {
        return $this->belongsTo(Plan::class, 'price_id', 'plan_id');
    }
}
