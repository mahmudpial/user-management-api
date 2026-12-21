<?php

namespace Tests\Feature;

use App\Models\AffiliateClick;
use App\Models\AffiliateLink;
use App\Models\AffiliateResource;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\AffiliateResourceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AffiliateSystemTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role = 'user'): User
    {
        return User::create([
            'name' => $role === 'admin' ? 'Admin Pial' : 'Regular Reader',
            'email' => $role.'-'.uniqid().'@example.com',
            'password' => Hash::make('secret123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    public function test_public_resources_only_returns_active_items_with_primary_redirect_slug(): void
    {
        $active = AffiliateResource::create([
            'name' => 'DigitalOcean',
            'slug' => 'digitalocean',
            'category' => 'hosting',
            'description' => 'Cloud VPS & Managed DBs',
            'official_url' => 'https://www.digitalocean.com/',
            'is_active' => true,
        ]);

        AffiliateResource::create([
            'name' => 'Draft Tool',
            'slug' => 'draft-tool',
            'category' => 'developer-tools',
            'description' => 'Hidden resource',
            'official_url' => 'https://example.com/',
            'is_active' => false,
        ]);

        AffiliateLink::create([
            'affiliate_resource_id' => $active->id,
            'label' => 'DigitalOcean Ref',
            'slug' => 'do-hosting',
            'destination_url' => 'https://www.digitalocean.com/?ref=pial',
            'allowed_domain' => 'www.digitalocean.com',
            'is_active' => true,
        ]);

        $this->getJson('/api/affiliate/resources')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'digitalocean')
            ->assertJsonPath('data.0.redirect_slug', 'do-hosting');
    }

    public function test_go_redirect_logs_anonymized_click_and_redirects_to_approved_url(): void
    {
        $link = AffiliateLink::create([
            'label' => 'Cloudways Laravel',
            'slug' => 'cloudways',
            'destination_url' => 'https://www.cloudways.com/en/?id=12345',
            'allowed_domain' => 'cloudways.com',
            'campaign_name' => 'laravel-guide',
            'is_active' => true,
        ]);

        $response = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36',
            'Referer' => 'https://www.pialsoftdev.me/resources',
        ])->get('/api/go/cloudways?src=blog');

        $response->assertRedirect('https://www.cloudways.com/en/?id=12345');
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->assertEquals(1, $link->fresh()->clicks_count);
        $this->assertDatabaseHas('affiliate_clicks', [
            'affiliate_link_id' => $link->id,
            'source' => 'blog',
            'campaign' => 'laravel-guide',
            'referrer_domain' => 'www.pialsoftdev.me',
            'user_agent_category' => 'desktop',
            'is_suspicious' => false,
        ]);
    }

    public function test_invalid_or_inactive_affiliate_slug_returns_404(): void
    {
        AffiliateLink::create([
            'label' => 'Disabled Partner',
            'slug' => 'paused-partner',
            'destination_url' => 'https://example.com/offer',
            'allowed_domain' => 'example.com',
            'is_active' => false,
        ]);

        $this->getJson('/api/go/does-not-exist')->assertNotFound();
        $this->getJson('/api/go/paused-partner')->assertNotFound();
    }

    public function test_tampered_destination_domain_is_blocked_from_redirecting(): void
    {
        AffiliateLink::create([
            'label' => 'Tampered Link',
            'slug' => 'tampered',
            'destination_url' => 'https://evil-phish.example.net/steal',
            'allowed_domain' => 'cloudways.com',
            'is_active' => true,
        ]);

        $this->getJson('/api/go/tampered')->assertStatus(422);
        $this->assertEquals(0, AffiliateClick::count());
    }

    public function test_non_admin_cannot_access_admin_affiliate_endpoints(): void
    {
        $user = $this->createUser('user');

        $this->actingAs($user, 'api')
            ->getJson('/api/admin/affiliate/stats')
            ->assertForbidden();

        $this->actingAs($user, 'api')
            ->postJson('/api/admin/affiliate/links', [
                'label' => 'Unauthorized',
                'destination_url' => 'https://example.com',
            ])
            ->assertForbidden();
    }

    public function test_admin_can_crud_resources_and_links_and_view_stats(): void
    {
        $admin = $this->createUser('admin');

        $resResp = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/affiliate/resources', [
                'name' => 'Hostinger VPS',
                'category' => 'hosting',
                'pricing_note' => 'From $4.99/mo',
                'description' => 'Budget KVM VPS for Laravel.',
                'official_url' => 'https://www.hostinger.com/vps-hosting',
                'features' => ['NVMe Storage', 'Root SSH'],
                'platforms' => ['Ubuntu', 'Docker'],
                'is_affiliate' => true,
                'is_active' => true,
            ])
            ->assertCreated();

        $resourceId = $resResp->json('data.id');

        // Reject unsafe http:// URL
        $this->actingAs($admin, 'api')
            ->postJson('/api/admin/affiliate/links', [
                'affiliate_resource_id' => $resourceId,
                'label' => 'Unsafe Link',
                'destination_url' => 'http://localhost/admin',
            ])
            ->assertStatus(422);

        $linkResp = $this->actingAs($admin, 'api')
            ->postJson('/api/admin/affiliate/links', [
                'affiliate_resource_id' => $resourceId,
                'label' => 'Hostinger VPS Ref',
                'slug' => 'hostinger-vps',
                'destination_url' => 'https://www.hostinger.com/vps-hosting?ref=pial',
                'campaign_name' => 'resources-page',
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.allowed_domain', 'www.hostinger.com');

        $linkId = $linkResp->json('data.id');

        $this->actingAs($admin, 'api')
            ->getJson('/api/admin/affiliate/stats')
            ->assertOk()
            ->assertJsonPath('data.total_resources', 1)
            ->assertJsonPath('data.total_links', 1);

        $this->actingAs($admin, 'api')
            ->deleteJson("/api/admin/affiliate/links/{$linkId}")
            ->assertOk();

        $this->actingAs($admin, 'api')
            ->deleteJson("/api/admin/affiliate/resources/{$resourceId}")
            ->assertOk();
    }

    public function test_dynamic_sitemap_returns_valid_xml_with_published_posts(): void
    {
        $admin = $this->createUser('admin');
        Post::create([
            'user_id' => $admin->id,
            'title' => 'Best Hosting for Laravel 12',
            'slug' => 'best-hosting-laravel-12',
            'body' => '<p>Guide body</p>',
            'status' => 'published',
        ]);

        $response = $this->get('/api/sitemap.xml');
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $response->assertSee('/blog/best-hosting-laravel-12', false);
        $response->assertSee('/resources', false);
    }

    public function test_affiliate_resource_seeder_is_idempotent(): void
    {
        $this->seed(AffiliateResourceSeeder::class);
        $firstCount = AffiliateResource::count();
        $firstLinkCount = AffiliateLink::count();

        $this->seed(AffiliateResourceSeeder::class);

        $this->assertGreaterThanOrEqual(9, $firstCount);
        $this->assertGreaterThanOrEqual(4, $firstLinkCount);
        $this->assertEquals($firstCount, AffiliateResource::count());
        $this->assertEquals($firstLinkCount, AffiliateLink::count());
    }
}
