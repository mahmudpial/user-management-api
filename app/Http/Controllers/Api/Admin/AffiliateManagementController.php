<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AffiliateClick;
use App\Models\AffiliateLink;
use App\Models\AffiliateResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AffiliateManagementController extends Controller
{
    public function stats(): JsonResponse
    {
        $totalResources = AffiliateResource::count();
        $activeResources = AffiliateResource::where('is_active', true)->count();
        $totalLinks = AffiliateLink::count();
        $activeLinks = AffiliateLink::where('is_active', true)->count();
        $totalClicks = (int) AffiliateLink::sum('clicks_count');
        $clicksLast30Days = AffiliateClick::where('is_suspicious', false)
            ->where('clicked_at', '>=', now()->subDays(30))
            ->count();
        $suspiciousClicks = AffiliateClick::where('is_suspicious', true)->count();

        $topLinks = AffiliateLink::query()
            ->with('resource:id,name,category')
            ->orderByDesc('clicks_count')
            ->limit(10)
            ->get(['id', 'affiliate_resource_id', 'slug', 'label', 'allowed_domain', 'is_active', 'clicks_count']);

        $clicksBySource = AffiliateClick::query()
            ->select(DB::raw("COALESCE(NULLIF(source, ''), 'direct') as source_name"), DB::raw('COUNT(*) as total'))
            ->where('is_suspicious', false)
            ->groupBy('source_name')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'total_resources' => $totalResources,
                'active_resources' => $activeResources,
                'total_links' => $totalLinks,
                'active_links' => $activeLinks,
                'total_clicks' => $totalClicks,
                'clicks_last_30_days' => $clicksLast30Days,
                'suspicious_clicks' => $suspiciousClicks,
                'top_links' => $topLinks,
                'clicks_by_source' => $clicksBySource,
            ],
        ]);
    }

    public function indexResources(): JsonResponse
    {
        $resources = AffiliateResource::query()
            ->with('links:id,affiliate_resource_id,slug,label,is_active,clicks_count')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'status' => true,
            'data' => $resources,
        ]);
    }

    public function storeResource(Request $request): JsonResponse
    {
        $validated = $this->validateResource($request);

        if (! AffiliateLink::isSafeDestinationUrl($validated['official_url'])) {
            return response()->json([
                'status' => false,
                'message' => 'Official URL must be a valid public HTTPS URL.',
            ], 422);
        }

        $validated['slug'] = ! empty($validated['slug'])
            ? Str::slug($validated['slug'])
            : Str::slug($validated['name']);

        if (AffiliateResource::where('slug', $validated['slug'])->exists()) {
            $validated['slug'] .= '-'.Str::lower(Str::random(4));
        }

        $resource = AffiliateResource::create($validated);

        return response()->json([
            'status' => true,
            'message' => 'Resource created successfully.',
            'data' => $resource,
        ], 201);
    }

    public function updateResource(Request $request, AffiliateResource $resource): JsonResponse
    {
        $validated = $this->validateResource($request, $resource->id);

        if (! AffiliateLink::isSafeDestinationUrl($validated['official_url'])) {
            return response()->json([
                'status' => false,
                'message' => 'Official URL must be a valid public HTTPS URL.',
            ], 422);
        }

        if (! empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['slug']);
        }

        $resource->update($validated);

        return response()->json([
            'status' => true,
            'message' => 'Resource updated successfully.',
            'data' => $resource->fresh(),
        ]);
    }

    public function destroyResource(AffiliateResource $resource): JsonResponse
    {
        $resource->delete();

        return response()->json([
            'status' => true,
            'message' => 'Resource deleted successfully.',
        ]);
    }

    public function indexLinks(): JsonResponse
    {
        $links = AffiliateLink::query()
            ->with('resource:id,name,category')
            ->orderByDesc('clicks_count')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'status' => true,
            'data' => $links,
        ]);
    }

    public function storeLink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'affiliate_resource_id' => ['nullable', 'integer', 'exists:affiliate_resources,id'],
            'label' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/i', Rule::unique('affiliate_links', 'slug')],
            'destination_url' => ['required', 'url', 'max:2048'],
            'campaign_name' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ]);

        if (! AffiliateLink::isSafeDestinationUrl($validated['destination_url'])) {
            return response()->json([
                'status' => false,
                'message' => 'Destination URL must be a valid public HTTPS URL.',
            ], 422);
        }

        $slug = ! empty($validated['slug'])
            ? Str::slug($validated['slug'])
            : Str::slug($validated['label']);

        if (AffiliateLink::where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(4));
        }

        $link = AffiliateLink::create([
            'affiliate_resource_id' => $validated['affiliate_resource_id'] ?? null,
            'label' => trim($validated['label']),
            'slug' => $slug,
            'destination_url' => trim($validated['destination_url']),
            'allowed_domain' => AffiliateLink::extractHost($validated['destination_url']),
            'campaign_name' => isset($validated['campaign_name']) ? trim($validated['campaign_name']) : null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Affiliate link created successfully.',
            'data' => $link->load('resource:id,name,category'),
        ], 201);
    }

    public function updateLink(Request $request, AffiliateLink $link): JsonResponse
    {
        $validated = $request->validate([
            'affiliate_resource_id' => ['nullable', 'integer', 'exists:affiliate_resources,id'],
            'label' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/i', Rule::unique('affiliate_links', 'slug')->ignore($link->id)],
            'destination_url' => ['required', 'url', 'max:2048'],
            'campaign_name' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ]);

        if (! AffiliateLink::isSafeDestinationUrl($validated['destination_url'])) {
            return response()->json([
                'status' => false,
                'message' => 'Destination URL must be a valid public HTTPS URL.',
            ], 422);
        }

        $link->update([
            'affiliate_resource_id' => $validated['affiliate_resource_id'] ?? null,
            'label' => trim($validated['label']),
            'slug' => Str::slug($validated['slug']),
            'destination_url' => trim($validated['destination_url']),
            'allowed_domain' => AffiliateLink::extractHost($validated['destination_url']),
            'campaign_name' => isset($validated['campaign_name']) ? trim($validated['campaign_name']) : null,
            'is_active' => $validated['is_active'] ?? $link->is_active,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Affiliate link updated successfully.',
            'data' => $link->fresh()->load('resource:id,name,category'),
        ]);
    }

    public function destroyLink(AffiliateLink $link): JsonResponse
    {
        $link->delete();

        return response()->json([
            'status' => true,
            'message' => 'Affiliate link deleted successfully.',
        ]);
    }

    private function validateResource(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:120',
                'regex:/^[a-z0-9-]+$/i',
                Rule::unique('affiliate_resources', 'slug')->ignore($ignoreId),
            ],
            'category' => ['required', 'string', Rule::in(['hosting', 'developer-tools', 'ai-tools', 'ecommerce'])],
            'badge' => ['nullable', 'string', 'max:80'],
            'pricing_note' => ['nullable', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:4000'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'max:255'],
            'platforms' => ['nullable', 'array'],
            'platforms.*' => ['string', 'max:80'],
            'official_url' => ['required', 'url', 'max:2048'],
            'is_affiliate' => ['boolean'],
            'is_featured' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
    }
}
