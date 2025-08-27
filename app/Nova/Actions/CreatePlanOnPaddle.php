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
use App\Models\Plan;
use Illuminate\Support\Facades\Http;

class CreatePlanOnPaddle extends Action
{
    use InteractsWithQueue;
    use Queueable;

    public $name = 'Create Plan on Paddle';

    public function __construct()
    {
        $this->confirmText('A plan with this name or ID may already exist. Do you want to proceed?')
             ->confirmButtonText('Yes, Create')
             ->cancelButtonText('Cancel');
    }

    /**
     * Perform the action on the given models.
     *
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $apiKey = config('paddle.api_key');

        foreach ($models as $plan) {
            // Check if Paddle Product ID is missing
            if (empty($plan->paddle_product_id)) {
                return Action::danger("Paddle Product ID is required to create '{$plan->name}' on Paddle.");
            }

            $productResponse = Http::withToken($apiKey)
            ->get(config('services.paddle.base_url')."/products/{$plan->paddle_product_id}", [
                'include' => 'prices',
            ]);

            $productData = $productResponse->json('data');

            if (!$productResponse->successful() || empty($productData['id'])) {
                return Action::danger("Product ID '{$plan->paddle_product_id}' for '{$plan->name}' is not available in your Paddle account.");
            }

            try {
                // Reusing model methods
                $paddleData = $plan->createPlanOnPaddle();
                $plan->populateFromPaddleData($paddleData);
                $plan->save();
            } catch (\Exception $e) {
                return Action::danger("Failed to create '{$plan->name}' on Paddle. Error: {$e->getMessage()}");
            }
        }

        return Action::message('Plan(s) successfully created on Paddle.');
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
