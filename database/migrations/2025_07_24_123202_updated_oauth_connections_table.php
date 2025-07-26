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
        Schema::table('oauth_connections', function (Blueprint $table) {
            // Drop foreign key first
            $table->dropForeign(['user_id']);
            // Drop the unique index (if you know exact name, use it directly)
            $table->dropUnique('oauth_connections_user_id_provider_unique');
            // Add new unique key
            $table->unique(['user_id', 'provider', 'provider_id']);
            // Re-add the foreign key
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('oauth_connections', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id', 'provider', 'provider_id']);
            $table->unique(['user_id', 'provider']);
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }
};
