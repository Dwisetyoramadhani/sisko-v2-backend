<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $key = Str::transliterate(Str::lower($data['email']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => ['Terlalu banyak percobaan login. Coba kembali nanti.']]);
        }
        if (! Auth::attempt($data, false)) {
            RateLimiter::hit($key, 60);
            AuditLog::record(null, 'auth.login_failed', 'user', null, null, ['email' => $data['email']]);
            throw ValidationException::withMessages(['email' => ['Email atau password tidak sesuai.']]);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        AuditLog::record($request->user()->id, 'auth.login', 'user', $request->user()->uuid);

        return response()->json(['success' => true, 'message' => 'Login berhasil', 'data' => (new UserResource($request->user()))->resolve()]);
    }

    public function logout(Request $request)
    {
        AuditLog::record($request->user()->id, 'auth.logout', 'user', $request->user()->uuid);
        $accessToken = $request->user()->currentAccessToken();
        if ($accessToken instanceof PersonalAccessToken) {
            $accessToken->delete();
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['success' => true, 'message' => 'Logout berhasil', 'data' => null]);
    }

    public function me(Request $request)
    {
        return response()->json(['success' => true, 'message' => 'Profil pengguna', 'data' => (new UserResource($request->user()))->resolve()]);
    }
}
