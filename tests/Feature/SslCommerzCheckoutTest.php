<?php

use App\Mail\ProjectPurchaseReceipt;
use App\Mail\ProjectSaleNotification;
use App\Models\PremiumProject;
use App\Models\ProjectOrder;
use App\Models\ProjectPricingTier;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config([
        'services.sslcommerz.store_id' => 'test-store',
        'services.sslcommerz.store_password' => 'test-password',
        'services.sslcommerz.sandbox' => true,
        'services.sslcommerz.checkout_enabled' => true,
        'services.sslcommerz.download_token_days' => 7,
        'filesystems.project_disk' => 'local',
        'app.frontend_url' => 'https://portfolio.example.test',
    ]);

    Storage::fake('local');
    Storage::disk('local')->put('source/project.zip', 'zip contents');
});

test('checkout uses the stored BDT price and returns the hosted checkout URL', function (): void {
    $tier = createSslCommerzTier();
    $buyer = createSslCommerzBuyer();
    Http::fake([
        'https://sandbox.sslcommerz.com/gwprocess/v4/api.php' => Http::response([
            'status' => 'SUCCESS',
            'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/v4/gw.php?Q=checkout',
        ]),
    ]);

    $response = $this->actingAs($buyer, 'api')
        ->postJson('/api/sslcommerz/checkout', [
            'pricing_tier_id' => $tier->id,
            'amount' => 1,
        ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.checkout_url', 'https://sandbox.sslcommerz.com/gwprocess/v4/gw.php?Q=checkout');

    $order = ProjectOrder::query()->where('order_number', $response->json('data.order_number'))->firstOrFail();
    expect($order->amount)->toBe('790.00')
        ->and($order->currency)->toBe('bdt')
        ->and($order->payment_gateway)->toBe('sslcommerz')
        ->and($order->payment_status)->toBe('pending');

    Http::assertSent(function (ClientRequest $request) use ($order): bool {
        $data = $request->data();

        return $request->url() === 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
            && $data['total_amount'] === '790.00'
            && $data['currency'] === 'BDT'
            && $data['tran_id'] === $order->order_number
            && $data['store_id'] === 'test-store'
            && $data['cus_email'] === 'buyer@example.com'
            && $data['success_url'] === route('sslcommerz.callback.success')
            && $data['ipn_url'] === route('sslcommerz.ipn');
    });
});

test('checkout is blocked for an unverified user', function (): void {
    $buyer = User::create([
        'name' => 'Unverified Buyer',
        'email' => 'unverified@example.com',
        'password' => 'secret-password',
    ]);
    Http::preventStrayRequests();

    $this->actingAs($buyer, 'api')
        ->postJson('/api/sslcommerz/checkout', ['pricing_tier_id' => createSslCommerzTier()->id])
        ->assertForbidden();

    $this->assertDatabaseCount('project_orders', 0);
});

test('checkout is unavailable when disabled', function (): void {
    config(['services.sslcommerz.checkout_enabled' => false]);
    Http::preventStrayRequests();

    $this->actingAs(createSslCommerzBuyer(), 'api')
        ->postJson('/api/sslcommerz/checkout', ['pricing_tier_id' => createSslCommerzTier()->id])
        ->assertStatus(503);

    $this->assertDatabaseCount('project_orders', 0);
});

test('checkout timeout returns the order reference and a late validated IPN can complete it', function (): void {
    $tier = createSslCommerzTier();
    $buyer = createSslCommerzBuyer();
    Http::fake([
        'https://sandbox.sslcommerz.com/gwprocess/v4/api.php' => function (): never {
            throw new ConnectionException('Checkout request timed out.');
        },
    ]);

    $response = $this->actingAs($buyer, 'api')
        ->postJson('/api/sslcommerz/checkout', ['pricing_tier_id' => $tier->id])
        ->assertStatus(502)
        ->assertJsonPath('success', false);

    $order = ProjectOrder::query()
        ->where('order_number', $response->json('data.order_number'))
        ->firstOrFail();
    expect($order->payment_status)->toBe('pending');

    fakeSslCommerzValidation($order);
    $this->postJson('/api/sslcommerz/ipn', [
        'val_id' => 'validation-123',
        'tran_id' => $order->order_number,
    ])->assertOk();

    expect($order->fresh()->payment_status)->toBe('completed');
});

test('validated IPN completes the order and its download link works', function (): void {
    $order = createSslCommerzOrder();
    fakeSslCommerzValidation($order);

    $this->postJson('/api/sslcommerz/ipn', [
        'val_id' => 'validation-123',
        'tran_id' => $order->order_number,
    ])->assertOk()->assertJsonPath('received', true);

    $completedOrder = $order->fresh();
    expect($completedOrder->payment_status)->toBe('completed')
        ->and($completedOrder->download_token)->toHaveLength(64)
        ->and($completedOrder->download_token_encrypted)->not->toBe($completedOrder->download_token)
        ->and($completedOrder->token_expires_at)->not->toBeNull();

    $this->get(route('premium-projects.download', [
        'download_token' => $completedOrder->download_token_encrypted,
    ]))->assertOk();
});

test('duplicate IPN creates one payment log and sends each paid email once', function (): void {
    Mail::fake();
    $order = createSslCommerzOrder();
    fakeSslCommerzValidation($order);
    $payload = ['val_id' => 'validation-123', 'tran_id' => $order->order_number];

    $this->postJson('/api/sslcommerz/ipn', $payload)->assertOk();
    $firstDelivery = $order->fresh();
    $this->postJson('/api/sslcommerz/ipn', $payload)->assertOk();
    $secondDelivery = $order->fresh();

    $this->assertDatabaseCount('payment_logs', 1);
    $this->assertDatabaseHas('payment_logs', [
        'gateway' => 'sslcommerz',
        'gateway_event_id' => 'validation-123',
        'order_id' => $order->id,
        'status' => 'processed',
    ]);
    Mail::assertSent(ProjectPurchaseReceipt::class, 1);
    Mail::assertSent(ProjectSaleNotification::class, 1);
    expect($secondDelivery->download_token)->toBe($firstDelivery->download_token)
        ->and($secondDelivery->download_token_encrypted)->toBe($firstDelivery->download_token_encrypted)
        ->and($secondDelivery->token_expires_at->toISOString())->toBe($firstDelivery->token_expires_at->toISOString());
});

test('validation amount mismatch does not complete the order', function (): void {
    $order = createSslCommerzOrder();
    fakeSslCommerzValidation($order, ['amount' => '789.00', 'currency_amount' => '789.00']);

    $this->postJson('/api/sslcommerz/ipn', [
        'val_id' => 'validation-123',
        'tran_id' => $order->order_number,
    ])->assertBadRequest();

    expect($order->fresh()->payment_status)->toBe('pending');
    $this->assertDatabaseHas('payment_logs', [
        'gateway' => 'sslcommerz',
        'order_id' => $order->id,
        'status' => 'rejected',
    ]);
});

test('IPN rejects validation status, transaction, validation id, and currency mismatches', function (array $overrides): void {
    $order = createSslCommerzOrder();
    fakeSslCommerzValidation($order, $overrides);

    $this->postJson('/api/sslcommerz/ipn', [
        'val_id' => 'validation-123',
        'tran_id' => $order->order_number,
    ])->assertBadRequest();

    expect($order->fresh()->payment_status)->toBe('pending');
})->with([
    'invalid provider status' => [['status' => 'INVALID']],
    'wrong transaction id' => [['tran_id' => 'ORD-UNRELATED']],
    'wrong validation id' => [['val_id' => 'validation-other']],
    'wrong currency' => [['currency' => 'USD', 'currency_type' => 'USD']],
]);

test('admin can record a completed refund and the refunded order cannot be downloaded', function (): void {
    $buyer = createSslCommerzBuyer();
    $order = createSslCommerzOrder();
    $plainToken = Str::random(64);
    $order->forceFill([
        'payment_status' => 'completed',
        'download_token' => hash('sha256', $plainToken),
        'download_token_encrypted' => $plainToken,
        'token_expires_at' => now()->addDay(),
    ])->save();
    $admin = User::create([
        'name' => 'Administrator',
        'email' => 'admin@example.com',
        'password' => 'secret-password',
        'role' => 'admin',
    ]);

    $this->actingAs($admin, 'api')
        ->postJson('/api/admin/orders/'.$order->id.'/refund', ['refund_reference' => 'RF-123'])
        ->assertCreated()
        ->assertJsonPath('data.payment_status', 'refunded');

    $this->assertDatabaseCount('project_order_refunds', 1);
    $this->getJson(route('premium-projects.download', ['download_token' => $plainToken]))
        ->assertForbidden()
        ->assertJsonPath('message', 'This order was refunded and is no longer available for download.');

    $this->actingAs($buyer, 'api')
        ->getJson('/api/sslcommerz/orders/'.$order->order_number.'/status')
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'refunded')
        ->assertJsonPath('data.download_url', null);

    $this->getJson('/api/user/dashboard')
        ->assertOk()
        ->assertJsonPath('data.orders.0.payment_status', 'refunded')
        ->assertJsonPath('data.orders.0.can_download', false)
        ->assertJsonPath('data.summary.completed_orders', 0);

    $this->actingAs($admin, 'api')
        ->postJson('/api/admin/orders/'.$order->id.'/refund')
        ->assertStatus(409);
    $this->assertDatabaseCount('project_order_refunds', 1);
});

test('another user cannot read an SSLCOMMERZ order status', function (): void {
    $order = createSslCommerzOrder();
    $otherBuyer = User::create([
        'name' => 'Other Buyer',
        'email' => 'other@example.com',
        'password' => 'secret-password',
    ]);
    $otherBuyer->forceFill(['email_verified_at' => now()])->save();

    $this->actingAs($otherBuyer, 'api')
        ->getJson('/api/sslcommerz/orders/'.$order->order_number.'/status')
        ->assertNotFound();
});

function createSslCommerzTier(): ProjectPricingTier
{
    $project = PremiumProject::create([
        'title' => 'SSLCOMMERZ Project',
        'slug' => 'sslcommerz-project-'.Str::lower(Str::random(8)),
        'summary' => 'A checkout project.',
        'full_description' => 'Project details.',
        'tech_stack' => ['Laravel'],
        'is_published' => true,
    ]);

    return $project->pricingTiers()->create([
        'tier_name' => 'Single License',
        'price' => '120.00',
        'discount_price' => '89.00',
        'price_bdt' => '900.00',
        'discount_price_bdt' => '790.00',
        'features' => ['Source code'],
        'file_path' => 'source/project.zip',
    ]);
}

function createSslCommerzBuyer(): User
{
    $buyer = User::create([
        'name' => 'Project Buyer',
        'email' => 'buyer@example.com',
        'password' => 'secret-password',
    ]);
    $buyer->forceFill(['email_verified_at' => now()])->save();

    return $buyer;
}

function createSslCommerzOrder(): ProjectOrder
{
    $tier = createSslCommerzTier();

    return ProjectOrder::create([
        'order_number' => 'ORD-'.Str::upper((string) Str::ulid()),
        'project_id' => $tier->project_id,
        'pricing_tier_id' => $tier->id,
        'customer_name' => 'Project Buyer',
        'customer_email' => 'buyer@example.com',
        'amount' => '790.00',
        'currency' => 'bdt',
        'payment_gateway' => 'sslcommerz',
        'payment_status' => 'pending',
    ]);
}

function fakeSslCommerzValidation(ProjectOrder $order, array $overrides = []): void
{
    Http::fake([
        'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => Http::response(array_merge([
            'status' => 'VALID',
            'val_id' => 'validation-123',
            'tran_id' => $order->order_number,
            'amount' => '790.00',
            'currency' => 'BDT',
            'currency_type' => 'BDT',
            'currency_amount' => '790.00',
            'bank_tran_id' => 'bank-transaction-123',
        ], $overrides)),
    ]);
}
