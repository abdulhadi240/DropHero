<?php

namespace App\Http\Controllers\Api;
use App\Http\Controllers\Api\BaseController;
use Illuminate\Http\Request;
use App\Models\Workflow;
use App\Models\User;
use App\Models\UserDrop;
use App\Models\Plan;
use App\Models\WebhookLog;
use App\Models\OauthConnection;
use Laravel\Paddle\Customer;
// use Laravel\Paddle\Transaction;
// use Laravel\Paddle\Subscription;
// use Laravel\Paddle\SubscriptionItem;
use App\Models\Transaction;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Jobs\CheckN8NPublishStatusJob;
use Carbon\Carbon;

class WebhookController extends BaseController
{
    public function handleN8NWebhook(Request $request)
    {
        $json = $request->all();

        \Log::info('N8N Webhook Received', [
            'payload' => $json,
            'source_ip' => $request->ip(),
            'url' => $request->fullUrl(),
        ]);

        $workflowId = data_get($json, 'workflow_id');
        $status = data_get($json, 'status');
        $resultData = data_get($json, 'result_data', []);
        $incomingType   = data_get($json, 'type');       // for workflow type
        $errorMessage   = data_get($json, 'message');    //for failure message

        $workflow = Workflow::find($workflowId);
        
        // Case: workflow is not found or wrong workflow
        if (! $workflow) {
            \Log::info('N8N Webhook Error - Workflow Not Found', [
                'workflow_id' => $workflowId ?? null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Workflow Not Found.',
            ], 404);
        }

        // Case: missing or empty status
        if (!$status) {
            $workflow->update([
                'error_message' => 'Missing status from N8N webhook.',
            ]);
            \Log::warning('N8N Webhook Error - Missing Status', [
                'workflow_id' => $workflowId,
                'json' => $json
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Missing status in N8N webhook.',
            ], 400);
        }

        $allowedStatuses = ['Completed','Pending','Failed','Processing','IN_PROGRESS','FINISHED','NOT_STARTED','FAILED','completed',
        'pending','failed','processing'];

        // Case: invalid status
        if (!in_array($status, $allowedStatuses, true)) {

            $workflow->update([
                'error_message' => "Invalid status received from N8N Webhook: {$status}",
            ]);

            \Log::warning('N8N Webhook Error - Invalid Status', [
                'workflow_id' => $workflowId,
                'received_status' => $status,
                'allowed_statuses' => $allowedStatuses,
            ]);

            return response()->json([
                'success' => false,
                'message' => "Invalid status '{$status}'.",
            ], 400);
        }

        // Normalize status for DB
        $statusMap = [
            'Completed'    => 'completed',
            'FINISHED'     => 'completed',
            'completed'    => 'completed',

            'Processing'   => 'processing',
            'IN_PROGRESS'  => 'processing',
            'processing'   => 'processing',

            'Pending'      => 'pending',
            'NOT_STARTED'  => 'pending',
            'pending'      => 'pending',

            'Failed'       => 'failed',
            'FAILED'       => 'failed',
            'failed'       => 'failed',
        ];

        $normalizedStatus = $statusMap[$status] ?? $status;

        // Map type into internal workflow stage
        $typeMap = [
            'scraping websites'       => 'data_scraping',
            'content_creation'        => 'content_generation',
            'shopify creation'        => 'shopify_product',

            // ALL facebook variants → ONE stage
            'facebook ad (single)'    => 'ad_creation',
            'facebook ad (carasoul)'  => 'ad_creation',
            'facebook ad (slideshow)' => 'ad_creation',
            'facebook ad (video)'     => 'ad_creation',
        ];

        $normalizedType = $typeMap[$incomingType] ?? null;

        $updatePayload = [
            'status' => $normalizedStatus,
        ];

        // Always update workflow type when N8N type is sent
        if ($normalizedType && !empty($normalizedType)) {
            $updatePayload['type'] = $normalizedType;
        }

        if ($normalizedStatus === 'failed' || !empty($errorMessage)) {

            $currentErrors = $workflow->result_data;

            if (!is_array($currentErrors)) {
                $currentErrors = [];
            }

            $currentErrors[] = [
                'received_at' => now()->toDateTimeString(),
                'status'      => $status,
                'type'        => $incomingType,
                'error'       => $errorMessage,
                'raw_payload' => $json,
            ];

            $workflow->update([
                'result_data' => $currentErrors,
            ]);
        }

        // CASE 1: FAILED STATUS
        if ($normalizedStatus === 'failed') {
            // store failure message from N8N
            $updatePayload['error_message'] = $errorMessage ?: 'N8N reported a failure.';
            // DO NOT wipe generated content
            // generated_content stays as-is

            $workflow->update($updatePayload);

            $workflow->webhookLogs()->create([
                'provider' => 'n8n',
                'url' => $request->fullUrl(),
                'payload' => $json,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Failure logged successfully.',
                'workflow_id' => $workflowId,
            ]);
        }

        // CASE 2: SUCCESS (completed/processing/pending)
        // Update generated content ONLY when N8N actually sends it
        if (is_array($resultData) && count($resultData) > 0) {
            $updatePayload['generated_content'] = $resultData;
        }

        // clear errors on success
        $updatePayload['error_message'] = null;

        // SAVE
        $workflow->update($updatePayload);

        $workflow->webhookLogs()->create([
            'provider' => 'n8n',
            'url' => $request->fullUrl(),
            'payload' => $json,
        ]);

        CheckN8NPublishStatusJob::dispatch($workflow->id);

        return response()->json([
            'success' => true,
            'message' => 'Workflow Data Processed and Saved Successfully.',
            'workflow_id' => $workflow->id,
        ]);
    }

    public function handlePaddleWebhook(Request $request)
    {
        $signatureHeader = $request->header('Paddle-Signature');
        $secret = config('paddle.webhook_secret');

        // Parse "ts=...;h1=..."
        parse_str(str_replace([';', ' '], ['&', ''], $signatureHeader), $parts);
        $timestamp = $parts['ts'] ?? null;
        $hash = $parts['h1'] ?? null;

        if (!$timestamp || !$hash) {
            \Log::warning('Missing Paddle signature parts', ['header' => $signatureHeader]);
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        // Canonicalize JSON body
        $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $canonical = json_encode($data, JSON_UNESCAPED_SLASHES);

        // Build string to sign
        $stringToSign = $timestamp . ':' . $canonical;

        $expected = hash_hmac('sha256', $stringToSign, $secret);

        if (!hash_equals($expected, $hash)) {
            \Log::warning('Invalid Paddle signature', [
                'header'   => $signatureHeader,
                'expected' => $expected,
                'stringToSign' => $stringToSign,
            ]);
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        // Timestamp expiry check
        if (abs(time() - (int) $timestamp) > 300) {
            return response()->json(['error' => 'Stale signature'], 400);
        }

        // If Valid
        // \Log::info('Valid Paddle webhook', $data);
        $payload = $request->all();
        $eventType  = data_get($payload, 'event_type');
        $customerId = data_get($payload, 'data.customer_id'); // Paddle customer id (ctm_xxx)

        // Try to attach to the owning User via the Cashier customer relation
        $user = null;
        if ($customerId) {
            $user = User::whereHas('customer', function ($q) use ($customerId) {
                $q->where('paddle_id', $customerId);
            })->first();
        }

        if ($user) {
            // attach via polymorphic relation
            $user->webhookLogs()->create([
                'provider' => 'paddle',
                'url'      => $request->fullUrl(),
                'payload'  => $payload,
            ]);
        } else {
            // standalone entry (morphable_type/id remain null)
            WebhookLog::create([
                'provider' => 'paddle',
                'url'      => $request->fullUrl(),
                'payload'  => $payload,
            ]);
        }

        //Step 1 - Transaction Created
        if ($payload['event_type'] === 'transaction.created') {
            $this->handleTransaction($payload['data']);
        }

        //Step 2 - Address created

        //Step 3 - Transaction Updated : 1 time
        if ($payload['event_type'] === 'transaction.updated') {
            $this->handleTransaction($payload['data']);
        }

        //Step 4 - Transaction Ready

        //Step 5 - Transaction Updated : 2 time

        //Step 6 - Transaction Paid
        if ($payload['event_type'] === 'transaction.paid') {
            $this->handleTransaction($payload['data']);
        }

        //Step 7 - Subscription Activated
        if ($payload['event_type'] === 'subscription.activated') {
            $this->handleSubscription($payload['data']);
        }

        //Step 8 - Subscription Created
        if ($payload['event_type'] === 'subscription.created') {
            $this->handleSubscription($payload['data']);
        }

        //Step 9 - Transaction Updated : 3 time

        //Step 10 - Transaction Completed
        if ($payload['event_type'] === 'transaction.completed') {
            $this->handleTransaction($payload['data']);

            if (!empty($payload['data']['subscription_id'])) {
                // Subscription purchase → used existing credits method
                $this->handleCredits($payload['data']);
            } else {
                // One-time purchase → used separate method
                $this->handleOneTimeCredits($payload['data']);
            }

        }

        //Step 11 - Transaction Updated : 4 time
        //Step 12 - Payment Method Deleted
        //Step 13 - Payment Method Saved

        //When Payment Failed (status will remain ready)
        if ($payload['event_type'] === 'transaction.payment_failed' || $payload['event_type'] === 'transaction.past_due') {
            $this->handleTransaction($payload['data']);
        }

        // When Subscription Updated
        if ($payload['event_type'] === 'subscription.updated'){ 
            $this->handleSubscription($payload['data']);
        }

        // When Subscription Past Due
        if ($payload['event_type'] === 'subscription.past_due'){ 
            $this->handleSubscription($payload['data']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Paddle webhook processed successfully',
            'event'   => $eventType,
        ]);

    }

    protected function handleCredits(array $data)
    {   
        $user = User::whereHas('customer', function ($q) use ($data) {
            $q->where('paddle_id', $data['customer_id']);
        })->first();

        $subscription = Subscription::with('item.plan')->where('paddle_id', $data['subscription_id'])->first();
        if (! $subscription) {
            \Log::error("Subscription not found in DB", ['paddle_id' => $data['subscription_id']]);
        } else {
            \Log::info("Subscription found", [
                'id' => $subscription->id,
                'paddle_id' => $subscription->paddle_id,
                'plan' => optional($subscription->item->plan)->name,
            ]);
        }
        $paymentCaptured = isset($data['payments'][0]['status']) && $data['payments'][0]['status'] === 'captured';

        if (($data['status'] === 'paid' || $data['status'] === 'completed') && $paymentCaptured) {
            $origin = $data['origin'] ?? null;
            // Initial subscription purchase
            if ($origin === 'web' || $origin === 'api') {
                $planCredits = $data['items'][0]['price']['custom_data']['drops_included'];
                $billingCycleStart = $data['billing_period']['starts_at'] ?? null;
                $billingCycleStart = Carbon::parse($billingCycleStart)->toDateTimeString();
                    if ($billingCycleStart && $subscription->last_credits_added_at == $billingCycleStart) {
                        return; // credits already added for this billing cycle
                    }
                $transaction = Transaction::where('paddle_id', $data['id'])->first();    
                UserDrop::create([
                    'user_id' => $user->id,
                    'transaction_id' => $transaction->id,
                    'transaction_type' => 'credit',
                    'amount' => $planCredits,
                    'drops_balance' => $user->credits + $planCredits,
                    'remark' => "Purchased - " . $data['items'][0]['price']['name'],
                ]);

                $user->increment('credits', $planCredits);
                
                $user->update([
                    'one_time_plan' => null,
                    'drop_expiry_date' => Carbon::now()->addDays(90),
                ]);

                \Log::info('Webhook: Credit on creation', [
                    'plancredits' => $planCredits,
                ]);
                $subscription->update(['last_credits_added_at' => $billingCycleStart]);
            }

            //Mid-cycle plan upgrade
            if ($origin === 'subscription_update') {
                 \Log::info('Webhook: Handling subscription_update', [
                    'origin'          => $origin,
                    'subscription_id' => $subscription->id ?? null,
                    'user_id'         => $user->id ?? null,
                ]);
                $currentCredits = $data['items'][1]['price']['custom_data']['drops_included'];
                $newCredits = $data['items'][0]['price']['custom_data']['drops_included'];
                $creditDiff = $newCredits - $currentCredits;

                 \Log::info('Webhook: Credit comparison', [
                    'currentCredits' => $currentCredits,
                    'newCredits'     => $newCredits,
                    'creditDiff'     => $creditDiff,
                ]);
                $transaction = Transaction::where('paddle_id', $data['id'])->first();
                UserDrop::create([
                    'user_id' => $user->id,
                    'transaction_id' => $transaction->id,
                    'transaction_type' => 'credit',
                    'amount' => $creditDiff,
                    'drops_balance' => $user->credits + $creditDiff,
                    'remark' => "Upgraded To - " . $data['items'][0]['price']['name'],
                ]);

                if ($creditDiff > 0) {
                    $user->increment('credits', $creditDiff);
                    // update last_credits_added_at so we know we handled this cycle
                    $subscription->update([
                        'last_credits_added_at' => now(),
                    ]);
                }

                $user->update([
                    'one_time_plan' => null,
                    'drop_expiry_date' => Carbon::now()->addDays(90),
                ]);

                \Log::info('Webhook: Credits incremented', [
                    'addedCredits'    => $creditDiff,
                    'newTotalCredits' => $user->credits,
                ]);
            }
        }
    }

    protected function handleOneTimeCredits(array $data)
    {
        $user = User::whereHas('customer', function ($q) use ($data) {
            $q->where('paddle_id', $data['customer_id']);
        })->first();

        if (!$user) {
            \Log::warning("User not found for Paddle customer", ['customer_id' => $data['customer_id']]);
            return;
        }

        $paymentCaptured = isset($data['payments'][0]['status']) && $data['payments'][0]['status'] === 'captured';

        if (!(($data['status'] === 'paid' || $data['status'] === 'completed') && $paymentCaptured)) {
            return; // Payment not fully completed
        }

        $credits = $data['items'][0]['price']['custom_data']['drops_included'] ?? 0;
        $transaction = Transaction::where('paddle_id', $data['id'])->first();

        if ($credits > 0) {
            UserDrop::create([
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'transaction_type' => 'credit',
                'amount' => $credits,
                'drops_balance' => $user->credits + $credits,
                'remark' => "Purchased - " . $data['items'][0]['price']['name'],
            ]);

            $user->increment('credits', $credits);

        }
        $plan = Plan::where('plan_id', $data['items'][0]['price']['id'])->first();
        $user->update([
            'one_time_plan' => $plan->id,
            'drop_expiry_date' => Carbon::now()->addDays(90),
        ]);
    }


    protected function handleTransaction(array $data)
    {
        $user = User::whereHas('customer', function ($q) use ($data) {
            $q->where('paddle_id', $data['customer_id']);
        })->first();

        // Try to find existing transaction
        $existing = Transaction::where('paddle_id', $data['id'])->first();

        // Determine billed_at logic
        if (!empty($data['billed_at'])) {
            $billedAt = $data['billed_at']; // use from webhook
        } elseif ($existing && !empty($existing->billed_at)) {
            $billedAt = $existing->billed_at; // use previously stored value
        } else {
            $billedAt = now(); // default fallback
        }
    
        Transaction::updateOrCreate(
            ['paddle_id' => $data['id']], // transaction id
            [
                'billable_id'   => $user->id,
                'billable_type' => User::class,
                'paddle_subscription_id' => $data['subscription_id'] ?? null,
                'invoice_number' => $data['invoice_number'] ?? null,
                'status'=> $data['status'],
                'total' => $data['details']['totals']['total'],
                'tax' => $data['details']['totals']['tax'],
                'currency' => $data['currency_code'],
                'billed_at' => $billedAt,
            ]
        );

        return response()->json(['status' => 'success'], 200);
    }

    protected function handleSubscription(array $data)
    {
        $user = User::whereHas('customer', function ($q) use ($data) {
            $q->where('paddle_id', $data['customer_id']);
        })->first();

        $updateData = [
            'billable_id'   => $user->id,
            'billable_type' => User::class,
            'type'          => $data['items'][0]['price']['type'],
            'status'        => $data['status'],
            'trial_ends_at' => $data['items'][0]['trial_period']['ends_at'] ?? null,
            'paused_at'     => $data['paused_at'] ?? null,
            'ends_at'       => $data['current_billing_period']['ends_at'] ?? null,
        ];

        if (array_key_exists('next_billed_at', $data)) {
            $updateData['next_billed_at'] = !empty($data['next_billed_at'])
                ? Carbon::parse($data['next_billed_at'])->format('Y-m-d H:i:s') : null;
        }

        $subscription = Subscription::updateOrCreate(
            ['paddle_id' => $data['id']],
            $updateData
        );

        if ($subscription && $data['status'] === 'active') {
            foreach ($data['items'] as $item) {

                $itemUpdate = [
                    'product_id' => $item['product']['id'],
                    'status'     => $item['status'],
                    'quantity'   => $item['quantity'] ?? 1,
                ];

                if (array_key_exists('next_billed_at', $item)) {
                    $itemUpdate['next_billed_at'] =  !empty($item['next_billed_at'])
                        ? Carbon::parse($item['next_billed_at'])->format('Y-m-d H:i:s') : null;
                }

                SubscriptionItem::updateOrCreate(
                    [
                        'subscription_id' => $subscription->id,
                        'price_id'        => $item['price']['id'],
                    ],
                    $itemUpdate
                );
            }
        }

        return response()->json(['status' => 'success'], 200);
    }

    public function handleShopifyWebhook(Request $request)
    {
        $shop = $request->header('X-Shopify-Shop-Domain');
        $topic = $request->header('X-Shopify-Topic');
        $hmacHeader = $request->header('X-Shopify-Hmac-Sha256');
        $payload = $request->getContent();
        $prettyPayload = json_decode($payload, true);
        // Verify HMAC
        $calculatedHmac = base64_encode(hash_hmac('sha256', $payload, config('services.shopify.secret'), true));
        if (!hash_equals($hmacHeader, $calculatedHmac)) {
            return response('Invalid HMAC', 401);
        }
        // \Log::info('Shopify Webhook Debug', [
        //     'payload' => $payload,
        //     'payload_preety'      => $prettyPayload,
        //     'hmac_header'      => $hmacHeader,
        //     'calculated_hmac'  => $calculatedHmac,
        // ]);

        $oauthConnection = OauthConnection::where('provider', 'shopify')
            ->where('provider_id', $shop)->first();

        if ($oauthConnection && $oauthConnection->user) {
            $oauthConnection->user->webhookLogs()->create([
                'provider' => 'shopify',
                'url'      => $request->fullUrl(),
                'payload'  => $prettyPayload,
            ]);
        } else {
            // fallback if no user found, save anonymously
            WebhookLog::create([
                'provider' => 'shopify',
                'url'      => $request->fullUrl(),
                'payload'  => $prettyPayload,
            ]);
        }
        \Log::info("Shopify webhook received: {$topic}", ['shop' => $shop, 'payload' => $prettyPayload]);   

        return response('Webhook received', 200);
    }

    
    public function handleShopifyWebhookCustomer(Request $request)
    {
       if (!$this->verifyHmac($request)) {
            return response('Unauthorized', 401);
        }
        // Handle data request logic
        return response('OK', 200);
    }

    public function handleShopifyWebhookShop(Request $request)
    {
       if (!$this->verifyHmac($request)) {
            return response('Unauthorized', 401);
        }
        // Handle data request logic
        return response('OK', 200);
    }

    private function verifyHmac($request)
    {
        $hmacHeader = $request->header('X-Shopify-Hmac-Sha256');
        $calculated = base64_encode(hash_hmac('sha256', $request->getContent(), config('services.shopify.secret'), true));
        return hash_equals($hmacHeader, $calculated);
    }

}
