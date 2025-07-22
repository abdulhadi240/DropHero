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
        Log::info('Polled N8N publish status', ['workflow_id' => $workflow->id, 'n8n_response' => $data]);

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
} 