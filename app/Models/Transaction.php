<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Paddle\Transaction as PaddleTransaction;

class Transaction extends PaddleTransaction
{
    protected $fillable = ['billable_type', 'billable_id', 'paddle_id', 'paddle_subscription_id', 'invoice_number', 'status', 'total', 
        'tax', 'currency', 'billed_at'];
}
