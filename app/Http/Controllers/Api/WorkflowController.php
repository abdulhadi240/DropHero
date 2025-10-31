<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseController;
use App\Models\Workflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;


class WorkflowController extends BaseController
{
    /**
     * Get all workflows for authenticated user
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        
        $query = Workflow::where('user_id', $user->id)
            ->where('status', '!=', 'failed')->with('fbAdData')
            ->orderBy('created_at', 'desc');

        // Apply status filter
        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // Apply type filter
        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        if ($request->has('is_generated')) {
            $isGenerated = filter_var($request->is_generated, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($isGenerated === true) {
                $query->whereNotNull('generated_content');
            } elseif ($isGenerated === false) {
                $query->whereNull('generated_content');
            }
        }

        $perPage = $request->get('per_page', 10);
        $workflows = $query->paginate($perPage);

        return $this->paginatedResponse($workflows, 'Workflows retrieved successfully');
    }

    /**
     * Get specific workflow by ID
     */
    public function show($id)
    {
        $user = auth()->user();
        
        $workflow = Workflow::where('user_id', $user->id)
            ->with('fbAdData')
            ->findOrFail($id);

        return $this->successResponse([
            'workflow' => $workflow,
        ], 'Workflow retrieved successfully');
    }

    /**
     * Get workflow statistics
     */
    public function stats()
    {
        $user = auth()->user();
        
        $stats = [
            'total_workflows' => Workflow::where('user_id', $user->id)->count(),
            
            'by_status' => Workflow::where('user_id', $user->id)
                ->selectRaw('status, COUNT(*) as count')
                ->groupBy('status')
                ->pluck('count', 'status'),
            
            'by_type' => Workflow::where('user_id', $user->id)
                ->selectRaw('type, COUNT(*) as count')
                ->groupBy('type')
                ->pluck('count', 'type'),
            
            'today_created' => Workflow::where('user_id', $user->id)
                ->whereDate('created_at', today())
                ->count(),
            
            'this_week' => Workflow::where('user_id', $user->id)
                ->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])
                ->count(),
            
            'this_month' => Workflow::where('user_id', $user->id)
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->count(),
            
            'average_processing_time' => $this->getAverageProcessingTime($user->id),
        ];

        return $this->successResponse($stats, 'Workflow statistics retrieved successfully');
    }

    /**
     * Delete workflow
     */
    public function destroy($id)
    {
        $user = auth()->user();
        
        $workflow = Workflow::where('user_id', $user->id)->findOrFail($id);
        
        // Only allow deletion of pending or failed workflows
        if (!in_array($workflow->status, ['pending', 'failed'])) {
            return $this->validationErrorResponse([], 'Cannot delete workflow that is processing or completed');
        }

        $workflow->delete();

        return $this->successResponse(null, 'Workflow deleted successfully');
    }

    /**
     * Manually poll N8N fetch-data for content generation (rate-limited)
     */
    public function pollN8NContent($id)
    {
        $user = auth()->user();
        $workflow = Workflow::where('user_id', $user->id)->findOrFail($id);
        $response = Http::asForm()->post('https://ricom.app.n8n.cloud/webhook/fetch-data', [
            'run_id' => $workflow->id,
        ]);
        return $this->successResponse($response->json(), 'N8N fetch-data polled');
    }

    /**
     * Manually poll N8N status for publishing (rate-limited)
     */
    public function pollN8NPublish($id)
    {
        // Todo: add limit for a workflow and show error messages
        $user = auth()->user();
        $workflow = Workflow::where('user_id', $user->id)->findOrFail($id);
        $response = Http::asForm()->post('https://ricom.app.n8n.cloud/webhook/status', [
            'run_id' => $workflow->id,
        ]);
        $json = $response->json();
        // Ensure data exists and is an array
       if (!empty($json[0]) && is_array($json[0])) {
            $n8nStatus = $json[0];

            // \Log::info('N8N Status Data:', $n8nStatus);

            $workflow->update([
                'detailed_status'             => $n8nStatus,
                'content_creation_status'    => $n8nStatus['content_creation'] ?? 'In_Progress',
                'shopify_creation_status'    => $n8nStatus['shopify creation'] ?? 'false',
                'facebook_ad_single_status'  => $n8nStatus['facebook ad (single)'] ?? 'false',
                'facebook_ad_carousel_status'=> $n8nStatus['facebook ad (carasoul)'] ?? 'false',
                'facebook_ad_slideshow_status'=> $n8nStatus['facebook ad (slideshow)'] ?? 'false',
                'facebook_ad_video_status'   => $n8nStatus['facebook ad (video)'] ?? 'false',
                'images_status'              => $n8nStatus['images'] ?? 'false',
                'scraping_status'            => $n8nStatus['scraping websites'] ?? 'false',
                'content_saved_status'       => $n8nStatus['content saved'] ?? 'false',
                'docs_url'                   => $n8nStatus['docs'] ?? null,
            ]);
        }

        $detailedStatus = is_string($workflow->detailed_status)
            ? json_decode($workflow->detailed_status, true)
            : $workflow->detailed_status;

        $data = array_merge($detailedStatus, [
            'status' => $workflow->status,
            'type'   => $workflow->type,
        ]);

        // return $this->successResponse($response->json(), 'N8N publish status polled');
        return $this->successResponse($data, 'N8N publish status polled');
    }

    /**
     * Calculate average processing time for completed workflows
     */
    private function getAverageProcessingTime(int $userId): ?string
    {
        $completedWorkflows = Workflow::where('user_id', $userId)
            ->where('status', 'completed')
            ->whereNotNull('started_at')
            ->whereNotNull('completed_at')
            ->get();

        if ($completedWorkflows->isEmpty()) {
            return null;
        }

        $totalSeconds = $completedWorkflows->sum(function ($workflow) {
            return $workflow->started_at->diffInSeconds($workflow->completed_at);
        });

        $averageSeconds = $totalSeconds / $completedWorkflows->count();

        // Format as human readable
        if ($averageSeconds < 60) {
            return round($averageSeconds) . ' seconds';
        } elseif ($averageSeconds < 3600) {
            return round($averageSeconds / 60, 1) . ' minutes';
        } else {
            return round($averageSeconds / 3600, 1) . ' hours';
        }
    }
} 