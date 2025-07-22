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
        Schema::table('workflows', function (Blueprint $table) {
            // Add detailed status tracking fields
            $table->json('detailed_status')->nullable()->after('result_data'); // Store individual step statuses
            $table->string('content_creation_status')->nullable()->after('detailed_status');
            $table->string('shopify_creation_status')->nullable()->after('content_creation_status');
            $table->string('facebook_ad_status')->nullable()->after('shopify_creation_status');
            $table->string('images_status')->nullable()->after('facebook_ad_status');
            $table->string('scraping_status')->nullable()->after('images_status');
            $table->string('content_saved_status')->nullable()->after('scraping_status');
            $table->text('docs_url')->nullable()->after('content_saved_status'); // Google Docs URL
            $table->string('facebook_ad_single_status')->nullable()->after('shopify_creation_status');
            $table->string('facebook_ad_carousel_status')->nullable()->after('facebook_ad_single_status');
            $table->string('facebook_ad_slideshow_status')->nullable()->after('facebook_ad_carousel_status');
            $table->string('facebook_ad_video_status')->nullable()->after('facebook_ad_slideshow_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('workflows', function (Blueprint $table) {
            $table->dropColumn([
                'detailed_status',
                'content_creation_status',
                'shopify_creation_status',
                'facebook_ad_status',
                'images_status',
                'scraping_status',
                'content_saved_status',
                'docs_url',
                'facebook_ad_single_status',
                'facebook_ad_carousel_status',
                'facebook_ad_slideshow_status',
                'facebook_ad_video_status'
            ]);
        });
    }
};
