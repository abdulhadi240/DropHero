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
        Schema::create('user_drops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->enum('transaction_type', ['credit','debit','refund','other']);
            $table->integer('amount');
            $table->integer('drops_balance');
            $table->string('remark')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('trial_used');
            $table->unsignedBigInteger('one_time_plan')->nullable()->after('credits');
            $table->timestamp('drop_expiry_date')->nullable()->after('one_time_plan');
            

            // If there is a products table
            $table->foreign('one_time_plan')->references('id')->on('plans')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_drops');

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['one_time_plan']);
            $table->dropColumn(['drop_expiry_date', 'one_time_plan']);
            $table->boolean('trial_used')->default(false)->after('credits');
        });
    }
};
