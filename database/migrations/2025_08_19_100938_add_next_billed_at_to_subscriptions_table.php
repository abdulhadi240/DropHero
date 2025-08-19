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
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('next_billed_at')->nullable()->after('ends_at');
            $table->timestamp('last_credits_added_at')->nullable()->after('next_billed_at');
        });

        Schema::table('subscription_items', function (Blueprint $table) {
            $table->timestamp('next_billed_at')->nullable()->after('quantity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subscription_items', function (Blueprint $table) {
            $table->dropColumn('next_billed_at');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('next_billed_at');
            $table->dropColumn('last_credits_added_at');
        });
    }
};
