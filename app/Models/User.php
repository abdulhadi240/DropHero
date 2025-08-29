<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Paddle\Billable;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, Billable, HasRoles, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'image',
        'credits',
        'one_time_plan','drop_expiry_date',
        'last_login_at',
        'default_language',
        'auto_publish_shopify',
        'auto_publish_meta',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'last_login_at' => 'datetime',
        'auto_publish_shopify' => 'boolean',
        'auto_publish_meta' => 'boolean',
        'drop_expiry_date' => 'datetime',
    ];

    /**
     * Get all OAuth connections for the user.
     */
    public function oauthConnections(): HasMany
    {
        return $this->hasMany(OauthConnection::class);
    }

    /**
     * Get the Shopify OAuth connection.
     */
    public function shopifyConnection(): HasOne
    {
        return $this->hasOne(OauthConnection::class)->where('provider', 'shopify');
    }

    /**
     * Get the Facebook OAuth connection.
     */
    public function facebookConnection(): HasOne
    {
        return $this->hasOne(OauthConnection::class)->where('provider', 'facebook');
    }

    /**
     * Get the Meta Ad OAuth connection.
     */
    public function metaAdConnection(): HasOne
    {
        return $this->hasOne(OauthConnection::class)->where('provider', 'meta_ad');
    }

    /**
     * Get the Google OAuth connection.
     */
    public function googleConnection(): HasOne
    {
        return $this->hasOne(OauthConnection::class)->where('provider', 'google');
    }

    /**
     * Get all workflows for the user.
     */
    public function workflows(): HasMany
    {
        return $this->hasMany(Workflow::class);
    }

    /**
     * Check if user has sufficient credits.
     */
    public function hasCredits(int $amount = 1): bool
    {
        return $this->credits >= $amount;
    }

    /**
     * Deduct credits from user account.
     */
    public function deductCredits(int $amount = 1): bool
    {
        if (!$this->hasCredits($amount)) {
            return false;
        }

        $this->decrement('credits', $amount);
        return true;
    }

    /**
     * Add credits to user account.
     */
    public function addCredits(int $amount): void
    {
        $this->increment('credits', $amount);
    }

    /**
     * Check if user has used their trial.
     */
    public function hasUsedTrial(): bool
    {
        return $this->trial_used;
    }

    /**
     * Mark trial as used.
     */
    public function markTrialAsUsed(): void
    {
        $this->update(['trial_used' => true]);
    }

    /**
     * Check if user is admin.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check if user has active Shopify connection.
     */
    public function hasActiveShopifyConnection(): bool
    {
        return $this->shopifyConnection?->isActive() ?? false;
    }

    /**
     * Check if user has active Facebook connection.
     */
    public function hasActiveFacebookConnection(): bool
    {
        return $this->facebookConnection?->isActive() ?? false;
    }

    /**
     * Check if user has active Google connection.
     */
    public function hasActiveGoogleConnection(): bool
    {
        return $this->googleConnection?->isActive() ?? false;
    }

    /**
     * Get today's workflow count for the user.
     */
    public function getTodayWorkflowCount(): int
    {
        return $this->workflows()->today()->count();
    }

    /**
     * Check if user can create more workflows today.
     */
    public function canCreateWorkflow(): bool
    {
        // For now, we'll use a default limit since we removed daily_workflow_limit
        $dailyLimit = 50;
        return $this->getTodayWorkflowCount() < $dailyLimit;
    }

    /**
     * Update last login timestamp.
     */
    public function updateLastLogin(): void
    {
        $this->update(['last_login_at' => now()]);
    }

    public function webhookLogs()
    {
        return $this->morphMany(WebhookLog::class, 'morphable');
    }

    public function customer()
    {
        return $this->morphOne(\Laravel\Paddle\Customer::class, 'billable');
    }

    public function subscriptionModel(): string
    {
        return Subscription::class;
    }

    public function drops()
    {
        return $this->hasMany(UserDrop::class, 'user_id');
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class, 'one_time_plan');
    }
}
