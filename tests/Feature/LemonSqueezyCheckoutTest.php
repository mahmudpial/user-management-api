<?php

use App\Models\LemonOrder;
use App\Models\PremiumProject;
use App\Models\ProjectOrder;
use App\Models\ProjectPricingTier;
use App\Models\User;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config([
        'services.lemonsqueezy.api_key' => 'test-api-key',
        'services.lemonsqueezy.store_id' => '123',
        'services.lemonsqueezy.variant_id' => '456',
        'services.lemonsqueezy.test_mode' => true,
        'services.lemonsqueezy.checkout_enabled' => true,
        'premium-projects.currency' => 'USD',
        'filesystems.project_disk' => 'local',
        'app.frontend_url' => 'https://portfolio.example.test',
    ]);

    Storage::fake('local');
    Storage::disk('local')->put('source/project.zip', 'zip contents');
});

test('checkout uses the server tier price and returns the hosted checkout URL', function (): void {
    $tier = createCheckoutTier();
    $buyer = createCheckoutBuyer();
    Http::fake([
        'https://api.lemonsqueezy.com/v1/checkouts' => Http::response([
            'data' => [
                'attributes' => [
                    'url' => 'https://demo-store.lemonsqueezy.com/checkout/custom/test-id',
                ],
            ],
        ], 201),
    ]);

    $response = $this->actingAs($buyer, 'api')
        ->postJson('/api/lemonsqueezy/checkout', [
            'pricing_tier_id' => $tier->id,
            'amount' => 1,
        ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.checkout_url', 'https://demo-store.lemonsqueezy.com/checkout/custom/test-id');

    $order = ProjectOrder::query()->where('order_number', $response->json('data.order_number'))->firstOrFail();
    expect($order->amount)->toBe('89.00')
        ->and($order->payment_status)->toBe('pending')
        ->and(LemonOrder::query()->where('project_order_id', $order->id)->value('payment_status'))->toBe('pending');

    Http::assertSent(function (ClientRequest $request) use ($order, $tier): bool {
        $data = $request->data()['data'];

        return $request->url() === 'https://api.lemonsqueezy.com/v1/checkouts'
            && $data['attributes']['custom_price'] === 8900
            && $data['attributes']['checkout_data']['custom']['order_id'] === (string) $order->id
            && $data['attributes']['test_mode'] === true
            && $data['relationships']['store']['data']['id'] === '123'
            && $data['relationships']['variant']['data']['id'] === '456'
            && $data['attributes']['product_options']['enabled_variants'] === [456]
            && $data['attributes']['checkout_data']['email'] === 'buyer@example.com';
    });
});

test('checkout is blocked for an unverified user', function (): void {
    $tier = createCheckoutTier();
    $buyer = User::create([
        'name' => 'Unverified Buyer',
        'email' => 'unverified@example.com',
        'password' => 'secret-password',
    ]);
    Http::preventStrayRequests();

    $this->actingAs($buyer, 'api')
        ->postJson('/api/lemonsqueezy/checkout', ['pricing_tier_id' => $tier->id])
        ->assertForbidden();

    $this->assertDatabaseCount('project_orders', 0);
    $this->assertDatabaseCount('lemon_orders', 0);
});

test('checkout is unavailable when the feature flag is disabled', function (): void {
    config(['services.lemonsqueezy.checkout_enabled' => false]);
    $tier = createCheckoutTier();
    Http::preventStrayRequests();

    $this->actingAs(createCheckoutBuyer(), 'api')
        ->postJson('/api/lemonsqueezy/checkout', ['pricing_tier_id' => $tier->id])
        ->assertStatus(503);

    $this->assertDatabaseCount('project_orders', 0);
    $this->assertDatabaseCount('lemon_orders', 0);
});

test('a different user cannot read an order status', function (): void {
    $order = createCheckoutOrder(createCheckoutTier(), createCheckoutBuyer());
    $otherBuyer = User::create([
        'name' => 'Other Buyer',
        'email' => 'other@example.com',
        'password' => 'secret-password',
    ]);

    $this->actingAs($otherBuyer, 'api')
        ->getJson('/api/orders/'.$order->order_number.'/status')
        ->assertNotFound();
});

test('the owner can read completed order status and its download link', function (): void {
    $buyer = createCheckoutBuyer();
    $order = createCheckoutOrder(createCheckoutTier(), $buyer);
    $plainToken = Str::random(64);
    $order->forceFill([
        'payment_status' => 'completed',
        'download_token' => hash('sha256', $plainToken),
        'download_token_encrypted' => $plainToken,
        'token_expires_at' => now()->addDays(7),
    ])->save();
    LemonOrder::query()
        ->where('project_order_id', $order->id)
        ->update(['payment_status' => 'completed']);

    $this->actingAs($buyer, 'api')
        ->getJson('/api/orders/'.$order->order_number.'/status')
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'completed')
        ->assertJsonPath(
            'data.download_url',
            route('premium-projects.download', ['download_token' => $plainToken]),
        );
});

function createCheckoutTier(): ProjectPricingTier
{
    $project = PremiumProject::create([
        'title' => 'Checkout Project',
        'slug' => 'checkout-project-'.Str::lower(Str::random(8)),
        'summary' => 'A checkout project.',
        'full_description' => 'Project details.',
        'tech_stack' => ['Laravel'],
        'is_published' => true,
    ]);

    return $project->pricingTiers()->create([
        'tier_name' => 'Single License',
        'price' => '120.00',
        'discount_price' => '89.00',
        'features' => ['Source code'],
        'file_path' => 'source/project.zip',
    ]);
}

function createCheckoutBuyer(): User
{
    $buyer = User::create([
        'name' => 'Project Buyer',
        'email' => 'buyer@example.com',
        'password' => 'secret-password',
    ]);
    $buyer->forceFill(['email_verified_at' => now()])->save();

    return $buyer;
}

function createCheckoutOrder(ProjectPricingTier $tier, User $buyer): ProjectOrder
{
    $order = ProjectOrder::create([
        'order_number' => 'ORD-'.Str::upper((string) Str::ulid()),
        'project_id' => $tier->project_id,
        'pricing_tier_id' => $tier->id,
        'customer_name' => $buyer->name,
        'customer_email' => $buyer->email,
        'amount' => '89.00',
        'currency' => 'usd',
        'payment_gateway' => 'lemonsqueezy',
        'payment_status' => 'pending',
    ]);

    LemonOrder::create(['project_order_id' => $order->id]);

    return $order;
}
