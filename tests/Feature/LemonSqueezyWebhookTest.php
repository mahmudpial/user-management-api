<?php

use App\Mail\ProjectPurchaseReceipt;
use App\Mail\ProjectSaleNotification;
use App\Models\LemonOrder;
use App\Models\PremiumProject;
use App\Models\ProjectOrder;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config([
        'services.lemonsqueezy.store_id' => '123',
        'services.lemonsqueezy.webhook_secret' => 'test-webhook-secret',
        'services.lemonsqueezy.test_mode' => true,
        'services.stripe.download_token_days' => 7,
        'filesystems.project_disk' => 'local',
    ]);

    Storage::fake('local');
    Storage::disk('local')->put('source/project.zip', 'zip contents');
});

test('paid order is completed and its signed download link works', function (): void {
    [$order] = createLemonSqueezyOrder();

    postSignedLemonSqueezyEvent(orderCreatedPayload($order))
        ->assertOk()
        ->assertJsonPath('received', true);

    $completedOrder = $order->fresh();
    expect($completedOrder->payment_status)->toBe('completed')
        ->and($completedOrder->download_token)->toHaveLength(64)
        ->and($completedOrder->download_token_encrypted)->not->toBe($completedOrder->download_token)
        ->and($completedOrder->token_expires_at)->not->toBeNull()
        ->and(LemonOrder::query()->where('project_order_id', $completedOrder->id)->value('payment_status'))->toBe('completed');

    $this->get(route('premium-projects.download', [
        'download_token' => $completedOrder->download_token_encrypted,
    ]))->assertOk();
});

test('refunded order is marked refunded and its download link is invalidated', function (): void {
    [$order] = createLemonSqueezyOrder();

    postSignedLemonSqueezyEvent(orderCreatedPayload($order))->assertOk();
    $plainToken = $order->fresh()->download_token_encrypted;

    postSignedLemonSqueezyEvent(orderRefundedPayload($order))->assertOk();

    $lemonOrder = LemonOrder::query()->where('project_order_id', $order->id)->firstOrFail();
    expect($lemonOrder->payment_status)->toBe('refunded')
        ->and($lemonOrder->refunded_at)->not->toBeNull()
        ->and($order->fresh()->payment_status)->toBe('failed')
        ->and($order->fresh()->download_token)->toBeNull()
        ->and($order->fresh()->download_token_encrypted)->toBeNull();

    $this->get(route('premium-projects.download', ['download_token' => $plainToken]))
        ->assertNotFound();

    $member = User::create([
        'name' => 'Project Buyer',
        'email' => $order->customer_email,
        'password' => 'secret-password',
    ]);
    $member->forceFill(['email_verified_at' => now()])->save();

    $this->actingAs($member, 'api')
        ->getJson(route('user.orders.download', ['order' => $order->id]))
        ->assertForbidden();
});

test('duplicate webhook creates one payment log and sends each paid email once', function (): void {
    Mail::fake();
    [$order] = createLemonSqueezyOrder();
    $payload = orderCreatedPayload($order);

    postSignedLemonSqueezyEvent($payload)->assertOk();
    postSignedLemonSqueezyEvent($payload)->assertOk();

    $this->assertDatabaseCount('payment_logs', 1);
    $this->assertDatabaseHas('payment_logs', [
        'gateway' => 'lemonsqueezy',
        'order_id' => $order->id,
        'status' => 'processed',
    ]);

    Mail::assertSent(ProjectPurchaseReceipt::class, 1);
    Mail::assertSent(ProjectSaleNotification::class, 1);
});

test('paid webhook with an amount mismatch is rejected without completing the order', function (): void {
    [$order] = createLemonSqueezyOrder();
    $payload = orderCreatedPayload($order);
    $payload['data']['attributes']['subtotal'] = 4400;

    postSignedLemonSqueezyEvent($payload)
        ->assertBadRequest();

    expect($order->fresh()->payment_status)->toBe('pending')
        ->and(LemonOrder::query()->where('project_order_id', $order->id)->value('payment_status'))->toBe('pending');
    $this->assertDatabaseHas('payment_logs', [
        'gateway' => 'lemonsqueezy',
        'order_id' => $order->id,
        'status' => 'rejected',
    ]);
});

test('invalid signature is rejected without creating a payment log', function (): void {
    [$order] = createLemonSqueezyOrder();
    $rawBody = json_encode(orderCreatedPayload($order), JSON_THROW_ON_ERROR);

    $this->call('POST', '/api/webhooks/lemonsqueezy', [], [], [], [
        'HTTP_X_SIGNATURE' => 'invalid',
        'CONTENT_TYPE' => 'application/json',
    ], $rawBody)
        ->assertUnauthorized();

    $this->assertDatabaseCount('payment_logs', 0);
    expect($order->fresh()->payment_status)->toBe('pending');
});

function createLemonSqueezyOrder(): array
{
    $project = PremiumProject::create([
        'title' => 'Webhook Project',
        'slug' => 'webhook-project-'.Str::lower(Str::random(8)),
        'summary' => 'Project summary',
        'full_description' => 'Project description',
        'tech_stack' => ['Laravel'],
        'is_published' => true,
    ]);

    $tier = $project->pricingTiers()->create([
        'tier_name' => 'Single License',
        'price' => '45.00',
        'features' => ['Source code'],
        'file_path' => 'source/project.zip',
    ]);

    $order = ProjectOrder::create([
        'order_number' => 'ORD-'.Str::upper((string) Str::ulid()),
        'project_id' => $project->id,
        'pricing_tier_id' => $tier->id,
        'customer_name' => 'Project Buyer',
        'customer_email' => 'buyer@example.com',
        'amount' => '45.00',
        'currency' => 'usd',
        'payment_gateway' => 'lemonsqueezy',
        'payment_status' => 'pending',
        'download_token' => null,
    ]);

    LemonOrder::create(['project_order_id' => $order->id]);

    return [$order, $project, $tier];
}

function orderCreatedPayload(ProjectOrder $order): array
{
    return [
        'meta' => [
            'event_name' => 'order_created',
            'custom_data' => ['order_id' => (string) $order->id],
        ],
        'data' => [
            'type' => 'orders',
            'id' => '987',
            'attributes' => [
                'store_id' => 123,
                'test_mode' => true,
                'status' => 'paid',
                'currency' => 'USD',
                'subtotal' => 4500,
                'updated_at' => '2026-11-18T00:00:00Z',
            ],
        ],
    ];
}

function orderRefundedPayload(ProjectOrder $order): array
{
    $payload = orderCreatedPayload($order);
    $payload['meta']['event_name'] = 'order_refunded';
    $payload['data']['attributes']['status'] = 'refunded';
    $payload['data']['attributes']['refunded_at'] = '2026-11-18T01:00:00Z';
    $payload['data']['attributes']['updated_at'] = '2026-11-18T01:00:00Z';

    return $payload;
}

function postSignedLemonSqueezyEvent(array $payload): TestResponse
{
    $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha256', $rawBody, (string) config('services.lemonsqueezy.webhook_secret'));

    return test()->call('POST', '/api/webhooks/lemonsqueezy', [], [], [], [
        'HTTP_X_SIGNATURE' => $signature,
        'CONTENT_TYPE' => 'application/json',
    ], $rawBody);
}
