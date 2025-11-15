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
    public $shopifyDomain;

    public function __construct($workflowId, $shopifyDomain)
    {
        $this->workflowId = $workflowId;
        $this->shopifyDomain = $shopifyDomain;
    }

    public function handle()
    {
        $workflow = Workflow::with('fbAdData', 'user.oauthConnections')->find($this->workflowId);

        if (!$workflow || !$workflow->fbAdData) {
            Log::error('No FB ad data found for workflow', ['workflow_id' => $this->workflowId]);
            return;
        }

        $user = $workflow->user;

        $shopifyConnection = $user->oauthConnections()->where('provider', 'shopify')->where('metadata->shop_domain', $this->shopifyDomain)
             ->first();

        if ($shopifyConnection) {
            $shopifyConnection->makeVisible(['access_token']); // unhide only for this instance
            $shopifyToken = $shopifyConnection->access_token;
        } else {
            $shopifyToken = optional($user->shopifyConnection)->makeVisible(['access_token'])->access_token ?? null;
        }
        $shopifyAccessToken = null;

        try {
           $shopifyAccessToken = $shopifyToken;
            // Log::info($shopifyAccessToken ? 'Shopify token found' : 'Shopify token not found', [
            //     'user_id' => $user->id,
            //     'workflow_id' => $workflow->id,
            //     'shopify_access_token' => $shopifyAccessToken ?? null, 
            // ]);
        } catch (DecryptException $e) {
            Log::error("Failed to decrypt Shopify token", [
                'user_id' => $user->id,
                'workflow_id' => $workflow->id,
                'error' => $e->getMessage(),
            ]);
        }

        $metaConnection = $user->oauthConnections()->where('provider', 'meta_ad')->first();
        $metaAccessToken = null;
        if ($metaConnection && $metaConnection->access_token) {
            try {
                $metaConnection->makeVisible(['access_token']);
                $metaAccessToken = $metaConnection->access_token;
                // Log::info($metaAccessToken ? 'Meta token found' : 'Meta token not found', [
                //     'user_id' => $user->id,
                //     'workflow_id' => $workflow->id,
                //     'meta_access_token' => $metaAccessToken ?? null, 
                // ]);
            } catch (DecryptException $e) {
                Log::error("Failed to decrypt Meta token", [
                    'user_id' => $user->id,
                    'workflow_id' => $workflow->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $metaToken = $metaAccessToken;
        $config = $workflow->configuration ?? [];
        $metaMetadata = $metaConnection->metadata ?? [];
        $selectedAdAccount = $config['meta_ad_account'] ?? null;
        $pixelId = null;

        Log::info('Looking up Pixel for Ad Account', [
            'workflow_id' => $workflow->id,
            'selected_ad_account' => $selectedAdAccount,
            'meta_metadata' => $metaMetadata,
        ]);

        if (!empty($metaMetadata['businesses']) && $selectedAdAccount) {
            foreach ($metaMetadata['businesses'] as $business) {
                foreach ($business['ad_accounts'] as $adAcc) {
                    if ($adAcc['id'] === $selectedAdAccount || $adAcc['account_id'] === $selectedAdAccount){

                        Log::info('Matched Ad Account in Business Metadata', [
                            'workflow_id' => $workflow->id,
                            'matched_account' => $adAcc,
                        ]);
                        $pixelId = $adAcc['pixels'][0]['id'] ?? null;

                        Log::info('Pixel Lookup Result', [
                            'workflow_id' => $workflow->id,
                            'pixel_id_found' => $pixelId,
                            'pixels_list' => $adAcc['pixels'] ?? [],
                        ]);
                        break 2; // stop looping once found
                    }
                }
            }
        }

        // If pixel does not exist, return empty string instead of null
        $pixelId = $pixelId ?? '';
        Log::info('Final Pixel ID for Publish Step', [
            'workflow_id' => $workflow->id,
            'pixel_id' => $pixelId,
        ]);

        Log::info('Meta config loaded for publishing job', [
            'workflow_id' => $workflow->id,
            'config' => $config,
            'meta_ad_account_raw' => $config['meta_ad_account'] ?? null,
            'meta_page_id_raw' => $config['meta_page_id'] ?? null,
        ]);
        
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
                'IMAGE 1 ' => $shopify['images'][0] ?? '',
                'IMAGE 2 ' => $shopify['images'][1] ?? '',
                'IMAGE 3 ' => $shopify['images'][2] ?? '',
                
                'HEADLINE' => $facebook['headline'] ?? '',
                'DESCRIPTION ' => $facebook['description'] ?? '',
                'CALL TO ACTION' => $facebook['call_to_action'] ?? '',
                'MESSAGE ' => $facebook['message'] ?? '',
                'PRIMARY IMAGE' => $facebook['primary_image'] ?? '',
                'INTEREST ID' => $facebook['interest']['id'] ?? '',
                'INTEREST NAME' => $facebook['interest']['name'] ?? '',

                'SHOPIFY URL' => $workflow->configuration['shopify_store'] ?? null,
                'X-Shopify-Access-Token' => $shopifyAccessToken,

                'IMAGE AD'=> "TRUE",
                'FACEBOOK ACCESS TOKEN' => $metaToken,
                'ACT ID' => $config['meta_ad_account'],
                'PAGE ID' => $config['meta_page_id'],
                'RUN ID' => $workflow->id,
                'PIXEL_ID' => $pixelId,
            ]
        ];
        $payload = $this->nullsToEmptyStrings($payload);

        try {
            $response = Http::post('https://ricom.app.n8n.cloud/webhook/publish', $payload);
            $n8nResponse = $response->json();

            if (empty($n8nResponse)) {
                $workflow->update([
                    'error_message' => 'n8n sent empty response or not responded (Tracked By BE)',
                    'type' => 'content_generation',
                    'status' => 'completed',
                ]);
                return;
            }
            
            Log::info('N8N publishing triggered (job)', [
                'workflow_id' => $workflow->id,
                'payload' => $payload,
                'n8n_response' => $n8nResponse,
            ]);

            if (isset($n8nResponse['error']) && $n8nResponse['error']) {
                $workflow->update([
                    'error_message' => $n8nResponse['error'],
                    'status' => 'failed',
                ]);
                return;
            }

            if ($response->successful()) {
                CheckN8NPublishStatusJob::dispatch($workflow->id);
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

            // If N8N never responded (network/timeout), DO NOT mark failed
            if (!method_exists($e, 'response') || !$e->response) {
                return; // no failure state, publishing not actually attempted
            }
            $errorBody = $e->response()->json();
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

    public function failed(\Throwable $exception)
    {
        Workflow::where('id', $this->workflowId)
            ->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);
    }
} 