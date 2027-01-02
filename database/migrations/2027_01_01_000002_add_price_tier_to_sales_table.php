<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (! Schema::hasColumn('sales', 'price_tier_id')) {
                $table->foreignId('price_tier_id')
                    ->nullable()
                    ->after('outlet_id')
                    ->constrained('price_tiers')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('sales', 'price_tier_name')) {
                $table->string('price_tier_name', 100)
                    ->nullable()
                    ->after('price_tier_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (Schema::hasColumn('sales', 'price_tier_id')) {
                $table->dropConstrainedForeignId('price_tier_id');
            }

            if (Schema::hasColumn('sales', 'price_tier_name')) {
                $table->dropColumn('price_tier_name');
            }
        });
    }
};
