<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseController;
use App\Http\Requests\FbAdData\StoreFbAdDataRequest;
use App\Models\FbAdData;
use App\Models\Workflow;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FbAdDataController extends BaseController
{
    /**
     * Store FB ad data from Chrome plugin and auto-create workflow
     */
    public function store(StoreFbAdDataRequest $request)
    {
        try {
            $user = auth()->user();
            
            // Validate user can create workflow
            if (!$this->canUserCreateWorkflow($user)) {
                return $this->validationErrorResponse([
                    'insufficient_credits' => !$user->hasCredits(),
                    // 'missing_shopify' => !$user->hasActiveShopifyConnection(),
                    // 'missing_meta' => !$user->hasActiveFacebookConnection(),
                    // 'daily_limit_reached' => !$user->canCreateWorkflow(),
                ], 'Cannot create workflow');
            }

            DB::beginTransaction();

            // Create workflow
            $workflow = Workflow::create([
                'user_id' => $user->id,
                'type' => 'content_generation',
                'status' => 'processing',
                'language' => $user->default_language ?? 'en',
                'source_url' => $request->source_url,
                'configuration' => [
                    'auto_created' => true,
                    'shopify_publish' => $user->auto_publish_shopify,
                    'meta_publish' => $user->auto_publish_meta,
                    'shopify_store' => $user->shopifyConnection?->metadata['shop_domain'] ?? null,
                    'meta_ad_account' => $user->facebookConnection?->metadata['ad_account_id'] ?? null,
                ],
                'started_at' => now(),
            ]);

            // Create FB ad data
            $fbAdData = FbAdData::create([
                'workflow_id' => $workflow->id,
                'headline' => $request->headline,
                'primary_text' => $request->primary_text,
                'description' => $request->description,
                'media_type' => $request->media_type,
                'media_urls' => $request->media_urls,
                'landing_url' => $request->landing_url,
                'advertiser_name' => $request->advertiser_name,
                'source_url' => $request->source_url,
                'scraped_data' => $request->scraped_data,
            ]);

            // Deduct credits
            $user->deductCredits(1);

            DB::commit();

            // Trigger N8N workflow (this would be a background job in production)
            $this->triggerN8NWorkflow($workflow);

            return $this->createdResponse([
                'workflow_id' => $workflow->id,
                'status' => $workflow->status,
                'estimated_completion' => '2-3 minutes',
                'credits_remaining' => $user->credits,
            ], 'FB ad data saved and workflow created');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating FB ad data workflow', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->serverErrorResponse('Failed to process FB ad data');
        }
    }

    /**
     * Get FB ad data for a specific workflow
     */
    public function getByWorkflow($workflowId)
    {
        $user = auth()->user();
        
        $workflow = Workflow::where('user_id', $user->id)
            ->with('fbAdData')
            ->findOrFail($workflowId);

        return $this->successResponse([
            'workflow' => $workflow,
            'fb_ad_data' => $workflow->fbAdData,
        ], 'FB ad data retrieved');
    }

    /**
     * Get all FB ad data for user with filtering
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        
        $query = FbAdData::whereHas('workflow', function ($q) use ($user) {
            $q->where('user_id', $user->id);
        })->with('workflow');

        // Apply filters
        if ($request->has('media_type')) {
            $query->where('media_type', $request->media_type);
        }

        if ($request->has('processed')) {
            if ($request->processed === 'true') {
                $query->whereNotNull('processed_at');
            } else {
                $query->whereNull('processed_at');
            }
        }

        $perPage = $request->get('per_page', 10);
        $fbAdData = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return $this->paginatedResponse($fbAdData, 'FB ad data retrieved');
    }

    /**
     * Get FB ad data statistics
     */
    public function stats()
    {
        $user = auth()->user();
        
        $stats = [
            'total_ads' => FbAdData::whereHas('workflow', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })->count(),
            
            'by_media_type' => FbAdData::whereHas('workflow', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })->selectRaw('media_type, COUNT(*) as count')
              ->groupBy('media_type')
              ->pluck('count', 'media_type'),
            
            'processed_vs_unprocessed' => [
                'processed' => FbAdData::whereHas('workflow', function ($q) use ($user) {
                    $q->where('user_id', $user->id);
                })->whereNotNull('processed_at')->count(),
                'unprocessed' => FbAdData::whereHas('workflow', function ($q) use ($user) {
                    $q->where('user_id', $user->id);
                })->whereNull('processed_at')->count(),
            ],
            
            'today_created' => FbAdData::whereHas('workflow', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })->whereDate('created_at', today())->count(),
        ];

        return $this->successResponse($stats, 'FB ad data statistics retrieved');
    }

    /**
     * Check if user can create workflow (Phase 1: Content Generation)
     */
    private function canUserCreateWorkflow(User $user): bool
    {
        return $user->hasCredits();
        // Only credits required for content generation
        // Shopify/Meta connections required later for publishing
    }

    /**
     * Check if user can publish to platforms (Phase 2: Publishing)
     */
    private function canUserPublishToPlatforms(User $user): bool
    {
        return $user->hasActiveShopifyConnection() && 
               $user->hasActiveFacebookConnection();
    }

    /**
     * Publish workflow to platforms (Phase 2)
     */
    public function publishToPlatforms($workflowId)
    {
        try {
            $user = auth()->user();
            $workflow = Workflow::where('user_id', $user->id)
                ->with('fbAdData')
                ->findOrFail($workflowId);

            // Check if workflow is ready for publishing
            if ($workflow->status !== 'content_generated') {
                return $this->validationErrorResponse([], 'Workflow must have generated content before publishing');
            }

            // Validate platform connections
            if (!$this->canUserPublishToPlatforms($user)) {
                return $this->validationErrorResponse([
                    'missing_shopify' => !$user->hasActiveShopifyConnection(),
                    'missing_meta' => !$user->hasActiveFacebookConnection(),
                ], 'Cannot publish to platforms - missing connections');
            }

            // Update workflow status
            $workflow->update([
                'status' => 'publishing',
                'configuration' => array_merge($workflow->configuration ?? [], [
                    'shopify_store' => $user->shopifyConnection?->metadata['shop_domain'] ?? null,
                    'meta_ad_account' => $user->facebookConnection?->metadata['ad_account_id'] ?? null,
                ])
            ]);

            // Trigger N8N publishing workflow
            $this->triggerN8NPublishingWorkflow($workflow);

            return $this->successResponse([
                'workflow_id' => $workflow->id,
                'status' => $workflow->status,
                'estimated_completion' => '1-2 minutes',
            ], 'Publishing to platforms started');

        } catch (\Exception $e) {
            Log::error('Error publishing workflow to platforms', [
                'workflow_id' => $workflowId,
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return $this->serverErrorResponse('Failed to publish to platforms');
        }
    }

    /**
     * Trigger N8N content generation workflow (Phase 1)
     */
    private function triggerN8NWorkflow(Workflow $workflow): void
    {
        // This would be a background job in production
        // For now, just log the workflow creation
        Log::info('N8N content generation workflow triggered', [
            'workflow_id' => $workflow->id,
            'user_id' => $workflow->user_id,
            'fb_ad_data_id' => $workflow->fbAdData->id,
            'phase' => 'content_generation',
        ]);
        
        // TODO: Implement actual N8N webhook call for content generation
        // dispatch(new TriggerN8NContentGenerationJob($workflow));
    }

    /**
     * Trigger N8N publishing workflow (Phase 2)
     */
    private function triggerN8NPublishingWorkflow(Workflow $workflow): void
    {
        Log::info('N8N publishing workflow triggered', [
            'workflow_id' => $workflow->id,
            'user_id' => $workflow->user_id,
            'phase' => 'platform_publishing',
        ]);
        
        // TODO: Implement actual N8N webhook call for publishing
        // dispatch(new TriggerN8NPublishingJob($workflow));
    }
} 