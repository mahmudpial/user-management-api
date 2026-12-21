<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_pricing_tiers', function (Blueprint $table) {
            $table->decimal('price_bdt', 10, 2)->nullable();
            $table->decimal('discount_price_bdt', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_pricing_tiers', function (Blueprint $table) {
            $table->dropColumn(['price_bdt', 'discount_price_bdt']);
        });
    }
};
