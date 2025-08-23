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
        Schema::table('plans', function (Blueprint $table) {
            $table->string('paddle_product_id')->nullable()->change();
            $table->string('paddle_product_name')->nullable()->change();
            $table->string('plan_id')->nullable()->change();
            $table->string('product_status')->nullable()->default(null)->change();
            $table->boolean('status')->default(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->string('paddle_product_id')->nullable(false)->change();
            $table->string('paddle_product_name')->nullable(false)->change();
            $table->string('plan_id')->nullable(false)->change();
            $table->string('product_status')->nullable(false)->default('active')->change();
            $table->boolean('status')->default(true)->change();
        });
    }
};
