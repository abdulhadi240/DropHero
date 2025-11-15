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
use App\Jobs\FetchN8NContentJob;
use App\Jobs\CheckN8NPublishStatusJob;

class TriggerN8NContentJob implements ShouldQueue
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
            'Image' => $fbAdData->media_type === 'image' ? ($fbAdData->media_urls[0] ?? null) : null,
            'Video' => $fbAdData->media_type === 'video' ? ($fbAdData->media_urls[0] ?? null) : null,
            'Text' => $fbAdData->headline,
            'Description' => $fbAdData->description,
            'Url' => $fbAdData->landing_url,
            'User_Product_Page' => $fbAdData->source_url,
            'language' => $workflow->language,
        ];
        $payload = $this->nullsToEmptyStrings($payload);

        try {
            $response = Http::post('https://ricom.app.n8n.cloud/webhook/generate-content', $payload);
            $n8nResponse = $response->json();

            Log::info('N8N content generation triggered (job)', [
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
            // Only dispatch publish checker if HTTP request succeeded
            if ($response->successful()) {
                CheckN8NPublishStatusJob::dispatch($workflow->id);
            }
            // Dispatch polling job
            // FetchN8NContentJob::dispatch($workflow->id);
            
        } catch (\Exception $e) {
            Log::error('Failed to trigger N8N content generation (job)', [
                'workflow_id' => $workflow->id,
                'error' => $e->getMessage(),
            ]);

            // If N8N NEVER RESPONDED (timeout / network / DNS / connection issue)
            if (!method_exists($e, 'response') || !$e->response()) {
                // Do NOT mark as failed. 
                // Content generation was never attempted by N8N.
                return;
            }
            // If N8N DID RESPOND with failure (4xx or 5xx)
            $errorBody = $e->response()->json();

            $workflow->update([
                'error_message' => $errorBody['message'] ?? $e->getMessage(),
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