<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\QuoteRequestReceived;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class QuoteRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'service' => ['required', 'string', 'max:150'],
            'budget' => ['nullable', 'string', 'max:100'],
            'details' => ['required', 'string', 'max:10000'],
            'payoneer_email' => ['nullable', 'email:rfc', 'max:255'],
            'website' => ['nullable', 'string', 'max:0'],
        ]);

        unset($validated['website']);

        $quoteRequest = QuoteRequest::create($validated);

        Mail::to(config('mail.contact_to'))->queue(new QuoteRequestReceived($quoteRequest));

        return response()->json([
            'success' => true,
            'message' => 'Your quote request has been received. I will contact you to discuss the scope.',
        ], 201);
    }
}
