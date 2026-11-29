<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TwoFactorCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private function challengeKey(string $challenge): string
    {
        return '2fa:challenge:'.hash('sha256', $challenge);
    }

    private function challengeUser(string $challenge): ?User
    {
        $userId = Cache::get($this->challengeKey($challenge));
        if (! $userId) {
            return null;
        }
        $user = User::find($userId);

        return $user && $this->isAllowedUser($user) ? $user : null;
    }

    /**
     * Step 1: Validate credentials and send 2FA code via email
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $this->isAllowedUser($user)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        // Generate and send 2FA code
        TwoFactorCode::generateFor($user);

        $challenge = Str::random(64);

        Cache::put(
            $this->challengeKey($challenge),
            $user->id,
            now()->addMinutes(10)
        );

        // Return response indicating 2FA is required
        return response()->json([
            'requires_2fa' => true,
            'message' => 'Kode verifikasi telah dikirim ke email Anda.',
            'email' => $this->maskEmail($user->email),
            // 'user_id' => $user->id,
            'challenge' => $challenge,
        ]);
    }

    /**
     * Step 2: Verify 2FA code and issue token
     */
    public function verify2fa(Request $request)
    {
    $request->validate([
        'challenge' => 'required|string|size:64',
        'code' => 'required|digits:6',
    ]);

    $challenge = $request->challenge;
    $challengeKey = $this->challengeKey($challenge);

    $attemptKey = '2fa:attempts:' . hash('sha256', $challenge);
    $lockKey = '2fa:verify:lock:' . hash('sha256', $challenge);

    return Cache::lock($lockKey, 15)->block(5, function () use (
        $request,
        $challenge,
        $challengeKey,
        $attemptKey
    ) {
        // Challenge harus masih aktif.
        $user = $this->challengeUser($challenge);

        if (! $user) {
            throw ValidationException::withMessages([
                'code' => [
                    'Sesi verifikasi tidak valid atau sudah kedaluwarsa. Silakan login kembali.',
                ],
            ]);
        }

        // Periksa jumlah percobaan sebelumnya.
        $attempts = (int) Cache::get($attemptKey, 0);

        if ($attempts >= 5) {
            Cache::forget($challengeKey);

            throw ValidationException::withMessages([
                'code' => [
                    'Terlalu banyak percobaan verifikasi. Silakan login kembali.',
                ],
            ]);
        }

        // OTP diperiksa dan digunakan di dalam transaksi database.
        DB::transaction(function () use (
            $user,
            $request,
            $attemptKey,
            $challengeKey,
            $attempts
        ) {
            $twoFactorCode = TwoFactorCode::where('user_id', $user->id)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if (
                ! $twoFactorCode ||
                ! Hash::check($request->code, $twoFactorCode->code)
            ) {
                $attempts++;

                Cache::put(
                    $attemptKey,
                    $attempts,
                    now()->addMinutes(10)
                );

                if ($attempts >= 5) {
                    Cache::forget($challengeKey);

                    throw ValidationException::withMessages([
                        'code' => [
                            'Terlalu banyak percobaan verifikasi. Silakan login kembali.',
                        ],
                    ]);
                }

                throw ValidationException::withMessages([
                    'code' => [
                        'Kode verifikasi tidak valid atau sudah kadaluarsa.',
                    ],
                ]);
            }

            $twoFactorCode->update([
                'used_at' => now(),
            ]);

        });

        // Challenge hanya boleh dipakai satu kali.
        Cache::forget($challengeKey);
        Cache::forget($attemptKey);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json([
            'user' => $user,
        ]);
    });
    }

    /**
     * Resend 2FA code
     */
    public function resend2fa(Request $request)
{
    $request->validate([
        'challenge' => 'required|string|size:64',
    ]);

    $user = $this->challengeUser($request->challenge);

    if (! $user) {
        throw ValidationException::withMessages([
            'challenge' => ['Sesi verifikasi sudah kedaluwarsa. Silakan login kembali.'],
        ]);
    }

    $cooldownKey = '2fa:resend:cooldown:' . $user->id;

    if (! Cache::add($cooldownKey, true, now()->addSeconds(60))) {
        return response()->json([
            'message' => 'Tunggu 60 detik sebelum meminta kode baru.',
        ], 429);
    }

    try {
        TwoFactorCode::generateFor($user);
    } catch (\Throwable $e) {
        Cache::forget($cooldownKey);
        throw $e;
    }

    return response()->json([
        'message' => 'Kode verifikasi baru telah dikirim ke email Anda.',
        'email' => $this->maskEmail($user->email),
    ]);
}

    /**
     * Mask email address for privacy (show first 2 chars and domain)
     */
    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email);
        $name = $parts[0];
        $domain = $parts[1];

        $maskedName = substr($name, 0, 2).str_repeat('*', max(strlen($name) - 2, 3));

        return $maskedName.'@'.$domain;
    }

    private function isAllowedUser(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $allowedEmails = array_map(
            'strtolower',
            config('access.allowed_emails', [])
        );

        return in_array(
            strtolower($user->email),
            $allowedEmails,
            true
        );
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof \Laravel\Sanctum\PersonalAccessToken) {
            $token->delete();
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logged out successfully']);
    }

    public function user(Request $request)
    {
        return response()->json($request->user());
    }
}
