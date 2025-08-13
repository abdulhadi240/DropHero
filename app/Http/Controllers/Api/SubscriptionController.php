<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Plan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;

class SubscriptionController extends BaseController
{
    public function fetchAllProducts()
    {
        $apiKey = env('PADDLE_API_KEY');
        // dd(env('PADDLE_API_KEY'));
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $apiKey,
            'Accept'        => 'application/json',
        ])->get('https://sandbox-api.paddle.com/products', [
            'include' => 'prices'
        ])->json();

        if (!isset($response['data'])) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid response from Paddle API',
                'response' => $response,
            ], 500);
        }

        foreach ($response['data'] as $product) {
        $paddleProductId = $product['id'];

        // Loop through each price for the product
        if (isset($product['prices']) && is_array($product['prices'])) {
            foreach ($product['prices'] as $price) {
                Plan::updateOrCreate(
                    [
                        'plan_id' => $price['id'], // unique per plan
                    ],
                    [
                        'paddle_product_id' => $paddleProductId,
                        'paddle_product_name' => $product['name'] ?? '',
                        'paddle_product_description' => $product['description'] ?? null,
                        'product_status' => $product['status'] ?? 'active',

                        'name' => $price['name'] ?? '',
                        'description' => $price['description'] ?? null,
                        'type' => $price['type'] ?? null,
                        'billing_interval' => $price['billing_cycle']['interval'] ?? null,
                        'billing_frequency' => $price['billing_cycle']['frequency'] ?? null,
                        'trial_interval' => $price['trial_period']['interval'] ?? null,
                        'trial_frequency' => $price['trial_period']['frequency'] ?? null,
                        'trial_requires_payment_method' => $price['trial_period']['requires_payment_method'] ?? false,
                        'tax_mode' => $price['tax_mode'] ?? null,
                        'unit_price_amount' => isset($price['unit_price']['amount']) ? ($price['unit_price']['amount'] / 100) : 0,
                        'unit_price_currency' => $price['unit_price']['currency_code'] ?? 'USD',
                        'unit_price_overrides' => $price['unit_price_overrides'] ?? null,
                        'quantity_minimum' => $price['quantity']['minimum'] ?? null,
                        'quantity_maximum' => $price['quantity']['maximum'] ?? null,
                        'features' => $price['custom_data'] ?? null,
                        'status' => $price['status'] === 'active',
                        'paddle_created_at' => isset($price['created_at']) ? Carbon::parse($price['created_at']) : null,
                        'paddle_updated_at' => isset($price['updated_at']) ? Carbon::parse($price['updated_at']) : null,
                    ]
                );
            }
        }
    }

        return response()->json([
            'success' => true,
            'message' => 'Plans Synced Successfully',
        ]);
        // return response()->json([
        //     'products' => $response,
        // ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'plan_id' => 'required|exists:plans,plan_id',
            'redirect_to' => 'required|url'
        ]);

        $user = $request->user();
        $plan = Plan::where('plan_id', $request->plan_id)->first();

         $checkoutUrl = $user->newSubscription('default', $plan->plan_id)
                        ->returnTo($request->input('redirect_to'))
                        ->create();

         return response()->json([
            'checkout_url' => $checkoutUrl,
        ]);
       
    }
}
