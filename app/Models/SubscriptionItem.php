<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Paddle\SubscriptionItem as PaddleSubscriptionItem;

class SubscriptionItem extends PaddleSubscriptionItem
{
    protected $fillable = ['next_billed_at'];

    protected $casts = [
        'next_billed_at' => 'datetime',
    ];

    public function plan()
    {
        return $this->belongsTo(Plan::class, 'price_id', 'plan_id');
    }
}
