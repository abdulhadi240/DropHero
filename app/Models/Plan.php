<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plan extends Model
{
    use HasFactory, SoftDeletes;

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

    protected static function booted()
    {
        static::creating(function ($model) {
            $apiKey = config('paddle.api_key');

            $payload = [
                'product_id'    => $model->paddle_product_id,
                'name'          => $model->name,
                'description'   => $model->description,
                'unit_price'    => [
                    'amount'        => (string) round($model->unit_price_amount * 100),
                    'currency_code' => $model->unit_price_currency ?? 'USD',
                ],
                'custom_data'   => $model->features,
                'quantity'      => [
                    'minimum' => (int) $model->quantity_minimum,
                    'maximum' => (int) $model->quantity_maximum,
                ],
            ];

            // Only include billing_cycle if not empty
            if (!empty($model->billing_frequency) && !empty($model->billing_interval)) {
                $payload['billing_cycle'] = [
                    'frequency' => (int) $model->billing_frequency,
                    'interval'  => (string) $model->billing_interval,
                ];
            }

            $response = Http::withToken($apiKey)
                ->post('https://sandbox-api.paddle.com/prices', $payload);

            \Log::info('Paddle Plan Create Response', [
                'status'   => $response->status(),
                'body'     => $response->body(),
                'payload'  => $payload,
            ]);

            $data = $response->json('data');

            if (!$response->successful() || empty($data['id'])) {
                throw new \Exception('Failed to create plan on Paddle. Cannot save locally.');
            }

            $rawCustomData = $data['custom_data'] ?? [];
            $formattedFeatures = [];
            $order = 1;

            foreach ($rawCustomData as $key => $val) {
                $isNumeric = is_numeric($val);
                $isBoolean = in_array(strtolower($val), ['true', 'false'], true);

                // Determine final value type
                if ($isBoolean) {
                    $value = strtolower($val) === 'true';
                    $type = 'boolean';
                } elseif ($isNumeric) {
                    $value = (int) $val;
                    $type = 'numeric';
                } else {
                    $value = $val;
                    $type = 'string';
                }

                $formattedFeatures[$key] = [
                    'label' => ucwords(str_replace('_', ' ', $key)),
                    'order' => $order++,
                    'type'  => $type,
                    'value' => $value,
                ];
            }

            $productResponse = Http::withToken($apiKey)
            ->get("https://sandbox-api.paddle.com/products/{$data['product_id']}");

            $productData = $productResponse->json('data');

            $model->paddle_product_id = $data['product_id'];
            $model->paddle_product_name =  $productData['name'];
            $model->paddle_product_description = $productData['description'] ?? null;
            $model->product_status =  $productData['status'] ?? 'active';
            $model->plan_id = $data['id'];
            $model->name = $data['name'];
            $model->description = $data['description'];
            $model->type = $data['type'];
            $model->billing_interval = $data['billing_cycle']['interval'] ?? null;
            $model->billing_frequency = $data['billing_cycle']['frequency'] ?? null;
            $model->trial_interval = $data['trial_period']['interval'] ?? null;
            $model->trial_frequency = $data['trial_period']['frequency'] ?? null;
            $model->trial_requires_payment_method = $data['trial_period']['requires_payment_method'] ?? false;
            $model->tax_mode = $data['tax_mode'];
            $model->unit_price_amount = isset($data['unit_price']['amount']) ? ($data['unit_price']['amount'] / 100) : 0;
            $model->unit_price_currency = $data['unit_price']['currency_code'];
            $model->unit_price_overrides = $data['unit_price_overrides'] ?? null;
            $model->status = $data['status'] === 'active' ? true : false;
            $model->quantity_minimum = $data['quantity']['minimum'] ?? null;
            $model->quantity_maximum = $data['quantity']['maximum'] ?? null;
            $model->features = $formattedFeatures;
            $model->paddle_created_at = isset($data['created_at']) ? Carbon::parse($data['created_at']) : null;
            $model->paddle_updated_at = isset($data['updated_at']) ? Carbon::parse($data['updated_at']) : null;
        });
    }
}
