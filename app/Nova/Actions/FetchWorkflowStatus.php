<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use App\Models\Workflow;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\Api\WorkflowController;

class FetchWorkflowStatus extends Action
{
    use InteractsWithQueue;
    use Queueable;
    public $name = 'Fetch Workflow Status';

    /**
     * Perform the action on the given models.
     *
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        if ($models->count() !== 1) {
            return Action::danger('Please Select Only One Workflow At A Time To Fetch The Status.');
        }

        $workflow = $models->first();

        try {
            // Directly call the controller method
            $controller = new WorkflowController();
            $response = $controller->pollN8NPublish($workflow->id);

            // If the controller returns a JsonResponse, convert to array
            $n8nStatusResponse = $response->getData(true);
            
            // 1. Permission denied or other error from controller
            if (isset($n8nStatusResponse['success']) &&  $n8nStatusResponse['success'] === false) {
                \Log::warning('Workflow fetch denied or failed (Action)', [
                    'workflow_id' => $workflow->id,
                    'response' => $n8nStatusResponse,
                ]);

                return Action::danger($n8nStatusResponse['message'] ?? 'Failed to update workflow.');
            }

            // 2. Extract the first status object from the "data" array
            $data = $n8nStatusResponse['data'] ?? [];

            if (isset($data[0]) && is_array($data[0])) {
                $n8nStatus = $data[0];
            } elseif (is_array($data) && !isset($data[0])) {
                $n8nStatus = $data;
            } else {
                $n8nStatus = [];
            }

            if (empty($n8nStatus) || !is_array($n8nStatus)) {
                \Log::warning('Empty N8N response(Action) - Skipping workflow update', [
                    'workflow_id' => $workflow->id,
                    'raw_response' => $n8nStatusResponse,
                ]);

                return Action::danger('N8N returned an empty response. No updates were made to this workflow.');
            }

            // ✅ Use model method as single point of update
            // $workflow->updateDetailedStatus($n8nStatus);

        } catch (\Exception $e) {
            \Log::error('Error updating workflow(Action)', [
                'workflow_id' => $workflow->id ?? null,
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return Action::danger("Error updating Workflow #{$workflow->id}: " . $e->getMessage());
        }

        return Action::message('Workflow status updated successfully.');

    }

    /**
     * Get the fields available on the action.
     *
     * @return array<int, \Laravel\Nova\Fields\Field>
     */
    public function fields(NovaRequest $request): array
    {
        return [];
    }
}
