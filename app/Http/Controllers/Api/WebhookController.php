<?php

namespace App\Http\Controllers\Api;
use App\Http\Controllers\Api\BaseController;
use Illuminate\Http\Request;
use App\Models\Workflow;
use App\Models\WebhookLog;
use App\Jobs\CheckN8NPublishStatusJob;

class WebhookController extends BaseController
{
    public function handleN8NWebhook(Request $request)
    {
        $json = $request->all();

        $resultData = data_get($json, 'result_data', []);
        $workflow = Workflow::find($json['workflow_id']);

        if (! $workflow) {
            return response()->json([
                'success' => false,
                'message' => 'Workflow Not Found.',
            ], 404);
        }

        $workflow->update([
            'status' => $json['status'] ?? 'completed',
            'generated_content' => $resultData,
        ]);

        // WebhookLog::create([
        //     'provider' => 'N8N',
        //     'url' => $request->fullUrl(),
        //     'payload' => $json,
        // ])->source()->associate($workflow)->save();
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

}
