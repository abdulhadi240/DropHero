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
use Spatie\Browsershot\Browsershot;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\DomCrawler\Crawler;

class FbAdDataController extends BaseController
{   
    public function fetchAdData(Request $request)
    {
        $request->validate([
            'url' => 'required|string|min:1',
            'instant_ad' => 'nullable|boolean',
        ]);

        $url = $request->url;
        //url must start correctly AND contain ?id=
        if (!str_starts_with($url, 'https://www.facebook.com/ads/library') || !str_contains($url, 'id=')
        ) {
            return response()->json([
                'success' => false,
                'error' => "Invalid URL",
                'message' => 'Only Facebook Ads Library URLs like https://www.facebook.com/ads/library/?id=... are allowed.',
            ], 422);
        }

        $shouldSave = $request->instant_ad == true;

        try {
            // 1️⃣ Get HTML content using Browsershot
            $htmlContent = Browsershot::url($url)->setChromePath('/usr/bin/google-chrome')->noSandbox()
                ->waitUntilNetworkIdle()->bodyHtml();

            // 2️⃣ Extract Ad Data
            $data = $this->extractAdData($htmlContent, $url);

            // 3️⃣ Save to DB if instant_ad = true
            if ($shouldSave) {
                return $this->storeFromScrape($data, $url);
            }

            // 4️⃣ Return response without saving
            return response()->json($data);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to scrape the ad.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    private function extractAdData($html, $url)
    {
        $crawler = new Crawler($html);

        // 1️⃣ Title / Advertiser Name
        $title = $crawler->filter('title')->count() ? $crawler->filter('title')->text() : '';
        $advertiserName = $crawler->filter('div._8nsi a span')->count()
            ? $crawler->filter('div._8nsi a span')->first()->text()
            : $title;

        // 2️⃣ Description / OG Tags
        $ogTags = [];
        $crawler->filter('meta[property^="og:"]')->each(function ($node) use (&$ogTags) {
            $ogTags[$node->attr('property')] = $node->attr('content');
        });

        $description = $ogTags['og:description'] ?? '';

        // 3️⃣ Ad Content
        $adContent = $crawler->filter('div.x78zum5.xdt5ytf.x5yr21d.xedcshv.x1t2pt76.xh8yej3 div._7jyr._a25-')->count()
            ? $crawler->filter('div.x78zum5.xdt5ytf.x5yr21d.xedcshv.x1t2pt76.xh8yej3 div._7jyr._a25-')->text()
            : '';

        // 4️⃣ Images
        $images = [];
        $crawler->filter('div.x78zum5.xdt5ytf.x5yr21d.xedcshv.x1t2pt76.xh8yej3 img')->each(function ($node) use (&$images) {
            $src = $node->attr('src');
            if ($src && !str_starts_with($src, 'data:image/')) {
                $images[] = [
                    'src' => $src,
                    'alt' => $node->attr('alt') ?? ''
                ];
            }
        });

        // 5️⃣ Videos
        $videos = [];
        $crawler->filter('video')->each(function ($node) use (&$videos) {
            $src = $node->attr('src');
            if ($src) $videos[] = $src;
        });

        // 6️⃣ Links
        $links = [];
        $crawler->filter('a')->each(function ($node) use (&$links) {
            $href = $node->attr('href');
            if ($href && $href !== '#') {
                $links[] = [
                    'href' => $href,
                    'text' => trim($node->text())
                ];
            }
        });

        // 7️⃣ CTA Button (example selector)
        $cta = $crawler->filter('div._9ahz')->count()
            ? $crawler->filter('div._9ahz')->first()->text()
            : '';

        // 8️⃣ Active since / Targeting region
        $activeSince = $crawler->filter('div[data-testid="ad-active-since"]')->count()
            ? $crawler->filter('div[data-testid="ad-active-since"]')->text()
            : '';

        $targetCountry = $crawler->filter('div[data-testid="ad-country"]')->count()
            ? $crawler->filter('div[data-testid="ad-country"]')->text()
            : '';

        // 9️⃣ Ad ID from URL
        parse_str(parse_url($url, PHP_URL_QUERY), $queryParams);
        $adId = $queryParams['id'] ?? '';

        // 10️⃣ Advertiser Page URL
        $pageURL = $crawler->filter('div._8nsi a')->count()
            ? $crawler->filter('div._8nsi a')->first()->attr('href')
            : '';

        return [
            'headline'     => $advertiserName ?: $title,
            'description'  => $adContent ?: $description,
            'landing_url'  => end($links)['href'] ?? $pageURL,
            'media_type'   => 'image',
            // always send array even if single
            'media_urls' => array_map(fn($img) => $img['src'], array_slice($images, 1)),

            'scraped_data' => [
                'original_data' => [
                    'title'     => $advertiserName ?: $title,
                    'description'  => $adContent ?: $description,
                    'adUrl'  => end($links)['href'] ?? $pageURL,
                    'mediaType'   => 'image',
                    // always send array even if single
                    'mediaData'   => array_map(fn($img) => $img['src'], array_slice($images, 1)),
                    'profilePicture' => $images[0]['src'] ?? '',
                    'ogTags' => $ogTags,
                    'cta' => $cta,
                    'activeSince' => $activeSince,
                    'targetCountry' => $targetCountry,
                    'adId' => $adId,
                    // 'videos' => $videos,
                    'pageURL' => $pageURL,
                    // 'images' => $images,
                    // 'links' => $links
                ],
                'scraped_at' => now()->toIso8601String()
            ]     
        ];
    }

    private function storeFromScrape(array $data, string $url)
    {
        /** @var StoreFbAdDataRequest $storeRequest */
        $storeRequest = app(StoreFbAdDataRequest::class);

        // Merge scraped values into the FormRequest
        $storeRequest->merge([
            'headline'        => $data['headline'],
            'primary_text'    => $data['primary_text'] ?? '', // or ad body
            'description'     => $data['description'],
            'media_urls'      => $data['media_urls'],
            'media_type'      => $data['media_type'],
            'landing_url'     => $data['landing_url'],
            'advertiser_name' => $data['headline'],
            'source_url'      => $url,
            'scraped_data'    => $data['scraped_data'],
        ]);

        // Make sure the user resolver is set (auth() works inside store())
        $storeRequest->setUserResolver(function () {
            return auth()->user();
        });

        // Now this is a valid StoreFbAdDataRequest instance
        return $this->store($storeRequest);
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
                'estimated_completion' => '3-5 minutes',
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
                "pixel_id" => 'required|numeric',
            ], [
                'meta_connection_id.required'   => 'Meta Ads connection is required.',
                'meta_connection_id.exists'     => 'Selected Meta Ads connection does not exist.',
                'shopify_connection_id.required' => 'Shopify connection is required.',
                'shopify_connection_id.exists'   => 'Selected Shopify connection does not exist.',
                'account_id.required'             => 'Meta Ad Account is required.',
                'page_id.required'                => 'Meta Page is required.',
                'pixel_id.required' => 'Pixel Id is Required.',
            ]);

            $hasMeta = $user->oauthConnections()->where('provider', 'meta_ad')->where('id', $validated['meta_connection_id'])
                            ->exists();
            $hasShopify = $user->oauthConnections() ->where('provider', 'shopify')->where('id', $validated['shopify_connection_id'])
                                ->exists();

            if (! $hasMeta || ! $hasShopify) {
                return $this->validationErrorResponse([], 'Unauthorized Access: One or more connections do not belong to your account.');
            }

            // 2. Fetch workflow and verify ownership
            $workflow = Workflow::with('fbAdData')->findOrFail($workflowId);

            if ($workflow->user_id !== $user->id) {
                return $this->validationErrorResponse([], 'You are not authorized to access this workflow.');
            }

            //  3. Basic workflow status checks. Check if workflow is ready for publishing
            if ($workflow->type === 'content_generation' && $workflow->status !== 'completed') {
                return $this->validationErrorResponse([], 'Workflow must have generated content before publishing');
            }

            if ($workflow->type === 'ad_creation' && $workflow->status === 'processing') {
                return $this->validationErrorResponse([], 'Ad Generation Is Under Process');
            }

            if ($workflow->type === 'ad_creation' && $workflow->status === 'completed') {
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
            // PIXEL VALIDATION UNDER SELECTED AD ACCOUNT
            $pixelBelongsToAccount = false;
            $pixelName = null;

            foreach ($metaData['businesses'] ?? [] as $business) {
                foreach ($business['ad_accounts'] ?? [] as $acc) {
                    if ($acc['account_id'] == $validated['account_id']) {
                        foreach ($acc['pixels'] ?? [] as $pixel) {
                            if ($pixel['id'] == $validated['pixel_id']) {
                                $pixelBelongsToAccount = true;
                                $pixelName = $pixel['name'];
                                break 3;
                            }
                        }
                    }
                }
            }

            if (!$pixelBelongsToAccount) {
                return $this->validationErrorResponse([], 'Selected Pixel does not belong to selected Ad Account.');
            }

            //  5. Update workflow
            $workflow->update([
                'type' => 'shopify_product',
                'status' => 'processing',
                'configuration' => array_merge($workflow->configuration ?? [], [
                    'shopify_store' =>  $shopifyDomain,
                    'meta_ad_account' =>  $validated['account_id'],
                    'meta_page_id' => $validated['page_id'],
                    'meta_pixel_id'     => $validated['pixel_id'],
                    'meta_pixel_name' =>  $pixelName ?? null,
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