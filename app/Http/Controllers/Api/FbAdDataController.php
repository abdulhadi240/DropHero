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
    public function fetchAdData(Request $request)
    {
        $request->validate([
            'search_term' => 'required|string|min:1',
            'page_ids' => 'nullable',
        ]);

        // // Extract ?id=<ad_id> from URL
        // parse_str(parse_url($request->ad_url, PHP_URL_QUERY), $query);
        // $adId = $query['id'] ?? null;

        // if (!$adId) {
        //     return response()->json([
        //         'success' => false,
        //         'message' => 'Invalid Ads Library URL. Could not extract Ad ID.',
        //     ], 400);
        // }

        // Call Meta Ads Library API
        $response = Http::get('https://graph.facebook.com/v23.0/ads_archive', [
            // 'ad_ids' => $adId,
            'search_terms' => $request['search_term'],
            'search_page_ids' => $request['page_ids'],
            'ad_type' => 'ALL',
            // 'limit' => 1,
            'ad_reached_countries' => ['BR', 'IN', 'GB', 'US', 'CA', 'AR', 'AU', 'AT', 'BE', 'CL', 'CN', 'CO', 'HR', 'DK', 'DO', 'EG',
             'FI', 'FR', 'DE', 'GR', 'HK', 'ID', 'IE', 'IL', 'IT', 'JP', 'JO', 'KW', 'LB', 'MY', 'MX', 'NL', 'NZ', 'NG', 'NO', 'PK', 'PA',
              'PE', 'PH', 'PL', 'RU', 'SA', 'RS', 'SG', 'ZA', 'KR', 'ES', 'SE', 'CH', 'TW', 'TH', 'TR', 'AE', 'VE', 'PT', 'LU', 'BG', 'CZ',
               'SI', 'IS', 'SK', 'LT', 'TT', 'BD', 'LK', 'KE', 'HU', 'MA', 'CY', 'JM', 'EC', 'RO', 'BO', 'GT', 'CR', 'QA', 'SV', 'HN', 'NI',
                'PY', 'UY', 'PR', 'BA', 'PS', 'TN', 'BH', 'VN', 'GH', 'MU', 'UA', 'MT', 'BS', 'MV', 'OM', 'MK', 'LV', 'EE', 'IQ', 'DZ', 'AL',
                 'NP', 'MO', 'ME', 'SN', 'GE', 'BN', 'UG', 'GP', 'BB', 'AZ', 'TZ', 'LY', 'MQ', 'CM', 'BW', 'ET', 'KZ', 'NA', 'MG', 'NC', 'MD',
                  'FJ', 'BY', 'JE', 'GU', 'YE', 'ZM', 'IM', 'HT', 'KH', 'AW', 'PF', 'AF', 'BM', 'GY','AM', 'MW', 'AG', 'RW', 'GG', 'GM', 'FO',
                   'LC', 'KY', 'BJ', 'AD', 'GD', 'VI', 'BZ', 'VC', 'MN', 'MZ', 'ML', 'AO', 'GF', 'UZ', 'DJ', 'BF', 'MC', 'TG', 'GL', 'GA', 'GI',
                    'CD', 'KG', 'PG', 'BT', 'KN', 'SZ', 'LS', 'LA', 'LI', 'MP', 'SR', 'SC', 'VG', 'TC', 'DM', 'MR', 'AX', 'SM', 'SL', 'NE', 'CG', 
                    'AI', 'YT', 'CV', 'GN', 'TM', 'BI', 'TJ', 'VU', 'SB', 'ER', 'WS', 'AS', 'FK', 'GQ', 'TO', 'KM', 'PW', 'FM', 'CF', 'SO', 'MH',
                     'VA', 'TD', 'KI', 'ST', 'TV', 'NR', 'RE','LR', 'ZW', 'CI', 'MM', 'AN', 'AQ', 'BQ', 'BV', 'IO', 'CX', 'CC', 'CK', 'CW', 'TF',
                      'GW', 'HM', 'XK', 'MS', 'NU', 'NF', 'PN', 'BL', 'SH', 'MF', 'PM', 'SX', 'GS', 'SS', 'SJ', 'TL', 'TK', 'UM', 'WF', 'EH'],
            'access_token' => config('meta.system_ad_token'),
            'fields' => implode(',', [
                'id',
                'page_id',
                'page_name',
                'ad_snapshot_url',
                'ad_creative_bodies',
                'ad_creative_link_titles',
                'ad_creative_link_captions',
                'ad_creative_link_descriptions',
                'ad_delivery_start_time',
                'ad_delivery_stop_time',
                'impressions',
                'delivery_by_region',
                'ad_creation_time',
                'bylines',
                'publisher_platforms'
            ])
        ]);

        if (!$response->ok()) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch data from Meta Ads Library.',
                'details' => $response->json()
            ], 500);
        }

        $data = $response->json()['data'] ?? [];

        if (empty($data)) {
            return response()->json([
                'success' => false,
                'message' => 'No ad found for this ID.'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'ad' => $data
        ]);
    }

    /**
     * Store FB ad data from Chrome plugin and auto-create workflow
     */
    public function store(StoreFbAdDataRequest $request)
    {   
        if (empty($request->scraped_data) || $request->scraped_data === 'null' || $request->scraped_data === null) {
            return $this->validationErrorResponse([
                'missing_scraped_data' => true,
            ], 'No scraped data was received or incorrect format. Please try again.');
        }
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
                ], 'You do not have enough drops. Ad Creation & Content generation will not proceed.');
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
            if (empty($workflowId) || in_array($workflowId, ['undefined', 'null'], true)) {
                return $this->validationErrorResponse([], 'Invalid workflow ID received.');
            }
            $user = $request->user();
            // 1. Validate request
            $validated = $request->validate([
                'meta_connection_id'   => 'required|integer|exists:oauth_connections,id',
                'shopify_connection_id' => 'required|integer|exists:oauth_connections,id',
                "account_id" => 'required|numeric',
                "page_id" => 'required|numeric',
            ], [
                'meta_connection_id.required'   => 'Meta Ads connection is required.',
                'meta_connection_id.exists'     => 'Selected Meta Ads connection does not exist.',
                'shopify_connection_id.required' => 'Shopify connection is required.',
                'shopify_connection_id.exists'   => 'Selected Shopify connection does not exist.',
                'account_id.required'             => 'Meta Ad Account is required.',
                'page_id.required'                => 'Meta Page is required.',
            ]);

            $hasMeta = $user->oauthConnections()->where('id', $validated['meta_connection_id'])->exists();
            $hasShopify = $user->oauthConnections()->where('id', $validated['shopify_connection_id'])->exists();

            if (! $hasMeta || ! $hasShopify) {
                return $this->validationErrorResponse([], 'Unauthorized Access: One or more connections do not belong to your account.');
            }

            // 2. Fetch workflow and verify ownership
            $workflow = Workflow::with('fbAdData')->findOrFail($workflowId);

            if ($workflow->user_id !== $user->id) {
                return $this->validationErrorResponse([], 'You are not authorized to access this workflow.');
            }

            //  3. Basic workflow status checks. Check if workflow is ready for publishing
            if ($workflow->status !== 'completed' && $workflow->type === 'content_generation') {
                return $this->validationErrorResponse([], 'Workflow must have generated content before publishing');
            }

            if ($workflow->status === 'processing' && $workflow->type === 'ad_creation') {
                return $this->validationErrorResponse([], 'Ad Generation Is Under Process');
            }

            if ($workflow->status === 'completed' && $workflow->type === 'ad_creation') {
                return $this->validationErrorResponse([], 'Ad Is Already Generated');
            }

            // 4. Load both OAuth connections
            $shopifyConnection = $user->oauthConnections()->where('provider', 'shopify')
                                ->where('id', $validated['shopify_connection_id'])->firstOrFail();

                $shopifyMetadata = $shopifyConnection->metadata ?? [];
                $shopifyDomain = $shopifyMetadata['shop_domain'] ?? null;

                if (empty($shopifyDomain)) {
                    return $this->validationErrorResponse([], 'Shopify store domain not found in connection metadata.');
                }

            $metaConnection = $user->oauthConnections()->where('provider', 'meta_ad')
                                ->where('id', $validated['meta_connection_id'])->firstOrFail();

            $metaData = $metaConnection->metadata ?? [];
            // ---- Extract Pages ----
            $pages = collect($metaData['businesses'] ?? [])->pluck('pages')->flatten(1)->pluck('id')
                    ->merge(collect($metaData['personal_account']['pages'] ?? [])->pluck('id'))->toArray();

            // ---- Extract Ad Accounts ----
            $adAccounts = collect($metaData['businesses'] ?? [])->pluck('ad_accounts')->flatten(1)->pluck('account_id')
                ->merge(collect($metaData['personal_account']['ad_accounts'] ?? [])->pluck('account_id'))->toArray();

            // ---- Validate FE-selected IDs ----
            if (! in_array($validated['page_id'], $pages)) {
                return $this->validationErrorResponse([], 'Selected Page does not belong to your connected Meta account.');
            }

            if (! in_array($validated['account_id'], $adAccounts)) {
                return $this->validationErrorResponse([], 'Selected Ad Account does not belong to your connected Meta account.');
            }

            //  5. Update workflow
            $workflow->update([
                'type' => 'shopify_product',
                'status' => 'processing',
                'configuration' => array_merge($workflow->configuration ?? [], [
                    'shopify_store' =>  $shopifyDomain,
                    'meta_ad_account' =>  $validated['account_id'],
                    'meta_page_id' => $validated['page_id'],
                ])
            ]);

            // 6. Dispatch job to handle n8n publishing and polling
            TriggerN8NPublishingJob::dispatch($workflow->id, $shopifyDomain);
            // 7. Respond success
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