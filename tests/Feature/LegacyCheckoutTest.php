<?php

use App\Models\PremiumProject;
use App\Models\User;

beforeEach(function (): void {
    config(['services.lemonsqueezy.checkout_enabled' => true]);
});

test('legacy guest checkout is disabled when Lemon Squeezy checkout is enabled', function (): void {
    $this->postJson('/api/checkout', [
        'pricing_tier_id' => 999,
        'customer_email' => 'buyer@example.com',
    ])->assertGone()
        ->assertJsonPath('success', false);
});

test('manual order initiation is disabled when Lemon Squeezy checkout is enabled', function (): void {
    $project = PremiumProject::create([
        'title' => 'Legacy test project',
        'summary' => 'Public summary.',
        'full_description' => 'Project details.',
        'tech_stack' => ['Laravel'],
        'is_published' => true,
    ]);
    $tier = $project->pricingTiers()->create([
        'tier_name' => 'Single License',
        'price' => '50.00',
        'features' => ['Source code'],
    ]);
    $user = User::create([
        'name' => 'Verified Buyer',
        'email' => 'buyer@example.com',
        'password' => 'secret-password',
    ]);
    $user->forceFill(['email_verified_at' => now()])->save();

    $this->actingAs($user, 'api')
        ->postJson('/api/orders/initiate', [
            'pricing_tier_id' => $tier->id,
            'payment_gateway' => 'manual',
        ])->assertGone()
        ->assertJsonPath('status', false);

    $this->assertDatabaseCount('project_orders', 0);
});
