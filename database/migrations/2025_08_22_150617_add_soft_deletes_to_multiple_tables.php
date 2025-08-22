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
        $tables = [
            'users','fb_ad_data','workflows','webhook_logs',
            'plans', 'subscriptions', 'subscription_items', 'transactions',
            
        ];

        foreach ($tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->softDeletes(); // adds 'deleted_at' column
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {   
        $tables = [
            'transactions', 'subscription_items', 'subscriptions', 'plans',
            'webhook_logs', 'workflows', 'fb_ad_data', 'users',
        ];

        foreach ($tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
