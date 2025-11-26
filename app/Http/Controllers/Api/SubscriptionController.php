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
use Laravel\Paddle\Customer;

class SubscriptionController extends BaseController
{
    public function showAllProducts()
    {
        $plans = Plan::where('status', 1)->orderBy('unit_price_amount', 'asc')->get();

        // Group by month_count
        $monthly = $plans->filter(fn($p) => $p->month_count == 1 && $p->name !== 'Free Trial')->values();
        $yearly  = $plans->filter(fn($p) => $p->month_count == 12)->values();
        // All plans NOT monthly & NOT yearly
        $other   = $plans->filter(fn($p) => $p->name === 'Free Trial')->values();

        return $this->successResponse([
            'monthly' => $monthly,
            'yearly'  => $yearly,
            'other'   => $other,
         ], 'All Plans Fetched Successfully');
    }

    public function index(Request $request)
    {
        $user = $request->user(); 
        // $subscriptions = $user->subscriptions; for fetching all subscriptions

        $subscriptions = $user->subscriptions()->with('items.plan')
            ->where('status', 'active') ->orderBy('created_at', 'desc')  ->paginate(10);
        $oneTimePurchase = $user->plan;

        return $this->successResponse([
            'subscriptions' => $subscriptions,
            'one_time_purchase' => $oneTimePurchase
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user(); 
        $request->validate([
            'plan_id' => 'required|exists:plans,plan_id',
        ]);

        $plan = Plan::where('plan_id', $request->plan_id)->first();

        if ($plan && $plan->name === 'Free Trial') {
            return $this->errorResponse('This plan is not available for subscription. Please choose a different plan!!', 403);
        }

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

        $customer = $user->customer;

        if(!$customer){
            $customer = $user->createAsCustomer();
        }

        $customerId = $user->customer['paddle_id'];

        $apiKey = config('paddle.api_key');
        // $plan = Plan::where('plan_id', $request->plan_id)->first();
        // dd($plan->plan_id);
        $payload = [
            'items' => [
                [
                    'quantity' => 1,
                    'price_id' => $request->plan_id,
                ],
            ],
            'customer_id' => $customerId,
            // 'currency_code' => 'USD',
        ];

        // \Log::info('Paddle Checkout Payload', ['payload' => $payload]);

        $response = Http::withToken($apiKey)
            ->post(config('paddle.base_url').'/transactions', $payload);

        if ($response->failed()) {
            return response()->json([
                'success' => false,
                'error' => $response->json()
            ], 400);
        }

        $transactionId = $response->json('data.id');

        $checkoutBaseUrl = config('paddle.checkout_url');

        $checkoutUrl = $checkoutBaseUrl . '?transaction_id=' . $transactionId;

        return response()->json([
            'success' => true,
            'checkout_url' => $checkoutUrl,
        ]);

    }

    public function update(Request $request)
    {
        $user = $request->user(); 
        $request->validate([
            'plan_id' => 'required|exists:plans,plan_id',
            'upgrade_option' => 'required|in:immediate,next_cycle',
        ]);
        $newPlan = Plan::where('plan_id', $request->plan_id)->first();

        if ($newPlan && $newPlan->name === 'Free Trial') {
            return $this->errorResponse('This plan is not available for subscription. Please choose a different plan!!', 403);
        }

        $activeSubscription = $user->subscriptions()->where('status', 'active')->first();

        if (!$activeSubscription) {
            return $this->errorResponse('No active subscription found.', 404);
        }

        if (!empty($activeSubscription->ends_at) && empty($activeSubscription->next_billed_at)) {
            return $this->errorResponse(
                'You cannot upgrade or subscribe new plan until your current billing cycle ends',
                422
            );
        }

        $currentItem = $activeSubscription->items()->first(); // Eloquent relationship
        $currentPlan = Plan::where('plan_id', $currentItem->price_id)->firstOrFail();
        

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

    public function previewUpgrade(Request $request)
    {
        $user = $request->user(); 

        $request->validate([
            'plan_id' => 'required|exists:plans,plan_id',
        ]);

        $activeSubscription = $user->subscriptions()->where('status', 'active')->first();
        if (! $activeSubscription) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No active subscription found.'
            ], 404);
        }

        $oldPriceId = $activeSubscription->item['price_id'] ?? null;
        $oldPlan = Plan::where('plan_id', $oldPriceId)->first();
        $newPlan = Plan::where('plan_id', $request->plan_id)->first();
        
        if (! $newPlan) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Plan not found.'
            ], 404);
        }

        $apiKey  = config('paddle.api_key');
        $baseUrl = config('paddle.base_url');

        $response = Http::withHeaders([
            'Authorization'   => "Bearer {$apiKey}",
            'Content-Type'    => 'application/json'
        ])->patch("{$baseUrl}/subscriptions/{$activeSubscription->paddle_id}/preview", [
            "proration_billing_mode" => "prorated_immediately",
            'items' => [
                // [
                //     'price_id' => $activeSubscription->item->price_id,
                //     'quantity' => 1
                // ],
                [
                    'price_id' => $newPlan->plan_id,
                    'quantity' => 1
                ]
            ]
        ]);

        if ($response->failed()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Failed to fetch preview from Paddle.',
                'details' => $response->json()
            ], 500);
        }

        $preview = $response->json('data');
        // Extract immediate transaction details
        $immediate = $preview['immediate_transaction']['details'] ?? null;

        if (!$immediate) {
            return response()->json([
                'status' => 'error',
                'message' => 'No immediate transaction details found.',
            ], 500);
        }
        $lineItems = $immediate['line_items'] ?? [];

        $prorated = $lineItems[0]['proration']['rate']*100;
        $oldProratedPrice  = ($oldPlan->unit_price_amount/100)*$prorated;
        $newPlanPrice =  $newPlan->unit_price_amount;
        // return response()->json([
        //     'status' => 'success',
        //     'preview' => $preview,
        // ], 200);

        return response()->json([
            'status' => 'success',
            'preview' => [
                'prorated_rate'     => $prorated ?? null,
                'current_plan_price' => $oldPlan->unit_price_amount,
                'current_plan_prorated_price' => $oldProratedPrice,
                'next_plan_price' =>$newPlanPrice, 
                'final_price' => $newPlanPrice-$oldProratedPrice,
            ]
        ], 200);
    }

    public function downgradePlan(Request $request)
    {
        $user = $request->user(); 

        $request->validate([
            'plan_id' => 'required|exists:plans,plan_id',
        ]);

        $newPlan = Plan::where('plan_id', $request->plan_id)->firstOrFail();
        if ($newPlan && $newPlan->name === 'Free Trial') {
            return $this->errorResponse('This plan is not available for subscription. Please choose a different plan!!', 403);
        }
        
        $activeSubscription = $user->subscriptions()->where('status', 'active')->first();

        if (! $activeSubscription) {
            return $this->errorResponse('No active subscription found.', 404);
        }

        if (!empty($activeSubscription->ends_at) && empty($activeSubscription->next_billed_at)) {
            return $this->errorResponse(
                'You cannot downgrade or subscribe new plan until your current billing cycle ends',
                422
            );
        }

        $currentItem = $activeSubscription->items()->first(); 
        $currentPlan = Plan::where('plan_id', $currentItem->price_id)->firstOrFail();
        

        if ($newPlan->unit_price_amount >= $currentPlan->unit_price_amount) {
            return $this->errorResponse(
                'You can only downgrade to a lower-priced plan.', 422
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
        $user = $request->user(); 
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
        $user = $request->user(); 

        $subscription = $user->subscriptions()->active()->first();

        if (! $subscription) {
            return response()->json([
                'status'  => 'error',
                'message' => 'You do not have an active subscription, so you cannot update your payment method.'
            ], 404);
        }

        $apiKey = config('paddle.api_key');
        $baseUrl = config('paddle.base_url');
    
        $response = Http::withHeaders([
            'Authorization' => "Bearer {$apiKey}"
        ])->get("{$baseUrl}/subscriptions/{$subscription->paddle_id}");
        // return $subscription->redirectToUpdatePaymentMethod();

        if ($response->failed()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Unable to fetch subscription details from Paddle.',
                'details' => $response->json(),
            ], 500);
        }

        $data = $response->json();
        $redirectUrl = $data['data']['management_urls']['update_payment_method'] ?? null;

        return response()->json([
            'status' => 'success',
            'redirect_url' => $redirectUrl,
        ], 200);
    }

    // public function createCustomer(Request $request)
    // {
    //     $user = $request->user();
        
    //     $customer = $user->customer;


    //     if(!$customer){
    //         $customer = $user->createAsCustomer();
    //     }

    //     return response()->json([
    //         'success' => true,
    //         'data' => $customer,
    //     ]);
    // }

    // public function createTransaction(Request $request)
    // {
    //     $user = $request->user();
  
    //     $customerId = $user->customer['paddle_id'];

    //     // Paddle API Key (store in .env)
    //     $apiKey = config('paddle.api_key');

    //     $payload = [
    //         'items' => [
    //             [
    //                 'quantity' => 1,
    //                 'price_id' => 'pri_01k2h5tkpdzhdzd9h0x9nhss4k',
    //             ],
    //         ],
    //         'customer_id' => $customerId,
    //         'currency_code' => 'USD',
    //     ];

    //     $response = Http::withToken($apiKey)
    //         ->post(config('paddle.base_url').'/transactions', $payload);

    //     if ($response->failed()) {
    //         return response()->json([
    //             'success' => false,
    //             'error' => $response->json()
    //         ], 400);
    //     }

    //     return response()->json([
    //         'success' => true,
    //         'transaction' => $response->json()
    //     ]);
    // }
}
