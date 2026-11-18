<?php

// app/Http/Controllers/Api/PasswordResetController.php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    // ── Send reset link ───────────────────────────────────────
    public function forgotPassword(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
        ]);
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($validated['email'])])
            ->first();

        if ($user) {
            $token = Str::random(64);

            DB::table('password_reset_tokens')
                ->where('email', $user->email)
                ->delete();

            DB::table('password_reset_tokens')->insert([
                'email' => $user->email,
                'token' => Hash::make($token),
                'created_at' => now(),
            ]);

            $resetUrl = rtrim((string) config('app.frontend_url'), '/')
                .'/reset-password?'.http_build_query([
                    'token' => $token,
                    'email' => $user->email,
                ]);

            Mail::to($user->email)->queue(new PasswordResetMail($user, $resetUrl));
        }

        return response()->json([
            'status' => true,
            'message' => 'If an account exists for that email, a password reset link will be sent.',
        ]);
    }

    // ── Reset password ────────────────────────────────────────
    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $record = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->first();

        if (! $record || ! Hash::check($request->token, $record->token)) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid or expired reset token.',
            ], 422);
        }

        // Token expires after 60 minutes
        if (now()->greaterThan(Carbon::parse($record->created_at)->addMinutes(60))) {
            DB::table('password_reset_tokens')
                ->where('email', $request->email)
                ->delete();

            return response()->json([
                'status' => false,
                'message' => 'Reset token has expired.',
            ], 422);
        }

        User::where('email', $request->email)
            ->update(['password' => Hash::make($request->password)]);

        DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->delete();

        return response()->json([
            'status' => true,
            'message' => 'Password updated successfully.',
        ]);
    }
}
