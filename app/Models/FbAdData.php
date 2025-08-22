<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FbAdData extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'fb_ad_data';

    protected $fillable = [
        'workflow_id',
        'headline',
        'primary_text',
        'description',
        'media_type',
        'media_urls',
        'landing_url',
        'advertiser_name',
        'source_url',
        'scraped_data',
        'processed_at',
    ];

    protected $casts = [
        'media_urls' => 'array',
        'scraped_data' => 'array',
        'processed_at' => 'datetime',
    ];

    /**
     * Get the workflow that owns this ad data.
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /**
     * Check if the ad data has been processed.
     */
    public function isProcessed(): bool
    {
        return !is_null($this->processed_at);
    }

    /**
     * Mark the ad data as processed.
     */
    public function markAsProcessed(): void
    {
        $this->update(['processed_at' => now()]);
    }

    /**
     * Check if the ad has media content.
     */
    public function hasMedia(): bool
    {
        return !empty($this->media_urls) && is_array($this->media_urls);
    }

    /**
     * Get the first media URL.
     */
    public function getFirstMediaUrl(): ?string
    {
        if (!$this->hasMedia()) {
            return null;
        }

        return $this->media_urls[0] ?? null;
    }

    /**
     * Get all media URLs.
     */
    public function getMediaUrls(): array
    {
        return $this->media_urls ?? [];
    }

    /**
     * Check if ad has specific media type.
     */
    public function hasMediaType(string $type): bool
    {
        return $this->media_type === $type;
    }

    /**
     * Scope for filtering by media type.
     */
    public function scopeMediaType($query, string $type)
    {
        return $query->where('media_type', $type);
    }

    /**
     * Scope for processed ad data.
     */
    public function scopeProcessed($query)
    {
        return $query->whereNotNull('processed_at');
    }

    /**
     * Scope for unprocessed ad data.
     */
    public function scopeUnprocessed($query)
    {
        return $query->whereNull('processed_at');
    }

    /**
     * Scope for ads with media content.
     */
    public function scopeWithMedia($query)
    {
        return $query->whereNotNull('media_urls')
                    ->whereNotNull('media_type');
    }
} 