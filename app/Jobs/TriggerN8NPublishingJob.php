<?php

namespace App\Jobs;

use App\Models\Workflow;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Contracts\Encryption\DecryptException;
use App\Jobs\CheckN8NPublishStatusJob;

class TriggerN8NPublishingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $workflowId;

    public function __construct($workflowId)
    {
        $this->workflowId = $workflowId;
    }

    public function handle()
    {
        $workflow = Workflow::with('fbAdData')->find($this->workflowId);
        if (!$workflow || !$workflow->fbAdData) {
            Log::error('No FB ad data found for workflow', ['workflow_id' => $this->workflowId]);
            return;
        }

        $token = config('meta.ad_token');
        $accountId = config('meta.account_id');
        $pageId = config('meta.page_id');
        $shopify_token = config('meta.shopify_token');
        $shopify_url= config('meta.shopify_url');

        $shopifyToken = $workflow->user->shopifyConnection;
        // $facebookToken = $workflow->user->facebookConnection;
        $facebookToken = $token;
        $shopifyAccessToken = null;
        $facebookAccessToken = null;
        Log::info('token',  $shopify_token);
        $shopifyAccessTokenEncrypt = Crypt::encryptString($shopify_token) ?? null;
        Log::info('encrypt token', $shopifyAccessTokenEncrypt);
        $shopifyAccessTokenDecrypt = Crypt::decryptString($shopifyAccessTokenEncrypt) ?? null;
        Log::info('decrypt token', $shopifyAccessTokenDecrypt);
        // try {
        //     $shopifyAccessToken = $shopifyToken ? Crypt::decryptString($shopifyToken->access_token) : null;
        // } catch (DecryptException $e) {
        //     Log::warning("Failed to decrypt Shopify token for user {$workflow->user_id}: " . $e->getMessage());
        // }

        // try {
        //     $facebookAccessToken = $facebookToken ? Crypt::decryptString($facebookToken->access_token) : null;
        // } catch (DecryptException $e) {
        //     Log::warning("Failed to decrypt Facebook token for user {$workflow->user_id}: " . $e->getMessage());
        // }

        $fbAdData = $workflow->fbAdData;
        $generated = $workflow->generated_content;
        $shopify = $generated['shopify'] ?? [];
        $facebook = $generated['facebook_ad'] ?? [];
        $payload = [
            'run_id' => $workflow->id,
            'language' => $workflow->language,
            'output' => [
                'TITLE' => $shopify['title'],
                'BODY HTML' => $shopify['body_html'],
                'VENDOR' => $shopify['vendor'] ?? '',
                'PRODUCT TYPE' => $shopify['product_type'] ?? '',
                'TAGS' => $shopify['tags'] ?? '',
                'PRICE' => $shopify['variants'][0]['price'] ?? '',
                'OPTION1' => $shopify['variants'][0]['option1'] ?? '',
                'SKU ' => $shopify['variants'][0]['sku'] ?? '',
                'WEIGHT ' => $shopify['variants'][0]['weight'] ?? '',
                'WEIGHT UNIT' => $shopify['variants'][0]['weight_unit'] ?? '',
                'IMAGE 1' => $shopify['images'][0] ?? '',
                'IMAGE 2 ' => $shopify['images'][1] ?? '',
                'IMAGE 3 ' => $shopify['images'][2] ?? '',
                
                'HEADLINE' => $facebook['headline'] ?? '',
                'DESCRIPTION ' => $facebook['description'] ?? '',
                'CALL TO ACTION' => $facebook['call_to_action'] ?? '',
                'MESSAGE ' => $facebook['message'] ?? '',
                'PRIMARY IMAGE' => $facebook['primary_image'] ?? '',
                'INTEREST ID' => $facebook['interest']['id'] ?? '',
                'INTEREST NAME' => $facebook['interest']['name'] ?? '',

                'SHOPIFY URL' => $shopify_url,
                'X-Shopify-Access-Token' => $shopify_token,
                // 'SHOPIFY URL' => $workflow->configuration['shopify_store'] ?? null,
                // 'X-Shopify-Access-Token' => $shopifyAccessToken,
                'FACEBOOK ACCESS TOKEN' => $facebookToken,
                'IMAGE AD'=> true,
                'ACT ID' => $accountId,
                'PAGE ID' => $pageId,
                // 'FACEBOOK ACCESS TOKEN' => $facebookAccessToken,
                // 'ACT ID' => $workflow->configuration['meta_ad_account'] ?? null,
                // 'PAGE ID' =>$fbAdData->advertiser_name $workflow->configuration['page_id'] ?? null,
            ]
        ];
        $payload = $this->nullsToEmptyStrings($payload);

        try {
            $response = Http::post('https://ricom.app.n8n.cloud/webhook/publish', $payload);
            $n8nResponse = $response->json();
            Log::info('N8N publishing triggered (job)', [
                'workflow_id' => $workflow->id,
                'payload' => $payload,
                'n8n_response' => $n8nResponse,
            ]);
            CheckN8NPublishStatusJob::dispatch($workflow->id);
            if (isset($n8nResponse['error']) && $n8nResponse['error']) {
                $workflow->update([
                    'error_message' => $n8nResponse['error'],
                    'status' => 'failed',
                ]);
                return;
            }
            // if (isset($n8nResponse['message'])) {
            //     $workflow->update([
            //         'error_message' => $n8nResponse['message'],
            //         'status' => 'failed',
            //     ]);
            //     return;
            // }
            // Dispatch polling job
            
        } catch (\Exception $e) {
            Log::error('Failed to trigger N8N publishing (job)', [
                'workflow_id' => $workflow->id,
                'error' => $e->getMessage(),
            ]);
            $errorBody = $e->response?->json();
            $workflow->update([
                'error_message' =>$errorBody['message'] ?? $e->getMessage(),
                'status' => 'failed',
            ]);
        }
    }

    private function nullsToEmptyStrings($data)
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = $this->nullsToEmptyStrings($value);
            }
            return $data;
        }
        return $data === null ? '' : $data;
    }
} 