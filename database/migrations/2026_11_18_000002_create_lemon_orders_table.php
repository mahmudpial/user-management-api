<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lemon_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_order_id')
                ->unique()
                ->constrained('project_orders')
                ->restrictOnDelete();
            $table->string('lemon_squeezy_order_id')->nullable()->unique();
            $table->string('payment_status', 32)->default('pending');
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['payment_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lemon_orders');
    }
};
