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
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('paddle_product_id');
            $table->string('paddle_product_name');
            $table->string('paddle_product_description')->nullable();
            $table->string('product_status')->default('active');
            $table->string('plan_id')->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('type')->nullable();
            $table->string('billing_interval')->nullable();
            $table->integer('billing_frequency')->nullable();
            $table->string('trial_interval')->nullable();
            $table->integer('trial_frequency')->nullable();
            $table->boolean('trial_requires_payment_method')->default(true);
            $table->string('tax_mode')->nullable();
            $table->decimal('unit_price_amount', 10, 2)->default(0);
            $table->string('unit_price_currency', 3)->default('USD');
            $table->json('unit_price_overrides')->nullable();
            $table->unsignedBigInteger('quantity_minimum')->nullable();
            $table->unsignedBigInteger('quantity_maximum')->nullable();
            $table->json('features')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamp('paddle_created_at')->nullable();
            $table->timestamp('paddle_updated_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
