<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class WebhookLog extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['provider', 'workflow_id','payload','url'];

    protected $casts = ['payload' => 'array'];

    public function morphable()
    {
        return $this->morphTo();
    }
}
