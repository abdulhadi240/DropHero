<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseController;
use App\Http\Requests\FbAdData\StoreFbAdDataRequest;
use App\Models\FbAdData;
use App\Models\Workflow;
use App\Models\User;
use App\Models\UserDrop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use App\Jobs\FetchN8NContentJob;
use App\Jobs\CheckN8NPublishStatusJob;
use App\Jobs\TriggerN8NContentJob;
use App\Jobs\TriggerN8NPublishingJob;
use Illuminate\Support\Facades\Auth;

class FbAdDataController extends BaseController
{
    /**
     * Store FB ad data from Chrome plugin and auto-create workflow
     */
    public function store(StoreFbAdDataRequest $request)
    {
        try {
            // $user = $request->user(); 
            $user = auth()->user();

            if (!$user->drop_expiry_date || now()->greaterThan($user->drop_expiry_date)) {
                return $this->validationErrorResponse([
                    'drop_expired' => true,
                ], 'Your drops have expired. Please purchase a subscription to continue.');
            }

            if (!$user->hasCredits(1)) {
                return $this->validationErrorResponse([
                    'insufficient_credits' => true,
                ], 'You do not have enough credits. Ad Creation & Content generation will not proceed.');
            }
            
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
                    'meta_ad_account' => $user->facebookConnection?->metadata['meta_ad_account'] ?? null,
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

            UserDrop::create([
                'user_id' => $user->id,
                'transaction_id' => null,
                'transaction_type' => 'debit',
                'amount' => 1,
                'drops_balance' => $user->credits - 1,
                'remark' => "Deducted For - " . $fbAdData->headline,
            ]);

            // Deduct credits
            $user->deductCredits(1);

            DB::commit();

            // Dispatch job to handle n8n content generation and polling
            TriggerN8NContentJob::dispatch($workflow->id);
            CheckN8NPublishStatusJob::dispatch($workflow->id);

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
        $user = $request->user(); 
        if (!$user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        // \Log::info('User retrieved in controller', ['user' => $user]);
        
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

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('headline', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('advertiser_name', 'like', "%{$search}%")
                ->orWhere('primary_text', 'like', "%{$search}%");
            });
        }

        if ($request->has('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->has('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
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
    public function publishToPlatforms(Request $request, $workflowId)
    {
        try {
            $user = $request->user();
            $workflow = Workflow::where('user_id', $user->id)->with('fbAdData')->findOrFail($workflowId);

            // Check if workflow is ready for publishing
            if ($workflow->status !== 'completed' && $workflow->type === 'content_generation') {
                return $this->validationErrorResponse([], 'Workflow must have generated content before publishing');
            }

            if ($workflow->status === 'processing' && $workflow->type === 'ad_creation') {
                return $this->validationErrorResponse([], 'Ad Generation Is Under Process');
            }

            if ($workflow->status === 'completed' && $workflow->type === 'ad_creation') {
                return $this->validationErrorResponse([], 'Ad Is Already Generated');
            }

            $hasShopify = $user->oauthConnections()->where('provider', 'shopify')->exists();

            $hasMeta = $user->oauthConnections()->where('provider', 'meta_ad')->exists();

            if (! $hasShopify) {
                return $this->validationErrorResponse([
                    'missing_connections' => ['shopify']
                ], 'You must connect your Shopify Account before publishing.');
            }

            if (! $hasMeta) {
                return $this->validationErrorResponse([
                    'missing_connections' => ['meta_ad']
                ], 'You must connect your Meta(Facebook) Ads Account before publishing.');
            }


            // Validate platform connections
            // if (!$this->canUserPublishToPlatforms($user)) {
            //     return $this->validationErrorResponse([
            //         'missing_shopify' => !$user->hasActiveShopifyConnection(),
            //         'missing_meta' => !$user->hasActiveFacebookConnection(),
            //     ], 'Cannot publish to platforms - missing connections');
            // }

            $shopifyStoreId = $request->input('shopify_store_id');

            if ($shopifyStoreId) {
                // If multiple shopify connections are stored in a table
                $shopifyStore = $user->oauthConnections()->where('provider', 'shopify')->where('provider_id', $shopifyStoreId)->first();

                if (!$shopifyStore) {
                    return $this->validationErrorResponse([], 'Selected Shopify store not found');
                }

                $shopifyDomain = $shopifyStore->metadata['shop_domain'] ?? null;
            } else {
                // Fallback to user's default shopify store
                $shopifyDomain = $user->shopifyConnection?->metadata['shop_domain'] ?? null;
            }

            // --- Fetch selected or default Meta Page ---
            $metaPageId = $request->input('meta_page_id');
            $metaAdAccountId = $request->input('meta_ad_account');

            // User's saved Meta data (already casted to array)
            $metaData = $user->metadata ?? [];

            // --- Verify user owns the requested Meta Page / Ad Account ---
            $validPageIds = $metaData['all_page_ids'] ?? [];
            $validAdAccounts = $metaData['all_ad_account_ids'] ?? [];

            // if ($metaPageId && !in_array($metaPageId, $validPageIds)) {
            //     return response()->json([
            //         'success' => false,
            //         'message' => 'Selected Meta Page does not belong to your connected account.',
            //     ], 422);
            // }

            // if ($metaAdAccountId && !in_array($metaAdAccountId, $validAdAccounts)) {
            //     return response()->json([
            //         'success' => false,
            //         'message' => 'Selected Meta Ad Account does not belong to your connected account.',
            //     ], 422);
            // }

            // Determine which Meta data to use
            $selectedMeta = [
                'page_id' => $metaPageId
                    ?? ($metaData['page_id'] ?? ($validPageIds[0] ?? null)),
                'ad_account' => $metaAdAccountId
                    ?? ($metaData['meta_ad_account'] ?? ($validAdAccounts[0] ?? null)),
            ];

            // Final validation before proceeding
            // if (empty($selectedMeta['page_id']) || empty($selectedMeta['ad_account'])) {
            //     return response()->json([
            //         'success' => false,
            //         'message' => 'No valid Meta Page or Ad Account found in your connection.',
            //     ], 422);
            // }

            // Update workflow status
            $workflow->update([
                'type' => 'shopify_product',
                'status' => 'processing',
                'configuration' => array_merge($workflow->configuration ?? [], [
                    'shopify_store' =>  $shopifyDomain,
                    // 'meta_ad_account' => $user->facebookConnection?->metadata['meta_ad_account'] ?? null,
                    'meta_ad_account' =>  $selectedMeta['ad_account'],
                    'meta_page_id' => $selectedMeta['page_id'],
                ])
            ]);

            // Dispatch job to handle n8n publishing and polling
            TriggerN8NPublishingJob::dispatch($workflow->id, $shopifyDomain, $selectedMeta);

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