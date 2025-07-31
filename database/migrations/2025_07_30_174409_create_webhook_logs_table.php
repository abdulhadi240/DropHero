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
        Schema::create('webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->comment('e.g., paddle, facebook, n8n');
            $table->nullableMorphs('morphable');
            $table->string('url')->nullable()->comment('URL to which the webhook was sent');
            $table->json('payload')->nullable()->comment('Raw incoming webhook body');   
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_logs');
    }
};
