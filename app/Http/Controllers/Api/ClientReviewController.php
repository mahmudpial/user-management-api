<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClientReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ClientReviewController extends Controller
{
    /**
     * Public — list only admin-approved reviews.
     */
    public function index(): JsonResponse
    {
        $reviews = ClientReview::query()
            ->where('is_approved', true)
            ->latest('approved_at')
            ->latest('id')
            ->limit(24)
            ->get(['id', 'name', 'role', 'project', 'stars', 'quote', 'approved_at', 'created_at']);

        return response()->json([
            'status' => true,
            'data' => $reviews,
        ]);
    }

    /**
     * Public — submit a review (always saved as pending admin approval).
     */
    public function store(Request $request): JsonResponse
    {
        $cleanString = static function (mixed $value): mixed {
            return is_string($value) ? trim(strip_tags($value)) : $value;
        };

        $input = [
            'name' => $cleanString($request->input('name')),
            'role' => $cleanString($request->input('role')),
            'project' => $cleanString($request->input('project')),
            'stars' => $request->input('stars'),
            'quote' => $cleanString($request->input('quote')),
            'website' => $request->input('website'),
        ];

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'role' => ['required', 'string', 'min:2', 'max:120'],
            'project' => ['nullable', 'string', 'max:150'],
            'stars' => ['required', 'integer', 'min:1', 'max:5'],
            'quote' => ['required', 'string', 'min:10', 'max:1500'],
            'website' => ['nullable', 'string', 'max:0'],
        ])->validate();

        $review = new ClientReview([
            'name' => $validated['name'],
            'role' => $validated['role'],
            'project' => ($validated['project'] ?? '') !== '' ? $validated['project'] : null,
            'stars' => (int) $validated['stars'],
            'quote' => $validated['quote'],
            'ip_address' => $request->ip(),
        ]);

        $review->is_approved = false;
        $review->approved_at = null;
        $review->save();

        return response()->json([
            'status' => true,
            'message' => 'Thank you! Your review has been submitted and is awaiting admin approval.',
            'data' => $review->only(['id', 'name', 'role', 'project', 'stars', 'quote', 'is_approved', 'created_at']),
        ], 201);
    }

    /**
     * Admin — list all reviews with optional approval filter.
     */
    public function adminIndex(Request $request): JsonResponse
    {
        $query = ClientReview::query()->latest();

        if ($request->filled('approved')) {
            $approved = filter_var($request->input('approved'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($approved !== null) {
                $query->where('is_approved', $approved);
            }
        }

        return response()->json([
            'status' => true,
            'data' => $query->paginate(20),
        ]);
    }

    /**
     * Admin — approve a pending review.
     */
    public function approve(ClientReview $review): JsonResponse
    {
        $review->is_approved = true;
        $review->approved_at = now();
        $review->save();

        return response()->json([
            'status' => true,
            'message' => 'Review approved and published.',
            'data' => $review,
        ]);
    }

    /**
     * Admin — unapprove/hide a review.
     */
    public function reject(ClientReview $review): JsonResponse
    {
        $review->is_approved = false;
        $review->approved_at = null;
        $review->save();

        return response()->json([
            'status' => true,
            'message' => 'Review moved back to pending.',
            'data' => $review,
        ]);
    }

    /**
     * Admin — delete a review.
     */
    public function destroy(ClientReview $review): JsonResponse
    {
        $review->delete();

        return response()->json([
            'status' => true,
            'message' => 'Review deleted.',
        ]);
    }
}
