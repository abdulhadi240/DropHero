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

class CheckN8NPublishStatusJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $workflowId;
    public $tries = 10;
    public $backoff = [10, 30, 60, 120, 300]; // Exponential backoff in seconds

    public function __construct($workflowId)
    {
        $this->workflowId = $workflowId;
    }

    public function handle()
    {
        $workflow = Workflow::find($this->workflowId);
        if (!$workflow) return;

        $response = Http::asForm()->post('https://ricom.app.n8n.cloud/webhook/status', [
            'run_id' => $workflow->id,
        ]);
        $data = $response->json();

        // 1. Convert all nulls to empty strings recursively
        $data = $this->nullsToEmptyStrings($data);

        if (empty($data)) {
            Log::warning('Empty response from N8N webhook', [
                'workflow_id' => $workflow->id,
                'raw_body' => $response->body(), // helpful for debugging
                'status_code' => $response->status(),
            ]);

            $workflow->update([
                'detailed_status' => null,
                'content_creation_status' =>'In Progress',
                'shopify_creation_status' => 'false',
                'facebook_ad_single_status' => 'false',
                'facebook_ad_carousel_status' => 'false',
                'facebook_ad_slideshow_status' => 'false',
                'facebook_ad_video_status' => 'false',
                'images_status' => 'false',
                'scraping_status' => 'false',
                'content_saved_status' => 'false',
                'docs_url' => null,
            ]);

            return;
        }

        Log::info('Polled N8N publish status', ['workflow_id' => $workflow->id, 'n8n_response' => $data]);

        // 2. If error present, save to workflow and set status to failed
        if (isset($data['error']) && $data['error']) {
            $workflow->update([
                'error_message' => $data['error'],
                'status' => 'failed',
            ]);
            return;
        }

        // 3. Handle detailed status response (array format)
        if (is_array($data) && !empty($data)) {
            $statusData = $data[0] ?? $data; // Handle array response format
            
            // Update detailed status
            $workflow->updateDetailedStatus($statusData);
            
            // Check if content creation is finished (this is what we're primarily waiting for)
            if ($workflow->isContentCreationFinished()) {
                $workflow->update([
                    // 'result_data' => $data,
                    'result_data' => null,
                    'status' => 'content_generated', // Mark as content generated, not fully completed
                    'completed_at' => now(),
                ]);
                Log::info('Content creation finished for workflow', ['workflow_id' => $workflow->id]);
                return;
            }
            
            // If we have any finished steps, continue polling
            if ($workflow->hasAnyStepFinished()) {
                Log::info('Some steps finished, continuing to poll', [
                    'workflow_id' => $workflow->id,
                    'progress' => $workflow->getProgressPercentage() . '%'
                ]);
            }
        }

        // 4. Continue polling if not finished and attempts remaining
        // if ($this->attempts() < $this->tries) {
        //     self::dispatch($workflow->id)->delay(now()->addSeconds($this->backoff[min($this->attempts(), count($this->backoff)-1)]));
        // } else {
        //     $workflow->update(['status' => 'failed']);
        // }
    }

    /**
     * Recursively convert all nulls in an array to empty strings
     */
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