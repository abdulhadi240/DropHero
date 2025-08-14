<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = [
        'paddle_product_id','paddle_product_name','paddle_product_description','product_status',
        'plan_id','name','description','type',
        'billing_interval','billing_frequency',
        'trial_interval','trial_frequency','trial_requires_payment_method',
        'tax_mode',
        'unit_price_amount','unit_price_currency','unit_price_overrides',
        'quantity_minimum','quantity_maximum',
        'features','status',
        'paddle_created_at','paddle_updated_at',
    ];

    protected $casts = [
        'unit_price_overrides' => 'array',
        'custom_data' => 'array',
        'trial_requires_payment_method' => 'boolean',
        'status' => 'boolean',
        'paddle_created_at' => 'datetime',
        'paddle_updated_at' => 'datetime',
        'features' => 'array',
    ];

    public function setFeaturesAttribute($value)
    {
        if (is_array($value)) {
            $value = array_map(function ($v) {
                if (is_numeric($v)) {
                    return strpos((string) $v, '.') !== false ? (float) $v : (int) $v;
                }
                if ($v === 'true' || $v === true) {
                    return true;
                }
                if ($v === 'false' || $v === false) {
                    return false;
                }
                return $v;
            }, $value);
        }

        $this->attributes['features'] = json_encode($value);
    }
}
