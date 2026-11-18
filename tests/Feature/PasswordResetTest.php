<?php

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

test('forgot password uses a generic response and queues a reset email only for registered accounts', function (): void {
    Mail::fake();
    config(['app.frontend_url' => 'https://portfolio.example.test']);
    $user = User::create([
        'name' => 'Reset Buyer',
        'email' => 'reset@example.com',
        'password' => 'old-password',
    ]);

    $registeredResponse = $this->postJson('/api/auth/forgot-password', [
        'email' => $user->email,
    ]);
    $unknownResponse = $this->postJson('/api/auth/forgot-password', [
        'email' => 'unknown@example.com',
    ]);

    $expectedResponse = [
        'status' => true,
        'message' => 'If an account exists for that email, a password reset link will be sent.',
    ];
    $registeredResponse->assertOk()->assertExactJson($expectedResponse);
    $unknownResponse->assertOk()->assertExactJson($expectedResponse);
    $this->assertDatabaseCount('password_reset_tokens', 1);

    Mail::assertQueued(PasswordResetMail::class, function (PasswordResetMail $mail) use ($user): bool {
        $html = $mail->render();

        return $mail->hasTo($user->email)
            && str_contains($html, 'https://portfolio.example.test/reset-password?')
            && str_contains($html, 'token=')
            && str_contains($html, 'email=reset%40example.com');
    });
});

test('reset password accepts a valid token and updates the password', function (): void {
    $user = User::create([
        'name' => 'Reset Buyer',
        'email' => 'reset@example.com',
        'password' => 'old-password',
    ]);
    $token = 'one-time-reset-token';

    DB::table('password_reset_tokens')->insert([
        'email' => $user->email,
        'token' => Hash::make($token),
        'created_at' => now(),
    ]);

    $this->postJson('/api/auth/reset-password', [
        'email' => $user->email,
        'token' => $token,
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])->assertOk()
        ->assertJsonPath('status', true);

    expect(Hash::check('new-secure-password', $user->fresh()->password))->toBeTrue();
    $this->assertDatabaseCount('password_reset_tokens', 0);
});

test('forgot password endpoint rate limits requests', function (): void {
    Mail::fake();
    $payload = ['email' => 'unknown@example.com'];

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('/api/auth/forgot-password', $payload)->assertOk();
    }

    $this->postJson('/api/auth/forgot-password', $payload)->assertTooManyRequests();
});
