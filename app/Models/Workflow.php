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
        if(!isset($n8nStatus['status']) || $n8nStatus['status'] === '' || $n8nStatus['status'] === null || 
            $n8nStatus['status'] === false || empty($n8nStatus['status']))
        {
            $this->update([
                'error_message' => "Received empty or false or null status from n8n (Tracked by BE)",
                'detailed_status' => $n8nStatus,
                'docs_url' => $n8nStatus['docs'] ?? null,
            ]);
            return;
        }

         $allowedStatuses = ['Completed','Pending','Failed','Processing','IN_PROGRESS','FINISHED','NOT_STARTED','FAILED','completed',
        'pending','failed','processing'];

        if (!in_array($n8nStatus['status'], $allowedStatuses, true)) {
            $this->update([
                'error_message' => "Invalid status value received from n8n: " . $n8nStatus['status'],
                'detailed_status' => $n8nStatus,
                'docs_url' => $n8nStatus['docs'] ?? null,
            ]);
            return;
        }
        // Normalize status for DB
        $statusMap = [
            'Completed'    => 'completed',
            'FINISHED'     => 'completed',
            'completed'    => 'completed',

            'Processing'   => 'processing',
            'IN_PROGRESS'  => 'processing',
            'processing'   => 'processing',

            'Pending'      => 'pending',
            'NOT_STARTED'  => 'pending',
            'pending'      => 'pending',

            'Failed'       => 'failed',
            'FAILED'       => 'failed',
            'failed'       => 'failed',
        ];

        $mappedStatus = $statusMap[$n8nStatus['status']] ?? 'processing';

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
            'status' => $mappedStatus,
        ]);

        $updateData = [];
        // Check if Shopify product creation finished
        if ( isset($n8nStatus['shopify creation']) === 'FINISHED'
        ) {
            $updateData['status'] = 'completed';
            $updateData['type'] = 'shopify_product';
        }
        // Mark as processing if in progress but not finished
        elseif ( isset($n8nStatus['shopify creation']) === 'IN_PROGRESS' || $n8nStatus['shopify creation'] === false) {
            $updateData['status'] = 'processing';
            $updateData['type'] = 'shopify_product';
        }
        //Mark as failed if failed
        elseif( isset($n8nStatus['shopify creation']) === 'FAILED'){
            $updateData['status'] = 'failed';
            $updateData['type'] = 'shopify_product';
        }

        $this->update($updateData);
    }
} 