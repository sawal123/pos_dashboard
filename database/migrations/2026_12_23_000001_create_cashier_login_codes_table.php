<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Passwordless cashier login codes (6-character alphanumeric, 30-minute TTL).
 *
 * The owner generates a single-use code in the dashboard for a specific cashier
 * (and outlet). The cashier enters only this code in POS Mobile to authenticate
 * and automatically pair their device in one step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_login_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code_hash', 64)->unique();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->foreignId('used_device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'user_id', 'used_at', 'expires_at'], 'cashier_login_codes_active_index');

            $table->foreign(['business_id', 'outlet_id'])
                ->references(['business_id', 'id'])
                ->on('outlets')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_login_codes');
    }
};
