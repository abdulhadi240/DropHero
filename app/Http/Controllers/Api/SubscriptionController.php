<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Plan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;
use Laravel\Paddle\Cashier;

class SubscriptionController extends BaseController
{
    public function fetchAllProducts()
    {
        $apiKey = config('paddle.api_key');
        //   dd(config('paddle.api_key'));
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

    public function showAllProducts()
    {
        $plans = Plan::paginate(15);

        return $this->successResponse(
            $plans, 'All Plans Fetched Successfully');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        // $subscriptions = $user->subscriptions; for fetching all subscriptions

        $subscriptions = $user->subscriptions()
            ->where('status', 'active') ->orderBy('created_at', 'desc')  ->paginate(10);

        return $this->successResponse([
            'subscriptions' => $subscriptions
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $request->validate([
            'plan_id' => 'required|exists:plans,plan_id',
            'redirect_to' => 'required|url'
        ]);

        $activeSubscription = $user->subscriptions()->where('status', 'active')->first();

        if ($activeSubscription) {
            return $this->errorResponse('You already have an active subscription. You cannot subscribe to another plan.', 403);
        }

        $recentSubscription = $user->subscriptions()
            ->whereNotNull('next_billed_at')->orderByDesc('created_at')->first();

        if ($recentSubscription && Carbon::parse($recentSubscription->next_billed_at)->isFuture()) {
            return $this->errorResponse(
               'You cannot create a new subscription until your current billing cycle ends on ' 
                . Carbon::parse($recentSubscription->next_billed_at)->format('F j, Y g:i A'),
                403
            );
        }
        
        $plan = Plan::where('plan_id', $request->plan_id)->first();
        //   dd(config('paddle.api_key'));
        $checkout = $request->user()->checkout($plan->name)
            ->returnTo($request->redirect_to);

        return view('billing', ['checkout' => $checkout]);
    }

    public function update(Request $request)
    {
        $user = auth()->user();
        $request->validate([
            'plan_id' => 'required|exists:plans,plan_id',
            'upgrade_option' => 'required|in:immediate,next_cycle',
        ]);

        $activeSubscription = $user->subscriptions()->where('status', 'active')->first();

        $currentItem = $activeSubscription->items()->first(); // Eloquent relationship
        $currentPlan = Plan::where('plan_id', $currentItem->price_id)->firstOrFail();
        $newPlan = Plan::where('plan_id', $request->plan_id)->first();

        if ($newPlan->unit_price_amount <= $currentPlan->unit_price_amount) {
            return $this->errorResponse(
                'You cannot downgrade or repurchase your current plan. Please upgrade your plan or cancel your current plan to choose a lower plan.',422);
        }

        if ($request->upgrade_option === 'immediate') {
            // charge immediately (prorated by default)
            $activeSubscription->swapAndInvoice($newPlan->plan_id);

            return $this->successResponse([
                    'message' => "Plan upgraded successfully. You have been charged the prorated difference.",
                    'status'  => 'success',
                ], 200);
        }

        if ($request->upgrade_option === 'next_cycle') {
            // schedule for next billing cycle
            $activeSubscription->noProrate()->swap($newPlan->plan_id);

            return $this->successResponse([
                'message' => 'Plan will be upgraded starting from your next billing cycle. No immediate charge applied.',
                'status'  => 'success',
            ], 200);
        }
    }

    public function downgradePlan(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'plan_id' => 'required|exists:plans,plan_id',
        ]);

        $activeSubscription = $user->subscriptions()->where('status', 'active')->first();

        if (! $activeSubscription) {
            return $this->errorResponse('No active subscription found.', 404);
        }

        $currentItem = $activeSubscription->items()->first(); 
        $currentPlan = Plan::where('plan_id', $currentItem->price_id)->firstOrFail();
        $newPlan = Plan::where('plan_id', $request->plan_id)->firstOrFail();

        if ($newPlan->unit_price_amount >= $currentPlan->unit_price_amount) {
            return $this->errorResponse(
                'You can only downgrade to a lower-priced plan.', 
                422
            );
        }

        $activeSubscription->noProrate()->swap($newPlan->plan_id);

        return $this->successResponse([
            'message' => 'Plan downgrade scheduled for the next billing cycle. No immediate charges applied.',
            'status'  => 'success',
        ], 200);
    }

    public function cancelPlan(Request $request)
    {
        $user = auth()->user();
        $subscription = $user->subscriptions()->where('status', 'active')->first();

        if (! $subscription) {
            return response()->json([
                'user' => $user,
                'status' => 'error',
                'message' => 'You do not have an active subscription to cancel.'
            ], 404);
        }

        if (is_null($subscription->next_billed_at)) {
            return response()->json([
                'status' => 'warning',
                'message' => 'You have already canceled your subscription. It will remain active until ' . Carbon::parse($subscription->next_billed_at)->format('F j, Y g:i A')
            ], 200);
        }

        $subscription->cancel();

        $subscription->update(['next_billed_at' => null]);

        foreach ($subscription->items as $item) {
            $item->update(['next_billed_at' => null]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Your subscription has been scheduled for cancellation. You will continue to have access until the end of the current billing cycle, and no further charges will be applied after this cycle.'
        ], 200);
    }

    public function updatePaymentMethod(Request $request)
    {
        $user = auth()->user();

        $subscription = $user->subscriptions()->active()->first();

        if (! $subscription) {
            return response()->json([
                'status'  => 'error',
                'message' => 'You do not have an active subscription, so you cannot update your payment method.'
            ], 404);
        }

       return $subscription->redirectToUpdatePaymentMethod();
    }

}
