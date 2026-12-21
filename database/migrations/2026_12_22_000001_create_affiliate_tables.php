<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliate_resources', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('category', 64)->default('developer-tools')->index();
            $table->string('badge', 80)->nullable();
            $table->string('pricing_note', 160)->nullable();
            $table->text('description');
            $table->json('features')->nullable();
            $table->json('platforms')->nullable();
            $table->string('official_url', 2048);
            $table->boolean('is_affiliate')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('affiliate_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_resource_id')
                ->nullable()
                ->constrained('affiliate_resources')
                ->nullOnDelete();
            $table->string('slug')->unique();
            $table->string('label');
            $table->string('destination_url', 2048);
            $table->string('allowed_domain', 255);
            $table->string('campaign_name', 120)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('clicks_count')->default(0);
            $table->timestamps();
        });

        Schema::create('affiliate_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_link_id')
                ->constrained('affiliate_links')
                ->cascadeOnDelete();
            $table->string('source', 64)->nullable()->index();
            $table->string('campaign', 64)->nullable();
            $table->string('referrer_domain', 255)->nullable();
            $table->string('user_agent_category', 32)->default('unknown');
            $table->boolean('is_suspicious')->default(false)->index();
            $table->timestamp('clicked_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_clicks');
        Schema::dropIfExists('affiliate_links');
        Schema::dropIfExists('affiliate_resources');
    }
};
