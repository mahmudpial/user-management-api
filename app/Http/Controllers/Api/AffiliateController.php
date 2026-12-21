<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AffiliateClick;
use App\Models\AffiliateLink;
use App\Models\AffiliateResource;
use App\Models\Post;
use App\Models\PremiumProject;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AffiliateController extends Controller
{
    public function resources(Request $request): JsonResponse
    {
        $query = AffiliateResource::query()
            ->where('is_active', true)
            ->with(['links' => fn ($q) => $q->where('is_active', true)->orderBy('id')])
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($request->filled('category') && $request->string('category')->toString() !== 'all') {
            $query->where('category', $request->string('category')->toString());
        }

        $resources = $query->get()->map(function (AffiliateResource $resource) {
            $primaryLink = $resource->links->first();

            return [
                'id' => $resource->id,
                'slug' => $resource->slug,
                'name' => $resource->name,
                'category' => $resource->category,
                'badge' => $resource->badge,
                'pricing' => $resource->pricing_note,
                'description' => $resource->description,
                'features' => $resource->features ?? [],
                'platforms' => $resource->platforms ?? [],
                'official_url' => $resource->official_url,
                'domainLabel' => $resource->domain_label,
                'is_affiliate' => $resource->is_affiliate,
                'is_featured' => $resource->is_featured,
                'redirect_slug' => $primaryLink?->slug,
            ];
        });

        return response()->json([
            'status' => true,
            'data' => $resources,
        ]);
    }

    public function redirect(Request $request, string $slug): RedirectResponse|JsonResponse
    {
        $link = AffiliateLink::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (! $link) {
            return response()->json([
                'status' => false,
                'message' => 'Affiliate link not found or inactive.',
            ], 404);
        }

        if (! AffiliateLink::isSafeDestinationUrl($link->destination_url, $link->allowed_domain)) {
            return response()->json([
                'status' => false,
                'message' => 'Destination URL failed security validation.',
            ], 422);
        }

        $this->recordClick($request, $link);

        return redirect()
            ->away($link->destination_url, 302)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function resolve(Request $request, string $slug): JsonResponse
    {
        $link = AffiliateLink::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (! $link) {
            return response()->json([
                'status' => false,
                'message' => 'Affiliate link not found or inactive.',
            ], 404);
        }

        if (! AffiliateLink::isSafeDestinationUrl($link->destination_url, $link->allowed_domain)) {
            return response()->json([
                'status' => false,
                'message' => 'Destination URL failed security validation.',
            ], 422);
        }

        $this->recordClick($request, $link);

        return response()->json([
            'status' => true,
            'data' => [
                'slug' => $link->slug,
                'label' => $link->label,
                'destination_url' => $link->destination_url,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function sitemap(): Response
    {
        $baseUrl = rtrim((string) config('app.frontend_url', 'https://www.pialsoftdev.me'), '/');
        $today = now()->toDateString();

        $urls = [
            ['loc' => $baseUrl.'/', 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => $baseUrl.'/about', 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.9'],
            ['loc' => $baseUrl.'/portfolio', 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.9'],
            ['loc' => $baseUrl.'/products', 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.9'],
            ['loc' => $baseUrl.'/resources', 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.9'],
            ['loc' => $baseUrl.'/services', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['loc' => $baseUrl.'/blog', 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.9'],
            ['loc' => $baseUrl.'/contact', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['loc' => $baseUrl.'/affiliate-disclosure', 'lastmod' => $today, 'changefreq' => 'yearly', 'priority' => '0.4'],
            ['loc' => $baseUrl.'/privacy-policy', 'lastmod' => $today, 'changefreq' => 'yearly', 'priority' => '0.4'],
            ['loc' => $baseUrl.'/terms', 'lastmod' => $today, 'changefreq' => 'yearly', 'priority' => '0.4'],
        ];

        Post::query()
            ->where('status', 'published')
            ->select(['slug', 'updated_at'])
            ->orderByDesc('updated_at')
            ->get()
            ->each(function (Post $post) use (&$urls, $baseUrl, $today) {
                if (! $post->slug) {
                    return;
                }
                $urls[] = [
                    'loc' => $baseUrl.'/blog/'.rawurlencode($post->slug),
                    'lastmod' => $post->updated_at?->toDateString() ?? $today,
                    'changefreq' => 'weekly',
                    'priority' => '0.8',
                ];
            });

        PremiumProject::query()
            ->where('is_published', true)
            ->select(['slug', 'updated_at'])
            ->orderBy('order')
            ->get()
            ->each(function (PremiumProject $project) use (&$urls, $baseUrl, $today) {
                if (! $project->slug) {
                    return;
                }
                $urls[] = [
                    'loc' => $baseUrl.'/products/'.rawurlencode($project->slug),
                    'lastmod' => $project->updated_at?->toDateString() ?? $today,
                    'changefreq' => 'weekly',
                    'priority' => '0.8',
                ];
            });

        Project::query()
            ->select(['slug', 'updated_at'])
            ->orderByDesc('updated_at')
            ->get()
            ->each(function (Project $project) use (&$urls, $baseUrl, $today) {
                if (! $project->slug) {
                    return;
                }
                $urls[] = [
                    'loc' => $baseUrl.'/portfolio/'.rawurlencode($project->slug),
                    'lastmod' => $project->updated_at?->toDateString() ?? $today,
                    'changefreq' => 'monthly',
                    'priority' => '0.7',
                ];
            });

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>'];
        $xml[] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $u) {
            $xml[] = '  <url>';
            $xml[] = '    <loc>'.htmlspecialchars($u['loc'], ENT_XML1, 'UTF-8').'</loc>';
            $xml[] = '    <lastmod>'.$u['lastmod'].'</lastmod>';
            $xml[] = '    <changefreq>'.$u['changefreq'].'</changefreq>';
            $xml[] = '    <priority>'.$u['priority'].'</priority>';
            $xml[] = '  </url>';
        }
        $xml[] = '</urlset>';

        return response(implode("\n", $xml), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function recordClick(Request $request, AffiliateLink $link): void
    {
        $userAgent = (string) $request->userAgent();
        [$uaCategory, $isSuspicious] = $this->classifyUserAgent($userAgent);

        $referrer = (string) $request->headers->get('referer', '');
        $referrerDomain = $referrer !== '' ? AffiliateLink::extractHost($referrer) : null;

        $source = $request->query('src') ?: $request->query('utm_source');
        $campaign = $request->query('campaign') ?: $request->query('utm_campaign') ?: $link->campaign_name;

        DB::transaction(function () use ($link, $source, $campaign, $referrerDomain, $uaCategory, $isSuspicious) {
            AffiliateClick::create([
                'affiliate_link_id' => $link->id,
                'source' => is_string($source) ? substr(trim($source), 0, 64) : null,
                'campaign' => is_string($campaign) ? substr(trim($campaign), 0, 64) : null,
                'referrer_domain' => $referrerDomain ? substr($referrerDomain, 0, 255) : null,
                'user_agent_category' => $uaCategory,
                'is_suspicious' => $isSuspicious,
                'clicked_at' => now(),
            ]);

            if (! $isSuspicious) {
                $link->increment('clicks_count');
            }
        });
    }

    private function classifyUserAgent(string $ua): array
    {
        $lower = strtolower($ua);
        if ($lower === '' || preg_match('/bot|crawl|spider|slurp|curl|wget|python|scrapy|headless|lighthouse/', $lower)) {
            return ['bot', true];
        }
        if (preg_match('/ipad|tablet|playbook|silk/', $lower)) {
            return ['tablet', false];
        }
        if (preg_match('/mobile|iphone|android|blackberry|phone/', $lower)) {
            return ['mobile', false];
        }

        return ['desktop', false];
    }
}
