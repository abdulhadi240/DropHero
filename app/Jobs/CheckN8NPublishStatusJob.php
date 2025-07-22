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

        Log::info('Polled N8N publish status', ['workflow_id' => $workflow->id, 'n8n_response' => $data]);

        // 2. If error present, save to workflow and set status to failed
        if (isset($data['error']) && $data['error']) {
            $workflow->update([
                'error_message' => $data['error'],
                'status' => 'failed',
            ]);
            return;
        }

        if (isset($data['status']) && $data['status'] === 'completed') {
            $workflow->update([
                'result_data' => $data['result'] ?? $data,
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        } else if ($this->attempts() < $this->tries) {
            self::dispatch($workflow->id)->delay(now()->addSeconds($this->backoff[min($this->attempts(), count($this->backoff)-1)]));
        } else {
            $workflow->update(['status' => 'failed']);
        }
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