<?php

namespace App\Console\Commands;

use App\Models\ChannelAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class RefreshInstagramTokens extends Command
{
    protected $signature = 'instagram:refresh-tokens';

    protected $description = 'Refresh Instagram long-lived access tokens before expiry';

    public function handle(): int
    {
        ChannelAccount::query()
            ->where('provider', 'instagram')
            ->where('status', 'connected')
            ->whereNotNull('token_expires_at')
            ->where('token_expires_at', '<=', now())
            ->chunkById(100, function ($accounts): void {
                foreach ($accounts as $account) {
                    $account->forceFill(['status' => 'reauth_required', 'token_ciphertext' => null])->save();
                    Log::warning('Instagram token expired; reauthorization required.', ['channel_account_id' => $account->id]);
                }
            });

        $accounts = ChannelAccount::query()
            ->where('provider', 'instagram')
            ->where('status', 'connected')
            ->whereNotNull('token_expires_at')
            ->where('token_expires_at', '>', now()->addDay())
            ->where('token_expires_at', '<=', now()->addDays(10))
            ->get();

        foreach ($accounts as $account) {
            $response = Http::timeout(20)->get('https://graph.instagram.com/refresh_access_token', [
                'grant_type' => 'ig_refresh_token',
                'access_token' => $account->token_ciphertext,
            ]);

            $token = $response->json('access_token');
            $expiresIn = (int) $response->json('expires_in', 0);

            if ($response->failed() || !is_string($token) || $token === '' || $expiresIn <= 0) {
                Log::error('Instagram token refresh failed.', [
                    'channel_account_id' => $account->id,
                    'http_status' => $response->status(),
                    'provider_error' => $response->json('error.message'),
                ]);
                continue;
            }

            $account->forceFill([
                'token_ciphertext' => $token,
                'token_expires_at' => now()->addSeconds($expiresIn),
            ])->save();

            $this->info("Refreshed Instagram account #{$account->id}.");
        }

        $this->info('Instagram token refresh check completed.');

        return self::SUCCESS;
    }
}
