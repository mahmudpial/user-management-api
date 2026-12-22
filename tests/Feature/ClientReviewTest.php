<?php

use App\Models\ClientReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('public review submission is saved as pending approval and hidden from public listing', function (): void {
    $response = $this->postJson('/api/reviews', [
        'name' => 'Amina Rahman',
        'role' => 'Founder, Dhaka Crafts',
        'project' => 'Custom E-Commerce Store',
        'stars' => 5,
        'quote' => 'Delivered our online store on time with smooth bKash checkout and clear communication.',
        'website' => '',
    ]);

    $response->assertCreated()
        ->assertJsonPath('status', true)
        ->assertJsonPath('data.is_approved', false)
        ->assertJsonMissingPath('data.ip_address');

    $this->assertDatabaseHas('client_reviews', [
        'name' => 'Amina Rahman',
        'role' => 'Founder, Dhaka Crafts',
        'stars' => 5,
        'is_approved' => false,
    ]);

    // Must not appear publicly until approved by an admin
    $this->getJson('/api/reviews')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('public review submission cannot mass-assign is_approved to true', function (): void {
    $this->postJson('/api/reviews', [
        'name' => 'Sneaky User',
        'role' => 'Tester',
        'stars' => 5,
        'quote' => 'Trying to bypass moderation by sending is_approved directly.',
        'is_approved' => true,
        'website' => '',
    ])->assertCreated()
        ->assertJsonPath('data.is_approved', false);

    $this->assertDatabaseHas('client_reviews', [
        'name' => 'Sneaky User',
        'is_approved' => false,
    ]);
});

test('public review submission validates inputs and rejects filled honeypot', function (): void {
    $this->postJson('/api/reviews', [
        'name' => 'A',
        'role' => '',
        'stars' => 6,
        'quote' => 'Too short',
        'website' => 'https://spam.example',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'role', 'stars', 'quote', 'website']);

    $this->assertDatabaseCount('client_reviews', 0);

    // HTML-only strings must fail validation after stripping tags
    $this->postJson('/api/reviews', [
        'name' => '<b></b>',
        'role' => '<i>a</i>',
        'stars' => 5,
        'quote' => '<script>   </script>',
        'website' => '',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'role', 'quote']);

    $this->assertDatabaseCount('client_reviews', 0);
});

test('GET /api/reviews does not consume the POST /api/reviews rate limit', function (): void {
    $serverVars = [
        'REMOTE_ADDR' => '10.200.1.5',
        'HTTP_X_FORWARDED_FOR' => '203.0.113.10, 172.71.10.2',
    ];

    // Five public reads should not affect the 3-per-10-min POST bucket
    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables($serverVars)
            ->getJson('/api/reviews')
            ->assertOk();
    }

    $payload = [
        'name' => 'Samira Islam',
        'role' => 'Product Lead',
        'stars' => 5,
        'quote' => 'Smooth architecture and reliable delivery across every milestone.',
        'website' => '',
    ];

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $this->withServerVariables($serverVars)
            ->postJson('/api/reviews', $payload)
            ->assertCreated();
    }

    $this->withServerVariables($serverVars)
        ->postJson('/api/reviews', $payload)
        ->assertTooManyRequests();
});

test('two client IPs behind Render and Cloudflare proxies have separate limits and cannot spoof X-Forwarded-For', function (): void {
    $payload = [
        'name' => 'Rafiq Ahmed',
        'role' => 'CTO',
        'stars' => 5,
        'quote' => 'Clean Laravel backend and fast Vue frontend delivered on schedule.',
        'website' => '',
    ];

    // Client A arrives through Cloudflare (172.71.10.2) -> Render internal proxy (10.200.1.5)
    // and tries to spoof leftmost X-Forwarded-For as 1.1.1.1
    $clientA = [
        'REMOTE_ADDR' => '10.200.1.5',
        'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 203.0.113.50, 172.71.10.2',
    ];

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $this->withServerVariables($clientA)
            ->postJson('/api/reviews', $payload)
            ->assertCreated();
    }

    // Stored IP must be the real client IP (203.0.113.50), not spoofed 1.1.1.1 or proxy IPs
    expect(ClientReview::query()->latest('id')->first()?->ip_address)->toBe('203.0.113.50');

    // Client A tries to bypass the rate limit by changing the spoofed leftmost X-Forwarded-For
    $this->withServerVariables([
        'REMOTE_ADDR' => '10.200.1.5',
        'HTTP_X_FORWARDED_FOR' => '8.8.8.8, 203.0.113.50, 172.71.10.2',
    ])->postJson('/api/reviews', $payload)
        ->assertTooManyRequests();

    // Client B behind the exact same Render + Cloudflare proxies has its own independent bucket
    $clientB = [
        'REMOTE_ADDR' => '10.200.1.5',
        'HTTP_X_FORWARDED_FOR' => '198.51.100.77, 172.71.10.2',
    ];

    $this->withServerVariables($clientB)
        ->postJson('/api/reviews', $payload)
        ->assertCreated();

    expect(ClientReview::query()->latest('id')->first()?->ip_address)->toBe('198.51.100.77');

    // Direct request from an untrusted public IP cannot spoof X-Forwarded-For at all
    $this->withServerVariables([
        'REMOTE_ADDR' => '192.0.2.99',
        'HTTP_X_FORWARDED_FOR' => '203.0.113.200',
    ])->postJson('/api/reviews', $payload)
        ->assertCreated();

    expect(ClientReview::query()->latest('id')->first()?->ip_address)->toBe('192.0.2.99');
});

test('public review submission enforces rate limiting', function (): void {
    $payload = [
        'name' => 'Tariq Hasan',
        'role' => 'Operations Lead',
        'stars' => 5,
        'quote' => 'Great dashboard build and very responsive support throughout the project.',
        'website' => '',
    ];

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $this->postJson('/api/reviews', $payload)->assertCreated();
    }

    $this->postJson('/api/reviews', $payload)->assertTooManyRequests();
});

test('only admin can moderate reviews and approved reviews appear publicly', function (): void {
    $review = new ClientReview([
        'name' => 'Nadia Karim',
        'role' => 'Managing Director',
        'project' => 'Booking Portal',
        'stars' => 5,
        'quote' => 'Clear milestones, clean dashboard, and smooth launch with zero downtime.',
    ]);
    $review->is_approved = false;
    $review->save();

    $regularUser = User::create([
        'name' => 'Regular User',
        'email' => 'regular-review-tester@example.com',
        'password' => 'password123',
        'role' => 'user',
        'status' => 'active',
    ]);
    $admin = User::create([
        'name' => 'Admin User',
        'email' => 'admin-review-tester@example.com',
        'password' => 'password123',
        'role' => 'admin',
        'status' => 'active',
    ]);

    // Guest blocked
    $this->getJson('/api/admin/reviews')->assertUnauthorized();
    $this->patchJson("/api/admin/reviews/{$review->id}/approve")->assertUnauthorized();

    // Non-admin blocked
    $this->actingAs($regularUser, 'api')
        ->patchJson("/api/admin/reviews/{$review->id}/approve")
        ->assertForbidden();

    // Admin approves
    $this->actingAs($admin, 'api')
        ->patchJson("/api/admin/reviews/{$review->id}/approve")
        ->assertOk()
        ->assertJsonPath('status', true);

    // Now visible publicly
    $this->getJson('/api/reviews')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Nadia Karim');

    // Admin unapproves
    $this->actingAs($admin, 'api')
        ->patchJson("/api/admin/reviews/{$review->id}/reject")
        ->assertOk();

    $this->getJson('/api/reviews')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // Admin deletes
    $this->actingAs($admin, 'api')
        ->deleteJson("/api/admin/reviews/{$review->id}")
        ->assertOk();

    $this->assertDatabaseCount('client_reviews', 0);
});
