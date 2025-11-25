<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class Plan extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'paddle_product_id','paddle_product_name','paddle_product_description','product_status',
        'plan_id','name','description','type',
        'billing_interval','billing_frequency',
        'trial_interval','trial_frequency','trial_requires_payment_method',
        'tax_mode','month_count',
        'unit_price_amount','unit_price_currency','unit_price_overrides',
        'quantity_minimum','quantity_maximum',
        'features','status',
        'paddle_created_at','paddle_updated_at',
    ];

    public $temp_publish_on_paddle = false;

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
        static::saving(function ($model) {
            $model->calculateMonthCount(); // Auto calculate for create + update
        });

        static::creating(function ($model) {
            $model->calculateMonthCount(); // Auto calculate after pulling from Paddle
            if (!empty($model->temp_publish_on_paddle)) {

                if (empty($model->paddle_product_id)) {
                    throw ValidationException::withMessages([
                        'paddle_product_id' => 'Paddle Product ID is required to create a plan on Paddle.',
                    ]);
                }
                $paddleData = $model->createPlanOnPaddle();

                // Map Paddle fields to model
                $model->populateFromPaddleData($paddleData);
                // Prevent infinite loop of saving()
                $model->temp_publish_on_paddle = false;
            }
        });

    }

    public function calculateMonthCount(): void
    {
        if (!empty($this->billing_interval)) {

            $interval = strtolower($this->billing_interval);
            $frequency = (int) ($this->billing_frequency ?? 1);

            if ($interval === 'year') {
                $this->month_count = $frequency * 12;
            } elseif ($interval === 'month') {
                $this->month_count = $frequency;
            }
        }
    }

    public function getPlanPayload(): array
    {
        $payload = [
            'product_id'  => $this->paddle_product_id,
            'name'        => $this->name,
            'description' => $this->description,
            'unit_price'  => [
                'amount'        => (string) round($this->unit_price_amount * 100),
                'currency_code' => $this->unit_price_currency ?? 'USD',
            ],
            'custom_data' => $this->features,
            'quantity'    => [
                'minimum' => (int) $this->quantity_minimum,
                'maximum' => (int) $this->quantity_maximum,
            ],
        ];

        if (!empty($this->billing_frequency) && !empty($this->billing_interval)) {
            $payload['billing_cycle'] = [
                'frequency' => (int) $this->billing_frequency,
                'interval'  => (string) $this->billing_interval,
            ];
        }

        return $payload;
    }

    public function createPlanOnPaddle(): array
    {
        $apiKey = config('paddle.api_key');
        $payload = $this->getPlanPayload();

        $response = Http::withToken($apiKey)
            ->post(config('paddle.base_url').'/prices', $payload);

        \Log::info('Paddle Plan Create Response', [
            'status'  => $response->status(),
            'body'    => $response->body(),
            'payload' => $payload,
        ]);

        $data = $response->json('data');

        if (!$response->successful() || empty($data['id'])) {
            throw new \Exception('Failed to create plan on Paddle.');
        }

        return $data;
    }

    public function getPaddleProduct(string $productId): array
    {
        $apiKey = config('paddle.api_key');

        $response = Http::withToken($apiKey)
            ->get(config('paddle.base_url')."/products/{$productId}");

        return $response->json('data') ?? [];
    }

    public function formatFeatures(array $rawCustomData): array
    {
        $formatted = [];
        $order = 1;

        foreach ($rawCustomData as $key => $val) {
            $isNumeric = is_numeric($val);
            $isBoolean = in_array(strtolower($val), ['true', 'false'], true);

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

            $formatted[$key] = [
                'label' => ucwords(str_replace('_', ' ', $key)),
                'order' => $order++,
                'type'  => $type,
                'value' => $value,
            ];
        }

        return $formatted;
    }

    public function populateFromPaddleData(array $data): void
    {
        $productData = $this->getPaddleProduct($data['product_id']);

        $this->paddle_product_id = $data['product_id'];
        $this->paddle_product_name = $productData['name'];
        $this->paddle_product_description = $productData['description'] ?? null;
        $this->product_status = $productData['status'] ?? 'active';
        $this->plan_id = $data['id'];
        $this->name = $data['name'];
        $this->description = $data['description'];
        $this->type = $data['type'];
        $this->billing_interval = $data['billing_cycle']['interval'] ?? null;
        $this->billing_frequency = $data['billing_cycle']['frequency'] ?? null;
        $this->trial_interval = $data['trial_period']['interval'] ?? null;
        $this->trial_frequency = $data['trial_period']['frequency'] ?? null;
        $this->trial_requires_payment_method = $data['trial_period']['requires_payment_method'] ?? false;
        $this->tax_mode = $data['tax_mode'];
        $this->unit_price_amount = isset($data['unit_price']['amount']) ? ($data['unit_price']['amount'] / 100) : 0;
        $this->unit_price_currency = $data['unit_price']['currency_code'];
        $this->unit_price_overrides = $data['unit_price_overrides'] ?? null;
        $this->status = $data['status'] === 'active';
        $this->quantity_minimum = $data['quantity']['minimum'] ?? null;
        $this->quantity_maximum = $data['quantity']['maximum'] ?? null;
        $this->features = $this->formatFeatures($data['custom_data'] ?? []);
        $this->paddle_created_at = isset($data['created_at']) ? Carbon::parse($data['created_at']) : null;
        $this->paddle_updated_at = isset($data['updated_at']) ? Carbon::parse($data['updated_at']) : null;

        $this->calculateMonthCount();
    }

}
