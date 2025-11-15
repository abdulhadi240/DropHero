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
use App\Jobs\CheckN8NPublishStatusJob;

class FetchN8NContentJob implements ShouldQueue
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

        $response = Http::asForm()->post('https://ricom.app.n8n.cloud/webhook/fetch-data', [
            'run_id' => $workflow->id,
        ]);
        $data = $response->json();

        // 1. Convert all nulls to empty strings recursively
        $data = $this->nullsToEmptyStrings($data);

        Log::info('Polled N8N fetch-data', ['workflow_id' => $workflow->id, 'n8n_response' => $data]);

        // 2. If error present, save to workflow and set status to failed
        if (isset($data['error']) && $data['error']) {
            $workflow->update([
                'error_message' => $data['error'],
                'status' => 'failed',
            ]);
            return;
        }

        // 3. Handle detailed status response (array format) - same as publish status
        if (is_array($data) && !empty($data)) {
            $statusData = $data[0] ?? $data; // Handle array response format
             $workflow->update([
                    'generated_content' => $data,
                ]);
            CheckN8NPublishStatusJob::dispatch($workflow->id);
            // Update detailed status
            $workflow->updateDetailedStatus($statusData);
            
            // Check if content creation is finished (this is what we're primarily waiting for)
            if ($workflow->isContentCreationFinished()) {
                $workflow->update([
                    // 'result_data' => $data,
                    'type' => 'content_generation',
                    'result_data' => null,
                    'status' => 'completed',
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
        } else if (isset($data['status']) && $data['status'] === 'completed') {
            // Fallback for old format
            $workflow->update([
                // 'result_data' => $data['result'] ?? $data,
                'type' => 'content_generation',
                'result_data' => null,
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        }

        // 4. Continue polling if not finished and attempts remaining
        // Todo: Update the logic
        // if ($this->attempts() < $this->tries) {
        //     // Re-dispatch with delay (exponential backoff)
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