<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('price_tiers')) {
            Schema::create('price_tiers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->string('name', 100);
                $table->string('code', 50)->nullable();
                $table->string('markup_type', 20)->default('none');
                $table->decimal('markup_value', 10, 2)->default(0);
                $table->unsignedInteger('rounding_unit')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('status', 20)->default('active');
                $table->string('sync_id', 64)->unique();
                $table->unsignedInteger('sync_version')->default(1);
                $table->unsignedBigInteger('sync_sequence')->nullable();
                $table->timestamps();

                $table->index(['business_id', 'sync_sequence']);
                $table->index(['business_id', 'status', 'is_active']);
            });
        }

        if (! Schema::hasTable('product_price_tiers')) {
            Schema::create('product_price_tiers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->foreignId('price_tier_id')->constrained('price_tiers')->cascadeOnDelete();
                $table->unsignedBigInteger('price');
                $table->timestamps();

                $table->unique(['product_id', 'price_tier_id']);
                $table->index(['business_id', 'price_tier_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_price_tiers');
        Schema::dropIfExists('price_tiers');
    }
};
