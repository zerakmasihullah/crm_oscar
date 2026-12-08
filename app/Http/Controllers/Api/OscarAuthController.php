<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\LoginVerificationCode;
use App\Models\User;
use App\Support\SystemControl;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class OscarAuthController extends Controller
{
    public function register(Request $request)
    {
        if (! SystemControl::registrationEnabled()) {
            return response()->json([
                'status' => false,
                'message' => 'Registration is currently disabled',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone_number' => 'nullable|string|max:30',
            'latitude' => 'nullable|string',
            'longitude' => 'nullable|string',
            'area_code' => 'nullable|string|max:10',
            'address' => 'nullable|string|max:500',
            'password' => 'required|string|min:6',
            'image' => 'nullable|image|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('profile-images', 'public');
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone_number' => $request->phone_number,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'area_code' => $request->area_code,
            'address' => $request->address,
            'password' => $request->password,
            'role' => User::ROLE_CUSTOMER,
            'is_active' => true,
            'is_staff' => false,
            'image' => $imagePath,
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'status' => true,
            'message' => 'User registered successfully',
            'user' => $this->presentUser($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 201);
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'login' => 'required|string|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::where('email', $request->login)->first();
        if ($user && ! $user->is_active) {
            return response()->json(['message' => 'User account is not active'], 403);
        }

        if (! Auth::attempt(['email' => $request->login, 'password' => $request->password])) {
            return response()->json(['message' => 'Invalid login details'], 401);
        }

        $user = User::where('email', $request->login)->firstOrFail();
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'status' => true,
            'user' => $this->presentUser($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 200);
    }

    public function logout(Request $request)
    {
        $token = $request->user()?->currentAccessToken();
        if ($token) {
            $token->delete();
        }

        return response()->json([
            'status' => true,
            'message' => 'Logged out successfully',
        ], 200);
    }

    public function user_profile(Request $request, $id)
    {
        $authId = (int) $request->user()->id;
        if ($authId !== (int) $id) {
            return response()->json([
                'status' => false,
                'message' => 'Forbidden',
            ], 403);
        }

        $user = User::findOrFail($id);

        return response()->json([
            'status' => true,
            'user' => $this->presentUser($user),
        ], 200);
    }

    public function edit_user(Request $request, $id)
    {
        $authId = (int) $request->user()->id;
        if ($authId !== (int) $id) {
            return response()->json([
                'status' => false,
                'message' => 'Forbidden',
            ], 403);
        }

        $user = User::find($id);
        if (! $user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$id,
            'phone_number' => 'nullable|string|max:30',
            'latitude' => 'nullable|string',
            'longitude' => 'nullable|string',
            'area_code' => 'nullable|string|max:10',
            'address' => 'nullable|string|max:500',
            'password' => 'nullable|string|min:6',
            'image' => 'nullable|image|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->hasFile('image')) {
            if ($user->image) {
                Storage::disk('public')->delete($user->image);
            }
            $user->image = $request->file('image')->store('profile-images', 'public');
        }

        $user->name = $request->name ?? $user->name;
        $user->email = $request->email ?? $user->email;
        $user->phone_number = $request->phone_number ?? $user->phone_number;
        $user->latitude = $request->latitude ?? $user->latitude;
        $user->longitude = $request->longitude ?? $user->longitude;
        $user->area_code = $request->area_code ?? $user->area_code;
        if ($request->has('address')) {
            $user->address = $request->address;
        }
        if ($request->filled('password')) {
            $user->password = $request->password;
        }

        $user->save();

        return response()->json([
            'status' => true,
            'message' => 'User updated successfully',
            'user' => $this->presentUser($user->fresh()),
        ], 200);
    }

    public function sendEmailLoginCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = Str::lower(trim((string) $request->input('email')));
        $existing = User::query()->where('email', $email)->first();
        if ($existing && ! $existing->is_active) {
            return response()->json(['message' => 'User account is not active'], 403);
        }

        if (! $existing && ! SystemControl::registrationEnabled()) {
            return response()->json([
                'status' => false,
                'message' => 'Registration is currently disabled',
            ], 403);
        }

        $code = $this->generateLoginCode();
        Cache::put($this->emailCodeCacheKey($email), [
            'hash' => Hash::make($code),
            'attempts' => 0,
        ], now()->addMinutes(10));

        $brandName = (string) config('app.name', 'Doner House');
        $frontend = (string) env('FRONTEND_URL', config('app.url', 'https://oscarlimerick.com'));
        $host = parse_url($frontend, PHP_URL_HOST) ?: 'oscarlimerick.com';
        $companyLine = $brandName.' | '.$host;

        try {
            Mail::to($email)->send(new LoginVerificationCode(
                $code,
                $brandName,
                $host,
                $companyLine,
            ));
        } catch (\Throwable $e) {
            Log::error('login verification email failed: '.$e->getMessage());

            return response()->json([
                'status' => false,
                'message' => 'Unable to send verification code. Please try again.',
            ], 500);
        }

        return response()->json([
            'status' => true,
            'message' => 'Verification code sent',
            'expires_in' => 600,
            // Local only: also return code so you can test without opening inbox
            ...(app()->environment('local') ? ['debug_code' => $code] : []),
        ], 200);
    }

    public function verifyEmailLoginCode(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
            'code' => 'required|string|min:4|max:12',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = Str::lower(trim((string) $request->input('email')));
        $code = Str::upper(trim((string) $request->input('code')));
        $cacheKey = $this->emailCodeCacheKey($email);
        $payload = Cache::get($cacheKey);

        if (! is_array($payload) || empty($payload['hash'])) {
            return response()->json([
                'status' => false,
                'message' => 'Code expired or not found. Request a new one.',
            ], 400);
        }

        $attempts = (int) ($payload['attempts'] ?? 0);
        if ($attempts >= 8) {
            Cache::forget($cacheKey);

            return response()->json([
                'status' => false,
                'message' => 'Too many attempts. Request a new code.',
            ], 429);
        }

        if (! Hash::check($code, (string) $payload['hash'])) {
            $payload['attempts'] = $attempts + 1;
            Cache::put($cacheKey, $payload, now()->addMinutes(10));

            return response()->json([
                'status' => false,
                'message' => 'Invalid verification code',
            ], 401);
        }

        Cache::forget($cacheKey);

        $user = User::query()->where('email', $email)->first();
        if ($user) {
            if (! $user->is_active) {
                return response()->json(['message' => 'User account is not active'], 403);
            }

            if (empty($user->email_verified_at)) {
                $user->email_verified_at = now();
                $user->save();
            }

            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'status' => true,
                'is_new' => false,
                'user' => $this->presentUser($user),
                'token' => $token,
                'token_type' => 'Bearer',
            ], 200);
        }

        if (! SystemControl::registrationEnabled()) {
            return response()->json([
                'status' => false,
                'message' => 'Registration is currently disabled',
            ], 403);
        }

        $registrationToken = Str::random(64);
        Cache::put($this->registrationTokenCacheKey($registrationToken), [
            'email' => $email,
        ], now()->addMinutes(30));

        return response()->json([
            'status' => true,
            'is_new' => true,
            'registration_token' => $registrationToken,
            'email' => $email,
        ], 200);
    }

    public function completeEmailLoginAccount(Request $request)
    {
        if (! SystemControl::registrationEnabled()) {
            return response()->json([
                'status' => false,
                'message' => 'Registration is currently disabled',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'registration_token' => 'required|string',
            'first_name' => 'required|string|min:1|max:120',
            'last_name' => 'required|string|min:1|max:120',
            'phone_number' => ['required', 'string', 'max:30', 'regex:/^[0-9]{6,15}$/'],
            'area_code' => ['nullable', 'string', 'max:10', 'regex:/^\+[0-9]{1,4}$/'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first() ?: 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $registrationToken = (string) $request->input('registration_token');
        $cacheKey = $this->registrationTokenCacheKey($registrationToken);
        $payload = Cache::get($cacheKey);

        if (! is_array($payload) || empty($payload['email'])) {
            return response()->json([
                'status' => false,
                'message' => 'Session expired. Please verify your email again.',
            ], 400);
        }

        $email = Str::lower((string) $payload['email']);
        if (User::query()->where('email', $email)->exists()) {
            Cache::forget($cacheKey);

            return response()->json([
                'status' => false,
                'message' => 'An account with this email already exists. Please log in.',
            ], 409);
        }

        $first = trim((string) $request->input('first_name'));
        $last = trim((string) $request->input('last_name'));
        $name = trim($first.' '.$last);
        $areaCode = (string) ($request->input('area_code') ?: '');
        $phoneDigits = preg_replace('/\D+/', '', (string) $request->input('phone_number')) ?: '';

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'phone_number' => $phoneDigits,
            'area_code' => $areaCode !== '' ? $areaCode : null,
            'password' => Str::random(32),
            'role' => User::ROLE_CUSTOMER,
            'is_active' => true,
            'is_staff' => false,
        ]);
        $user->email_verified_at = now();
        $user->save();

        Cache::forget($cacheKey);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'status' => true,
            'message' => 'Account completed',
            'user' => $this->presentUser($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 201);
    }

    public function forgotPassword(Request $request)
    {
        if (! SystemControl::resetPasswordEnabled()) {
            return response()->json([
                'status' => false,
                'message' => 'Password reset is currently disabled',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $status = Password::sendResetLink($request->only('email'));

        if ($status === Password::RESET_LINK_SENT || $status === Password::INVALID_USER) {
            return response()->json([
                'status' => true,
                'message' => 'A link sent! Check your email.',
            ], 200);
        }

        Log::warning('forgot password failed: '.$status);

        return response()->json([
            'status' => false,
            'message' => 'Unable to send reset link. Please try again.',
        ], 500);
    }

    public function google(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id_token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $response = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
                'id_token' => $request->input('id_token'),
            ]);

            if (! $response->successful()) {
                return response()->json([
                    'status' => false,
                    'message' => 'Invalid Google token',
                ], 400);
            }

            $payload = $response->json();
            $aud = (string) ($payload['aud'] ?? '');
            $allowed = $this->googleAllowedAudiences();
            if ($allowed !== [] && ($aud === '' || ! in_array($aud, $allowed, true))) {
                return response()->json([
                    'status' => false,
                    'message' => 'Google token audience mismatch',
                ], 400);
            }

            $email = $payload['email'] ?? null;
            if (! $email) {
                return response()->json([
                    'status' => false,
                    'message' => 'Google token missing email',
                ], 400);
            }

            $name = $payload['name']
                ?? trim(($payload['given_name'] ?? '').' '.($payload['family_name'] ?? ''))
                ?: 'Google User';

            $googleId = isset($payload['sub']) ? (string) $payload['sub'] : null;

            return $this->issueSocialUser($email, $name, [
                'google_id' => $googleId,
            ]);
        } catch (\Throwable $e) {
            Log::error('google social login failed: '.$e->getMessage());

            return response()->json([
                'status' => false,
                'message' => 'Google login failed',
            ], 500);
        }
    }

    public function apple(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id_token' => 'required|string',
            'user' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $payload = $this->verifyAppleIdentityToken((string) $request->input('id_token'));
            $sub = (string) ($payload['sub'] ?? '');
            if ($sub === '') {
                return response()->json([
                    'status' => false,
                    'message' => 'Invalid Apple token',
                ], 400);
            }

            $email = $payload['email']
                ?? data_get($request->input('user'), 'email');

            $first = trim((string) (data_get($request->input('user'), 'name.firstName') ?? ''));
            $last = trim((string) (data_get($request->input('user'), 'name.lastName') ?? ''));
            // Apple only returns name on the first authorization. Empty name
            // becomes a placeholder and needs_profile forces the complete form.
            $name = trim($first.' '.$last);

            return $this->issueSocialUser(
                is_string($email) && $email !== '' ? $email : null,
                $name,
                ['apple_id' => $sub],
            );
        } catch (\Throwable $e) {
            Log::error('apple social login failed: '.$e->getMessage());

            return response()->json([
                'status' => false,
                'message' => app()->environment('local')
                    ? 'Apple login failed: '.$e->getMessage()
                    : 'Apple login failed',
            ], 500);
        }
    }

    /**
     * @param  array{google_id?: ?string, apple_id?: ?string}  $ids
     */
    private function issueSocialUser(?string $email, string $name, array $ids = [])
    {
        $googleId = $ids['google_id'] ?? null;
        $appleId = $ids['apple_id'] ?? null;

        $user = null;
        if ($appleId) {
            $user = User::query()->where('apple_id', $appleId)->first();
        }
        if (! $user && $googleId) {
            $user = User::query()->where('google_id', $googleId)->first();
        }
        if (! $user && $email) {
            $user = User::query()->where('email', $email)->first();
        }

        if (! $user) {
            if (! $email && $appleId) {
                $email = 'apple_'.$appleId.'@privaterelay.appleid.com';
            }
            if (! $email) {
                return response()->json([
                    'status' => false,
                    'message' => 'Unable to resolve social account email',
                ], 400);
            }

            $user = User::create([
                'name' => $name !== '' ? $name : ($appleId ? 'Apple User' : 'Google User'),
                'email' => $email,
                'password' => Str::random(32),
                'role' => User::ROLE_CUSTOMER,
                'is_active' => true,
                'is_staff' => false,
                'google_id' => $googleId,
                'apple_id' => $appleId,
            ]);
            $user->email_verified_at = now();
            $user->save();
        } else {
            $dirty = false;
            if ($googleId && empty($user->google_id)) {
                $user->google_id = $googleId;
                $dirty = true;
            }
            if ($appleId && empty($user->apple_id)) {
                $user->apple_id = $appleId;
                $dirty = true;
            }
            if (empty($user->email_verified_at)) {
                $user->email_verified_at = now();
                $dirty = true;
            }
            // Upgrade placeholder names when Apple/Google finally provides a real one
            if ($name !== '' && $this->isPlaceholderSocialName((string) $user->name) && ! $this->isPlaceholderSocialName($name)) {
                $user->name = $name;
                $dirty = true;
            }
            if ($dirty) {
                $user->save();
            }
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'User account is not active'], 403);
        }

        $token = $user->createToken('auth_token')->plainTextToken;
        $fresh = $user->fresh() ?? $user;

        return response()->json([
            'status' => true,
            'user' => $this->presentUser($fresh),
            'token' => $token,
            'access' => $token,
            'token_type' => 'Bearer',
            'needs_profile' => $this->profileIncomplete($fresh),
        ], 200);
    }

    public function completeProfile(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|min:1|max:120',
            'last_name' => 'required|string|min:1|max:120',
            'phone_number' => ['required', 'string', 'max:30', 'regex:/^[0-9]{6,15}$/'],
            'area_code' => ['nullable', 'string', 'max:10', 'regex:/^\+[0-9]{1,4}$/'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first() ?: 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $first = trim((string) $request->input('first_name'));
        $last = trim((string) $request->input('last_name'));
        $areaCode = (string) ($request->input('area_code') ?: '');
        $phoneDigits = preg_replace('/\D+/', '', (string) $request->input('phone_number')) ?: '';

        $user->name = trim($first.' '.$last);
        $user->phone_number = $phoneDigits;
        $user->area_code = $areaCode !== '' ? $areaCode : null;
        if (empty($user->email_verified_at)) {
            $user->email_verified_at = now();
        }
        $user->save();

        return response()->json([
            'status' => true,
            'message' => 'Profile completed',
            'user' => $this->presentUser($user->fresh() ?? $user),
            'needs_profile' => false,
        ], 200);
    }

    private function isPlaceholderSocialName(string $name): bool
    {
        $n = Str::lower(trim($name));

        return $n === '' || in_array($n, ['apple user', 'google user'], true);
    }

    private function profileIncomplete(User $user): bool
    {
        $phone = trim((string) ($user->phone_number ?? ''));

        return $phone === '' || $this->isPlaceholderSocialName((string) $user->name);
    }

    private function presentUser(User $user): User
    {
        $user->setAttribute('image', $this->publicImageUrl($user->image));

        return $user;
    }

    private function generateLoginCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    private function emailCodeCacheKey(string $email): string
    {
        return 'email_login_code:'.sha1(Str::lower($email));
    }

    private function registrationTokenCacheKey(string $token): string
    {
        return 'email_login_registration:'.$token;
    }

    private function publicImageUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return url(Storage::disk('public')->url($path));
    }

    /**
     * @return list<string>
     */
    private function googleAllowedAudiences(): array
    {
        $ids = [
            config('services.google.client_id'),
            config('services.google.ios_client_id'),
            config('services.google.android_client_id'),
            config('services.google.web_client_id'),
        ];

        return array_values(array_unique(array_filter(array_map(
            static fn ($v) => is_string($v) && $v !== '' ? $v : null,
            $ids,
        ))));
    }

    /**
     * @return array<string, mixed>
     */
    private function verifyAppleIdentityToken(string $idToken): array
    {
        $jwks = Http::timeout(10)->get('https://appleid.apple.com/auth/keys')->json();
        if (! is_array($jwks) || empty($jwks['keys'])) {
            throw new \RuntimeException('Unable to load Apple JWKS');
        }

        $keys = JWK::parseKeySet($jwks);
        $decoded = JWT::decode($idToken, $keys);
        $payload = (array) $decoded;

        if (($payload['iss'] ?? null) !== 'https://appleid.apple.com') {
            throw new \RuntimeException('Invalid Apple token issuer');
        }

        $aud = (string) ($payload['aud'] ?? '');
        // Expo Go returns aud=host.exp.Exponent; production builds use the app bundle id.
        $extra = array_filter(array_map(
            'trim',
            explode(',', (string) env('APPLE_ALLOWED_AUDIENCES', 'host.exp.Exponent')),
        ));
        $allowedAud = array_values(array_unique(array_filter([
            config('services.apple.client_id'),
            config('services.apple.bundle_id'),
            ...$extra,
        ])));
        if ($allowedAud !== [] && ! in_array($aud, $allowedAud, true)) {
            throw new \RuntimeException(
                'Invalid Apple token audience "'.$aud.'". Expected one of: '.implode(', ', $allowedAud)
            );
        }

        $exp = (int) ($payload['exp'] ?? 0);
        if ($exp > 0 && $exp < time()) {
            throw new \RuntimeException('Apple token expired');
        }

        return $payload;
    }
}
