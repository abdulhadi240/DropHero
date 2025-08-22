<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Paddle\Subscription as PaddleSubscription;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subscription extends PaddleSubscription
{
    use SoftDeletes;
    
    protected $fillable = ['billable_type', 'billable_id ', 'type', 'paddle_id ', 'status', 'trial_ends_at', 'paused_at', 'ends_at',
        'next_billed_at', 'last_credits_added_at'];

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
