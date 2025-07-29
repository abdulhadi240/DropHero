<?php

namespace App\Http\Controllers\Api;
use App\Http\Controllers\Api\BaseController;
use Illuminate\Http\Request;
use App\Models\Workflow;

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
                'message' => 'Workflow not found.',
            ], 404);
        }

        $workflow->update([
            'status' => $json['status'] ?? 'completed',
            'generated_content' => $resultData,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Workflow Data Processed and Saved Successfully.',
            'workflow_id' => $workflow->id,
        ]);
    }

}
