<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use Illuminate\Support\Facades\Http;
use App\Models\Plan;

class SyncPlan extends Action
{
    use InteractsWithQueue;
    use Queueable;

    public $name = 'Sync Plan to Paddle';

    /**
     * Perform the action on the given models.
     *
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $apiKey = config('paddle.api_key');

        foreach ($models as $plan) {
            // Paddle Price ID must exist on your local model
            if (!$plan->plan_id) {
                continue;
            }

            $featuresForPaddle = collect($plan->features)->mapWithKeys(function ($feature, $key) {
                $value = $feature['value'];

                if (is_bool($value)) {
                    // Explicitly convert boolean to string "true" or "false"
                    $value = $value ? 'true' : 'false';
                } elseif (is_numeric($value)) {
                    // Convert numbers to string
                    $value = (string) $value;
                } elseif ($value === null) {
                    $value = '';
                } else {
                    $value = (string) $value;
                }

                return [$key => $value];
            })->toArray();

            // Prepare payload
            $payload = [
                'name' => $plan->name,
                'description' => $plan->description,
                'unit_price' => [
                    'amount' => (string) round($plan->unit_price_amount * 100),
                    "currency_code"=> $plan->unit_price_currency,
                ],
                'billing_cycle' => (!empty($plan->billing_frequency) && !empty($plan->billing_interval)) 
                    ? [
                        'frequency' => (int) $plan->billing_frequency,
                        'interval'  => (string) $plan->billing_interval,
                    ] 
                    : null,
                'custom_data' => $featuresForPaddle,
                'quantity' => [
                    'minimum' => (int) $plan->quantity_minimum,
                    'maximum' => (int) $plan->quantity_maximum,
                ],
                'status' => $plan->status ? 'active' : 'archived',
            ];
              \Log::info("Payload for plan {$plan->name} (ID: {$plan->plan_id}):", $payload);

            // Send update request to Paddle
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Accept' => 'application/json',
            ])->patch(config('services.paddle.base_url')."/prices/{$plan->plan_id}", $payload);

            if (!$response->successful()) {
                \Log::error('Failed to sync plan', [
                    'plan_id' => $plan->plan_id,
                    'plan_name' => $plan->name,
                    'response' => $response->json()
                ]);

                return Action::danger("Failed to sync plan {$plan->name}: " . json_encode($response->json()));
            }
        }

        return Action::message('All selected plans synced to Paddle successfully.');
    }

    /**
     * Get the fields available on the action.
     *
     * @return array<int, \Laravel\Nova\Fields\Field>
     */
    public function fields(NovaRequest $request): array
    {
        return [];
    }
}
