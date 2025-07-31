<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class WebhookLog extends Model
{
    use HasFactory;

    protected $fillable = ['provider', 'workflow_id','payload','url'];

    protected $casts = ['payload' => 'array'];

    public function morphable()
    {
        return $this->morphTo();
    }
}
