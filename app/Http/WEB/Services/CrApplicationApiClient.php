<?php

namespace App\Http\WEB\Services;

use App\Http\Controllers\API\AuthController;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

class CrApplicationApiClient
{
    private const SESSION_TOKEN_KEY = 'cr_api_token';
    private const SESSION_EXPIRES_KEY = 'cr_api_token_expires_at';

    public function authenticateWithCredentials(Request $request, string $username, string $password): array
    {
        $baseUrl = rtrim((string) config('services.cr_application_api.base_url', ''), '/');
        $loginEndpoint = '/' . ltrim((string) config('services.cr_application_api.login_endpoint', '/auth/login'), '/');

        if ($baseUrl !== '') {
            $response = Http::timeout((int) config('services.cr_application_api.timeout', 15))
                ->acceptJson()
                ->post($baseUrl . $loginEndpoint, [
                    'username' => $username,
                    'password' => $password,
                ]);

            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'message' => $response->json('error') ?? $response->json('message') ?? 'Autentikasi CR_Application API gagal.',
                ];
            }

            $token = (string) ($response->json('token') ?? '');
        } else {
            // Internal dispatch ke AuthController API tanpa expose token ke client
            $apiRequest = Request::create($loginEndpoint, 'POST', [
                'username' => $username,
                'password' => $password,
            ]);
            $apiRequest->headers->set('Accept', 'application/json');
            $apiRequest->setUserResolver(static fn () => Auth::user());
            $apiResponse = app(AuthController::class)->login($apiRequest);

            if ($apiResponse->getStatusCode() !== 200) {
                $payload = json_decode((string) $apiResponse->getContent(), true) ?? [];
                return [
                    'ok' => false,
                    'message' => $payload['error'] ?? $payload['message'] ?? 'Autentikasi CR_Application API gagal.',
                ];
            }

            $payload = json_decode((string) $apiResponse->getContent(), true) ?? [];
            $token = (string) ($payload['token'] ?? '');
        }

        if ($token === '') {
            return [
                'ok' => false,
                'message' => 'Token CR_Application API tidak ditemukan pada response.',
            ];
        }

        $expiresAt = Carbon::now('Asia/Jakarta')->addDay()->toIso8601String();
        $request->session()->put(self::SESSION_TOKEN_KEY, $token);
        $request->session()->put(self::SESSION_EXPIRES_KEY, $expiresAt);

        return ['ok' => true, 'expires_at' => $expiresAt];
    }

    public function issueTokenForUser(Request $request, User $user): void
    {
        $token = $user->createToken('web-cr-api-' . $user->id)->plainTextToken;
        $tokenModel = $user->tokens()->latest()->first();
        $expiresAt = Carbon::now('Asia/Jakarta')->addDay();

        if ($tokenModel) {
            $tokenModel->update(['expires_at' => $expiresAt]);
        }

        $request->session()->put(self::SESSION_TOKEN_KEY, $token);
        $request->session()->put(self::SESSION_EXPIRES_KEY, $expiresAt->toIso8601String());
    }

    public function clearSessionToken(Request $request, ?User $user = null): void
    {
        $token = (string) $request->session()->pull(self::SESSION_TOKEN_KEY, '');
        $request->session()->forget(self::SESSION_EXPIRES_KEY);

        if ($user && $token !== '' && str_contains($token, '|')) {
            [$tokenId] = explode('|', $token, 2);
            $user->tokens()->where('id', $tokenId)->delete();
        }
    }

    public function isTokenValid(Request $request): bool
    {
        $token = (string) $request->session()->get(self::SESSION_TOKEN_KEY, '');
        $expiresAt = $request->session()->get(self::SESSION_EXPIRES_KEY);

        if ($token === '' || !$expiresAt) {
            return false;
        }

        return Carbon::parse($expiresAt)->isFuture();
    }

    public function getSafeStatus(Request $request): array
    {
        $connected = $this->isTokenValid($request);

        return [
            'connected' => $connected,
            'expires_at' => $connected ? $request->session()->get(self::SESSION_EXPIRES_KEY) : null,
            'endpoint' => config('services.cr_application_api.login_endpoint', '/auth/login'),
        ];
    }
}
