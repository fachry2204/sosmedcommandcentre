<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChannelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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

        $appId = config('services.meta.app_id');
        $redirectUri = config('services.meta.redirect_uri');
        abort_if(blank($appId) || blank($redirectUri), 503, 'Konfigurasi Meta OAuth belum lengkap.');

        $state = Str::random(64);
        Cache::put('meta_instagram_oauth:'.$state, ['workspace_id' => $workspaceId, 'user_id' => $userId], now()->addMinutes(10));

        $query = http_build_query([
            'client_id' => $appId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(',', ['instagram_business_basic', 'instagram_business_manage_comments', 'instagram_business_manage_messages', 'instagram_business_manage_insights']),
            'state' => $state,
        ]);

        return response()->json(['data' => ['authorization_url' => 'https://www.instagram.com/oauth/authorize?'.$query]]);
    }

    public function callback(Request $request): RedirectResponse
    {
        $frontend = rtrim((string) config('services.meta.frontend_url'), '/');
        if ($request->filled('error')) {
            return redirect()->away($frontend.'/?integration=instagram_error');
        }

        $state = (string) $request->query('state');
        $stateData = Cache::pull('meta_instagram_oauth:'.$state);
        if (!$stateData || !$request->filled('code')) {
            return redirect()->away($frontend.'/?integration=instagram_invalid_state');
        }

        $appId = (string) config('services.meta.app_id');
        $appSecret = (string) config('services.meta.app_secret');
        $redirectUri = (string) config('services.meta.redirect_uri');

        $shortResponse = Http::asForm()->post('https://api.instagram.com/oauth/access_token', [
            'client_id' => $appId,
            'client_secret' => $appSecret,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
            'code' => $request->query('code'),
        ])->throw()->json();

        $shortToken = $shortResponse['access_token'] ?? null;
        abort_unless(is_string($shortToken) && $shortToken !== '', 502, 'Meta tidak mengembalikan access token.');

        $longResponse = Http::get('https://graph.instagram.com/access_token', [
            'grant_type' => 'ig_exchange_token',
            'client_secret' => $appSecret,
            'access_token' => $shortToken,
        ])->throw()->json();

        $longToken = $longResponse['access_token'] ?? null;
        abort_unless(is_string($longToken) && $longToken !== '', 502, 'Gagal memperoleh long-lived token Instagram.');

        $profile = Http::get('https://graph.instagram.com/me', [
            'fields' => 'user_id,username,name',
            'access_token' => $longToken,
        ])->throw()->json();

        $externalId = (string) ($profile['user_id'] ?? $profile['id'] ?? '');
        abort_if($externalId === '', 502, 'ID akun Instagram tidak ditemukan dari respons Meta.');

        ChannelAccount::updateOrCreate(
            [
                'workspace_id' => (int) $stateData['workspace_id'],
                'provider' => 'instagram',
                'external_account_id' => $externalId,
            ],
            [
                'display_name' => $profile['name'] ?? $profile['username'] ?? 'Instagram',
                'username' => $profile['username'] ?? null,
                'status' => 'connected',
                'token_ciphertext' => $longToken,
                'token_expires_at' => isset($longResponse['expires_in']) ? now()->addSeconds((int) $longResponse['expires_in']) : null,
                'metadata' => ['scopes' => ['instagram_business_basic', 'instagram_business_manage_comments', 'instagram_business_manage_messages', 'instagram_business_manage_insights']],
            ]
        );

        return redirect()->away($frontend.'/?integration=instagram_connected');
    }
}
