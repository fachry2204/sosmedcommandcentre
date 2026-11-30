<?php

namespace App\Console\Commands;

use App\Models\ChannelAccount;
use App\Services\Instagram\InboxBackfillService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Frequent, lightweight import of comments and DMs so the Inbox stays current
 * even when webhooks are not (yet) delivered. Kept small (latest posts only)
 * to stay well within Meta's per-account rate limits.
 */
final class SyncInstagramInbox extends Command
{
    protected $signature = 'instagram:sync-inbox {--posts=10 : Number of latest posts to scan for comments}';

    protected $description = 'Import new Instagram comments and direct messages into the Inbox';

    public function handle(InboxBackfillService $inbox): int
    {
        foreach (ChannelAccount::query()->where('provider', 'instagram')->where('status', 'connected')->get() as $account) {
            try {
                $r = $inbox->run($account, (int) $this->option('posts'));
                $this->info("Account #{$account->id}: {$r['comments']} komentar, {$r['messages']} DM baru.");
            } catch (\Throwable $exception) {
                Log::warning('Scheduled inbox import failed', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
            }
        }

        return self::SUCCESS;
    }
}
