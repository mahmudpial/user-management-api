<?php

use App\Mail\QuoteRequestReceived;
use Illuminate\Support\Facades\Mail;

test('quote request is saved and its notification is queued', function (): void {
    Mail::fake();
    config(['mail.contact_to' => 'pialsoftdev@gmail.com']);

    $response = $this->postJson('/api/quote-requests', [
        'name' => 'Jordan Example',
        'email' => 'jordan@example.com',
        'service' => 'Laravel API development',
        'budget' => '$1,000-$2,000',
        'details' => 'I need a secure REST API for my product.',
        'payoneer_email' => 'jordan.payoneer@example.com',
        'website' => '',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true);

    $this->assertDatabaseHas('quote_requests', [
        'name' => 'Jordan Example',
        'email' => 'jordan@example.com',
        'service' => 'Laravel API development',
        'budget' => '$1,000-$2,000',
        'payoneer_email' => 'jordan.payoneer@example.com',
        'status' => 'new',
    ]);

    Mail::assertQueued(QuoteRequestReceived::class, function (QuoteRequestReceived $mail): bool {
        return $mail->hasTo('pialsoftdev@gmail.com')
            && $mail->envelope()->replyTo[0]->address === 'jordan@example.com'
            && str_contains($mail->render(), 'I need a secure REST API for my product.');
    });
});

test('quote request validates required fields and optional email fields', function (): void {
    $this->postJson('/api/quote-requests', [
        'name' => '',
        'email' => 'invalid',
        'service' => '',
        'budget' => '',
        'details' => '',
        'payoneer_email' => 'invalid',
        'website' => '',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'email', 'service', 'details', 'payoneer_email']);

    $this->assertDatabaseCount('quote_requests', 0);
});

test('quote request rejects a filled honeypot without saving it', function (): void {
    $this->postJson('/api/quote-requests', [
        'name' => 'Spam Bot',
        'email' => 'bot@example.com',
        'service' => 'Laravel API development',
        'details' => 'Automated submission.',
        'website' => 'https://spam.example',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['website']);

    $this->assertDatabaseCount('quote_requests', 0);
});

test('quote request endpoint is limited to five submissions per minute', function (): void {
    Mail::fake();
    $payload = [
        'name' => 'Jordan Example',
        'email' => 'jordan@example.com',
        'service' => 'Laravel API development',
        'details' => 'I need a secure REST API for my product.',
        'website' => '',
    ];

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/quote-requests', $payload)->assertCreated();
    }

    $this->postJson('/api/quote-requests', $payload)->assertTooManyRequests();
});
