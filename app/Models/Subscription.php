<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Paddle\Subscription as PaddleSubscription;

class Subscription extends PaddleSubscription
{
    protected $fillable = ['next_billed_at','last_credits_added_at'];

    protected $casts = [
        'next_billed_at' => 'datetime',
        'ends_at' => 'datetime',
        'last_credits_added_at' => 'datetime',
    ];

    public function item()
    {
        return $this->hasOne(SubscriptionItem::class, 'subscription_id');
    }
}
