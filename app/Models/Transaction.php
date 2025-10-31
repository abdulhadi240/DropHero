<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Paddle\Transaction as PaddleTransaction;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transaction extends PaddleTransaction
{
    use SoftDeletes;

    protected $fillable = ['billable_type', 'billable_id', 'paddle_id', 'paddle_subscription_id', 'invoice_number', 'status', 'total', 
        'tax', 'currency', 'billed_at'];

    protected $casts = [
        'billed_at' => 'datetime',
    ];

    public function userDrops()
    {
        return $this->hasMany(UserDrop::class, 'transaction_id');
    }
}
