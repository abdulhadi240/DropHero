<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Workflow extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'type',
        'status',
        'language',
        'source_url',
        'target_url',
        'configuration',
        'result_data',
        'detailed_status',
        'content_creation_status',
        'shopify_creation_status',
        'facebook_ad_single_status',
        'facebook_ad_carousel_status',
        'facebook_ad_slideshow_status',
        'facebook_ad_video_status',
        'facebook_ad_status',
        'images_status',
        'scraping_status',
        'content_saved_status',
        'docs_url',
        'error_message',
        'started_at',
        'completed_at',
        'generated_content',
        'publishing_results'
    ];

    protected $casts = [
        'configuration' => 'array',
        'result_data' => 'array',
        'detailed_status' => 'array',
        'generated_content' => 'array',
        'publishing_results' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /**
     * Get the user that owns the workflow.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the Facebook ad data associated with this workflow.
     */
    public function fbAdData(): HasOne
    {
        return $this->hasOne(FbAdData::class);
    }

    public function webhookLogs()
    {
        return $this->morphMany(WebhookLog::class, 'morphable');
    }

    /**
     * Check if the workflow is completed.
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Check if the workflow is failed.
     */
    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    /**
     * Check if the workflow is processing.
     */
    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    /**
     * Mark workflow as started.
     */
    public function markAsStarted(): void
    {
        $this->update([
            'status' => 'processing',
            'started_at' => now(),
        ]);
    }

    /**
     * Mark workflow as completed with result data.
     */
    public function markAsCompleted(array $resultData = []): void
    {
        $this->update([
            'status' => 'completed',
            'detailed_status' => $resultData,
            'completed_at' => now(),
        ]);
    }

    /**
     * Mark workflow as failed with error message.
     */
    public function markAsFailed(string $errorMessage): void
    {
        $this->update([
            'status' => 'failed',
            'error_message' => $errorMessage,
            'completed_at' => now(),
        ]);
    }

    /**
     * Scope for filtering by status.
     */
    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for filtering by type.
     */
    public function scopeType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope for user's workflows only.
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope for today's workflows.
     */
    public function scopeToday($query)
    {
        return $query->whereDate('created_at', today());
    }

    /**
     * Check if content creation is finished.
     */
    public function isContentCreationFinished(): bool
    {
        return $this->content_creation_status === 'FINISHED';
    }

    /**
     * Check if any step is finished.
     */
    public function hasAnyStepFinished(): bool
    {
        return in_array('FINISHED', [
            $this->content_creation_status,
            $this->shopify_creation_status,
            $this->facebook_ad_single_status,
            $this->facebook_ad_carousel_status,
            $this->facebook_ad_slideshow_status,
            $this->facebook_ad_video_status,
            $this->images_status,
            $this->scraping_status,
            $this->content_saved_status,
        ]);
    }

    /**
     * Get overall progress percentage based on finished steps.
     */
    public function getProgressPercentage(): int
    {
        $steps = [
            $this->content_creation_status,
            $this->shopify_creation_status,
            $this->facebook_ad_single_status,
            $this->facebook_ad_carousel_status,
            $this->facebook_ad_slideshow_status,
            $this->facebook_ad_video_status,
            $this->images_status,
            $this->scraping_status,
            $this->content_saved_status,
        ];

        $finishedSteps = array_filter($steps, function($status) {
            return $status === 'FINISHED';
        });

        return (int) ((count($finishedSteps) / count($steps)) * 100);
    }

    /**
     * Update detailed status from n8n response.
     */
    public function updateDetailedStatus(array $n8nStatus): void
    {   
        \Log::info("n8n received payload from fetch status api", [
            'workflow_id'    => $this->id,
            'full_payload'  => $n8nStatus,
        ]);
        // Save RAW N8N Status (NO system fields)
        $this->update([
            'detailed_status' => $n8nStatus,
            'content_creation_status' => $n8nStatus['content_creation'] ?? 'Not Sent By N8N',
            'shopify_creation_status' => $n8nStatus['shopify creation'] ?? 'Not Sent By N8N',
            'facebook_ad_single_status' => $n8nStatus['facebook ad (single)'] ?? 'Not Sent By N8N',
            'facebook_ad_carousel_status' => $n8nStatus['facebook ad (carasoul)'] ?? 'Not Sent By N8N',
            'facebook_ad_slideshow_status' => $n8nStatus['facebook ad (slideshow)'] ?? 'Not Sent By N8N',
            'facebook_ad_video_status' => $n8nStatus['facebook ad (video)'] ?? 'Not Sent By N8N',
            'images_status' => $n8nStatus['images'] ?? 'Not Sent By N8N',
            'scraping_status' => $n8nStatus['scraping websites'] ?? 'Not Sent By N8N',
            'content_saved_status' => $n8nStatus['content saved'] ?? 'Not Sent By N8N',
            'docs_url' => $n8nStatus['docs'] ?? 'Not Sent By N8N',
        ]);
        
        // Validate N8N Status
        if(!isset($n8nStatus['status']) || $n8nStatus['status'] === '' || $n8nStatus['status'] === null || 
            $n8nStatus['status'] === false || empty($n8nStatus['status']))
        {   
            \Log::warning("N8N Status Missing or Empty", [
                'workflow_id'    => $this->id,
                'full_payload'  => $n8nStatus,
            ]);
            $this->update([
                'error_message' => "Received empty or false or null status from n8n (Tracked by BE)",
                'detailed_status' => $n8nStatus,
                'docs_url' => $n8nStatus['docs'] ?? null,
            ]);
            return;
        }
        // Validate Status is Allowed
        $allowedStatuses = ['Completed','Pending','Failed','Processing','IN_PROGRESS','FINISHED','NOT_STARTED','FAILED','completed',
            'pending','failed','processing'];

        if (!in_array($n8nStatus['status'], $allowedStatuses, true)) {

            \Log::warning("Invalid N8N Status Received", [
                'workflow_id'    => $this->id,
                'received_status'=> $n8nStatus['status'],
                'allowed'        => $allowedStatuses,
                'full_payload'   => $n8nStatus,
            ]);
            $this->update([
                'error_message' => "Invalid status value received from n8n: " . $n8nStatus['status'],
                'detailed_status' => $n8nStatus,
                'docs_url' => $n8nStatus['docs'] ?? null,
            ]);
            return;
        }

        // Compute Final Workflow Status + Type
        $final = $this->computeWorkflowStatus($n8nStatus);
        
        $this->update([
            'status' => $final['status'],
            'type'   => $final['type'],
        ]);

        // Merge RAW N8N status + system fields into detailed_status
        $systemFields = [
            'system_type'   => strtoupper($final['type']),
            'system_status' => strtoupper($final['status']),
        ];
        $mergedDetails = array_merge($n8nStatus, $systemFields);


        // Save final workflow status + current workflow type
        $this->update([
            'detailed_status' => $mergedDetails,
        ]);
    }

    public function computeWorkflowStatus(array $n8nStatus): array
    {
        // Normalize helper
        $map = [
            'FINISHED'     => 'completed',
            'Completed'    => 'completed',
            'completed'    => 'completed',

            'IN_PROGRESS'  => 'processing',
            'Processing'   => 'processing',
            'processing'   => 'processing',

            'NOT_STARTED'  => 'pending',
            'Pending'      => 'pending',
            'pending'      => 'pending',

            'FAILED'       => 'failed',
            'Failed'       => 'failed',
            'failed'       => 'failed',
        ];

        // ----------------------------------------------
        // PHASE 1: Before publish upto content creation
        // ----------------------------------------------
        if (empty($this->generated_content)) {

            $phase1Steps = [
                'scraping websites' => 'data_scraping',
                'content_creation'  => 'content_generation',
            ];

            foreach ($phase1Steps as $key => $type) {

                // If step missing → still pending
                if (!isset($n8nStatus[$key])) {
                    return ['status' => 'pending', 'type' => $type];
                }

                $incoming = $n8nStatus[$key];

                 // If N8N sent null, empty string, false → treat as NOT STARTED
                if ($incoming === null || $incoming === '' || $incoming === false) {
                    return ['status' => 'pending', 'type' => $type];
                }

                $status   = $map[$incoming] ?? 'pending';

                // FAILED / PROCESSING / PENDING → return immediately
                if ($status !== 'completed') {
                    return ['status' => $status, 'type' => $type];
                }
            }

            // Both steps DONE → stop workflow here
            return [
                'status' => 'completed',
                'type'   => 'content_generation'
            ];
        }
        // ------------------------------------------------------------------
        // PHASE 2 SHOULD NOT START until publish job is triggered.
        // Workflow must remain at content_generation even though content exists.
        // ------------------------------------------------------------------
        $shopifyRaw = $n8nStatus['shopify creation'] ?? null;
        // Values that mean Shopify has NOT started yet
        $notStartedValues = [null, '', false, 'NOT_STARTED'];

        if (!array_key_exists('shopify creation', $n8nStatus) || in_array($shopifyRaw, $notStartedValues, true)) {
            return [
                'status' => 'completed',
                'type'   => 'content_generation'
            ];
        }

        // -----------------------------------------
        // PHASE 2: After publish & content creation
        // -----------------------------------------

        // full workflow steps now allowed
        $allSteps = [
            'scraping websites'       => 'data_scraping',
            'content_creation'        => 'content_generation',
            'shopify creation'        => 'shopify_product',
            'facebook ad (single)'    => 'ad_creation',
            'facebook ad (carasoul)'  => 'ad_creation',
            'facebook ad (slideshow)' => 'ad_creation',
            'facebook ad (video)'     => 'ad_creation',
        ];

        foreach ($allSteps as $key => $type) {

            if (!isset($n8nStatus[$key])) {
                return ['status' => 'pending', 'type' => $type];
            }

            $incoming = $n8nStatus[$key];

            // If N8N sent null, empty string, false → treat as NOT STARTED
            if ($incoming === null || $incoming === '' || $incoming === false) {
                return ['status' => 'pending', 'type' => $type];
            }
            $status   = $map[$incoming] ?? 'pending';

            if ($status !== 'completed') {
                return ['status' => $status, 'type' => $type];
            }
        }

        // All phases completed
        return [
            'status' => 'completed',
            'type'   => 'ad_creation'
        ];
    }
} 