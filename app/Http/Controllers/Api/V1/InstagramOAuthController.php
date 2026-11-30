<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChannelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class InstagramOAuthController
{
    public function redirect(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer', 'exists:workspaces,id']]);
        $workspaceId = (int) $data['workspace_id'];
        $userId = (int) $request->user()->id;

        $isMember = DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $userId)->exists();
        abort_unless($isMember, 403, 'Anda tidak memiliki akses ke workspace ini.');

        $appId = (string) config('services.meta.app_id');
        $configId = (string) config('services.meta.login_config_id');
        $redirectUri = (string) config('services.meta.redirect_uri');
        abort_if($appId === '' || $configId === '' || $redirectUri === '', 503, 'Konfigurasi Meta Unified Login belum lengkap. Isi META_APP_ID, META_LOGIN_CONFIG_ID, dan META_REDIRECT_URI di server.');

        $state = Str::random(64);
        Cache::put('meta_instagram_oauth:'.$state, ['workspace_id' => $workspaceId, 'user_id' => $userId], now()->addMinutes(10));

        $query = http_build_query([
            'client_id' => $appId,
            'config_id' => $configId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'override_default_response_type' => 'true',
            'display' => 'popup',
            'prompt' => 'login',
            'state' => $state,
        ]);

        return response()->json(['data' => ['authorization_url' => 'https://www.facebook.com/dialog/oauth?'.$query]]);
    }

    public function callback(Request $request): RedirectResponse
    {
        $frontend = rtrim((string) config('services.meta.frontend_url'), '/');
        if ($request->filled('error')) {
            Log::warning('Instagram Unified Login canceled or rejected', [
                'error' => $request->query('error'),
                'error_reason' => $request->query('error_reason'),
            ]);
            return redirect()->away($frontend.'/?integration=instagram_error');
        }

        $state = (string) $request->query('state');
        $stateData = Cache::pull('meta_instagram_oauth:'.$state);
        if (!$stateData || !$request->filled('code')) {
            return redirect()->away($frontend.'/?integration=instagram_invalid_state');
        }

        // The token exchange must use the exact same redirect URI sent in the
        // authorization dialog. Read it from the same config key used by redirect().
        $appId = (string) config('services.meta.app_id');
        $appSecret = (string) config('services.meta.app_secret');
        $redirectUri = (string) config('services.meta.redirect_uri');
        $graphVersion = (string) config('services.meta.graph_version', 'v27.0');
        abort_if(
            $appId === '' || $appSecret === '' || $redirectUri === '',
            503,
            'Konfigurasi Meta OAuth belum lengkap. Pastikan META_APP_ID, META_APP_SECRET, dan META_REDIRECT_URI terisi.'
        );

        try {
            $tokenResponse = Http::acceptJson()->timeout(25)->get("https://graph.facebook.com/{$graphVersion}/oauth/access_token", [
                'client_id' => $appId,
                'client_secret' => $appSecret,
                'redirect_uri' => $redirectUri,
                'code' => (string) $request->query('code'),
            ]);

            if (!$tokenResponse->successful() || blank($tokenResponse->json('access_token'))) {
                Log::error('Meta Unified Login token exchange failed', [
                    'http_status' => $tokenResponse->status(),
                    'meta_error' => $tokenResponse->json('error.message'),
                    'meta_error_code' => $tokenResponse->json('error.code'),
                ]);
                return redirect()->away($frontend.'/?integration=instagram_token_error');
            }

            $accessToken = (string) $tokenResponse->json('access_token');

            // Read the actual granted scopes from Meta. Never assume that a scope
            // was granted merely because it is listed in the app configuration.
            $permissionsResponse = Http::acceptJson()->withToken($accessToken)->timeout(15)
                ->get("https://graph.facebook.com/{$graphVersion}/me/permissions");
            $grantedPermissions = $permissionsResponse->successful()
                ? collect($permissionsResponse->json('data', []))
                    ->filter(fn (array $permission) => ($permission['status'] ?? null) === 'granted')
                    ->pluck('permission')
                    ->values()
                    ->all()
                : [];

            if (!$permissionsResponse->successful()) {
                Log::warning('Meta permission inspection failed after Instagram login', [
                    'http_status' => $permissionsResponse->status(),
                    'meta_error_code' => $permissionsResponse->json('error.code'),
                    'meta_error' => $permissionsResponse->json('error.message'),
                ]);
            }

            $businessResponse = Http::acceptJson()->withToken($accessToken)->timeout(25)
                ->get("https://graph.facebook.com/{$graphVersion}/me", ['fields' => 'id,client_business_id']);

            if (!$businessResponse->successful()) {
                Log::error('Meta Unified Login client business lookup failed', [
                    'http_status' => $businessResponse->status(),
                    'meta_error' => $businessResponse->json('error.message'),
                    'meta_error_code' => $businessResponse->json('error.code'),
                ]);
                return redirect()->away($frontend.'/?integration=instagram_assets_error');
            }

            $businessId = (string) $businessResponse->json('client_business_id', '');
            $accountsResponse = Http::acceptJson()->withToken($accessToken)->timeout(25)
                ->get("https://graph.facebook.com/{$graphVersion}/me/assigned_instagram_accounts", [
                    'fields' => 'id,username',
                ]);

            if (!$accountsResponse->successful()) {
                Log::error('Meta Unified Login Instagram asset lookup failed', [
                    'http_status' => $accountsResponse->status(),
                    'meta_error' => $accountsResponse->json('error.message'),
                    'meta_error_code' => $accountsResponse->json('error.code'),
                ]);
                return redirect()->away($frontend.'/?integration=instagram_assets_error');
            }

            $accounts = collect($accountsResponse->json('data', []))
                ->filter(fn ($account) => !empty($account['id']))
                ->map(function (array $profile) use ($accessToken, $graphVersion): array {
                    $profileResponse = Http::acceptJson()->withToken($accessToken)->timeout(15)
                        ->get("https://graph.facebook.com/{$graphVersion}/".$profile['id'], [
                            'fields' => 'id,username,name,profile_picture_url',
                        ]);
                    return $profileResponse->successful() ? array_merge($profile, $profileResponse->json()) : $profile;
                })
                ->values();

            if ($accounts->isEmpty()) {
                Log::warning('Meta Unified Login returned no assigned Instagram accounts', [
                    'client_business_id' => $businessId ?: null,
                ]);
                return redirect()->away($frontend.'/?integration=instagram_no_accounts');
            }

            DB::transaction(function () use ($accounts, $accessToken, $businessId, $stateData, $tokenResponse, $grantedPermissions): void {
                foreach ($accounts as $profile) {
                    ChannelAccount::updateOrCreate(
                        [
                            'workspace_id' => (int) $stateData['workspace_id'],
                            'provider' => 'instagram',
                            'external_account_id' => (string) $profile['id'],
                        ],
                        [
                            'display_name' => $profile['name'] ?? $profile['username'] ?? 'Instagram',
                            'username' => $profile['username'] ?? null,
                            'status' => 'connected',
                            'token_ciphertext' => $accessToken,
                            'token_expires_at' => isset($tokenResponse['expires_in']) ? now()->addSeconds((int) $tokenResponse['expires_in']) : null,
                            'metadata' => [
                                'login_method' => 'unified_login',
                                'profile_picture_url' => $profile['profile_picture_url'] ?? null,
                                'profile_name' => $profile['name'] ?? null,
                                'client_business_id' => $businessId ?: null,
                                'permissions' => $grantedPermissions,
                                'insights_permission_required_for_facebook_login' => 'instagram_manage_insights',
                                'insights_permission_granted' => in_array('instagram_manage_insights', $grantedPermissions, true),
                            ],
                        ]
                    );
                }
            });

            // Fill the Inbox right away (after the redirect has been sent to the browser).
            $workspaceId = (int) $stateData['workspace_id'];
            $connectedIds = $accounts->pluck('id')->map(fn ($id) => (string) $id)->all();
            dispatch(function () use ($workspaceId, $connectedIds): void {
                $service = app(\App\Services\Instagram\InboxBackfillService::class);
                ChannelAccount::query()->where('workspace_id', $workspaceId)->where('provider', 'instagram')
                    ->whereIn('external_account_id', $connectedIds)->where('status', 'connected')->get()
                    ->each(function (ChannelAccount $account) use ($service): void {
                        try { $service->run($account); } catch (\Throwable $exception) {
                            Log::warning('Inbox import after connect failed', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
                        }
                    });
            })->afterResponse();

            return redirect()->away($frontend.'/?integration=instagram_connected');
        } catch (\Throwable $exception) {
            Log::error('Instagram Unified Login callback exception', [
                'exception' => get_class($exception),
                'message' => $exception->getMessage(),
            ]);
            return redirect()->away($frontend.'/?integration=instagram_token_error');
        }
    }
}
