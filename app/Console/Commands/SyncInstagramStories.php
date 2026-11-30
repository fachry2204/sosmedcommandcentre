<?php

namespace App\Console\Commands;

use App\Models\ChannelAccount;
use App\Services\Instagram\InstagramSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class SyncInstagramStories extends Command
{
    protected $signature = 'instagram:sync-stories';

    protected $description = 'Capture metrics of currently live Instagram Stories (only available for 24 hours)';

    public function handle(InstagramSyncService $sync): int
    {
        foreach (ChannelAccount::query()->where('provider', 'instagram')->where('status', 'connected')->get() as $account) {
            try {
                $this->info("Account #{$account->id}: ".$sync->syncStories($account).' live stories.');
            } catch (\Throwable $exception) {
                Log::warning('Instagram stories sync failed', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
            }
        }

        return self::SUCCESS;
    }
}
