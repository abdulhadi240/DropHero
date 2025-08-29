<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserDrop extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['user_id','transaction_id','transaction_type','amount','drops_balance','remark',];

    protected $casts = [
        'amount' => 'integer',
        'drops_balance' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

}
