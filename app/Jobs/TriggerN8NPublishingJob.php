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

        $fbAdData = $workflow->fbAdData;
        $payload = [
            'run_id' => $workflow->id,
            'language' => $workflow->language,
            'output' => [
                'TITLE' => $fbAdData->headline,
                'BODY HTML' => $fbAdData->description,
                'VENDOR' => $fbAdData->advertiser_name,
                'PRODUCT TYPE' => $workflow->configuration['product_type'] ?? null,
                'TAGS' => $workflow->configuration['tags'] ?? null,
                'PRICE' => $workflow->configuration['price'] ?? null,
                'IMAGE 1' => $fbAdData->media_urls[0] ?? null,
                'SHOPIFY URL' => $workflow->configuration['shopify_store'] ?? null,
                'X-Shopify-Access-Token' => $workflow->configuration['shopify_access_token'] ?? null,
                'FACEBOOK ACCESS TOKEN' => $workflow->configuration['meta_access_token'] ?? null,
                'ACT ID' => $workflow->configuration['meta_ad_account'] ?? null,
                'PAGE ID' => $workflow->configuration['meta_page_id'] ?? null,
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
            if (isset($n8nResponse['error']) && $n8nResponse['error']) {
                $workflow->update([
                    'error_message' => $n8nResponse['error'],
                    'status' => 'failed',
                ]);
                return;
            }
            // Dispatch polling job
            CheckN8NPublishStatusJob::dispatch($workflow->id);
        } catch (\Exception $e) {
            Log::error('Failed to trigger N8N publishing (job)', [
                'workflow_id' => $workflow->id,
                'error' => $e->getMessage(),
            ]);
            $workflow->update([
                'error_message' => $e->getMessage(),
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