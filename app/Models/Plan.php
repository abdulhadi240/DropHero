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
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (is_array($value)) {
            foreach ($value as &$feature) {
                // Ensure 'value' is properly cast based on 'type'
                if (isset($feature['type'], $feature['value'])) {
                    switch ($feature['type']) {
                        case 'boolean':
                            $feature['value'] = filter_var($feature['value'], FILTER_VALIDATE_BOOLEAN);
                            break;
                        case 'numeric':
                            $feature['value'] = is_numeric($feature['value']) 
                                ? $feature['value'] + 0 
                                : $feature['value'];
                            break;
                        default:
                            $feature['value'] = (string)$feature['value'];
                            break;
                    }
                }

                // Ensure 'order' is integer
                if (isset($feature['order'])) {
                    $feature['order'] = (int)$feature['order'];
                }
            }
        }

        $this->attributes['features'] = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

}
