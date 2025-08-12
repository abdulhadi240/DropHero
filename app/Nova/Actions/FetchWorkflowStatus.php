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

            // Extract the first status object from the "data" array
            $n8nStatus = $n8nStatusResponse['data'][0] ?? [];

            $updateData = [
                'content_creation_status'      => $n8nStatus['content_creation'] ?? 'In_Progress',
                'shopify_creation_status'      => $n8nStatus['shopify creation'] ?? 'false',
                'facebook_ad_single_status'    => $n8nStatus['facebook ad (single)'] ?? 'false',
                'facebook_ad_carousel_status'  => $n8nStatus['facebook ad (carasoul)'] ?? 'false',
                'facebook_ad_slideshow_status' => $n8nStatus['facebook ad (slideshow)'] ?? 'false',
                'facebook_ad_video_status'     => $n8nStatus['facebook ad (video)'] ?? 'false',
                'images_status'                => $n8nStatus['images'] ?? 'false',
                'scraping_status'              => $n8nStatus['scraping websites'] ?? 'false',
                'content_saved_status'         => $n8nStatus['content saved'] ?? 'false',
                'docs_url'                     => $n8nStatus['docs'] ?? null,
            ];

            // Check if shopify_creation_status is FINISHED → set main status to completed
            // if (($n8nStatus['shopify creation']) === 'FINISHED') {
            //     $updateData['status'] = 'completed'; 
            // }

            // Update workflow
            $workflow->update($updateData);

        } catch (\Exception $e) {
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
