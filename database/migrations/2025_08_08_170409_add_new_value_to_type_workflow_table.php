<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
         DB::statement("
            ALTER TABLE workflows 
            MODIFY COLUMN type ENUM('content_generation', 'data_scraping', 'ad_creation', 'shopify_product','imported_ad') 
            NOT NULL
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
         DB::statement("
            ALTER TABLE workflows 
            MODIFY COLUMN type ENUM('content_generation', 'data_scraping', 'ad_creation', 'shopify_product') 
            NOT NULL
        ");
    }
};
