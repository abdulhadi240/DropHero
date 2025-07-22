<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. ADD CUSTOM FIELDS TO USERS TABLE
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['user', 'admin'])->default('user')->after('email_verified_at');
            $table->integer('credits')->default(5)->after('role');
            $table->boolean('trial_used')->default(false)->after('credits');
            $table->timestamp('last_login_at')->nullable()->after('trial_used');
            
            // User preferences for auto-workflow
            $table->string('default_language', 5)->default('en')->after('last_login_at');
            $table->boolean('auto_publish_shopify')->default(false)->after('default_language'); // Create as draft or live
            $table->boolean('auto_publish_meta')->default(false)->after('auto_publish_shopify'); // Create as draft or live
        });

        // 2. OAUTH CONNECTIONS TABLE (Socialite integration)
        Schema::create('oauth_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->enum('provider', ['google', 'facebook', 'shopify']);
            $table->string('provider_id');
            $table->text('access_token'); // Will be encrypted
            $table->text('refresh_token')->nullable(); // Will be encrypted
            $table->timestamp('expires_at')->nullable();
            $table->json('metadata')->nullable(); // Provider-specific data (shop domain, page ID, etc.)
            $table->timestamps();
            
            $table->unique(['user_id', 'provider']);
            $table->index(['provider', 'provider_id']);
        });

        // 3. WORKFLOWS TABLE (Business Logic)
        Schema::create('workflows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->enum('type', ['content_generation', 'data_scraping', 'ad_creation'])->default('content_generation');
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending');
            $table->string('language', 5)->nullable()->default('en');
            $table->string('source_url')->nullable();
            $table->string('target_url')->nullable();
            $table->json('configuration')->nullable(); // Flexible workflow settings
            $table->json('result_data')->nullable(); // N8N response data
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            
            $table->index(['user_id', 'status']);
            $table->index(['type', 'status']);
            $table->index('created_at');
        });

        // 4. FB AD DATA TABLE (Facebook Ad Library Data)
        Schema::create('fb_ad_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_id')->constrained()->onDelete('cascade');
            $table->text('headline')->nullable(); // Ad headline/title
            $table->text('primary_text')->nullable(); // Ad primary text
            $table->text('description')->nullable(); // Ad description
            $table->enum('media_type', ['image', 'video', 'carousel'])->nullable();
            $table->json('media_urls')->nullable(); // Array of image/video URLs
            $table->text('landing_url')->nullable(); // Ad landing page URL
            $table->string('advertiser_name')->nullable(); // Facebook advertiser
            $table->text('source_url')->nullable(); // FB ad library URL
            $table->json('scraped_data')->nullable(); // All other scraped data
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            
            $table->index(['workflow_id']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop custom tables
        Schema::dropIfExists('fb_ad_data');
        Schema::dropIfExists('workflows');
        Schema::dropIfExists('oauth_connections');
        
        // Remove custom columns from users table
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'role', 
                'credits', 
                'trial_used', 
                'last_login_at',
                'default_language',
                'auto_publish_shopify',
                'auto_publish_meta',
                'daily_workflow_limit'
            ]);
        });
    }
}; 