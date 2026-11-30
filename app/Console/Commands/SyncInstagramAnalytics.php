<?php

namespace App\Console\Commands;

use App\Models\ChannelAccount;
use App\Models\Competitor;
use App\Services\Analytics\AlertService;
use App\Services\Analytics\CompetitorService;
use App\Services\Instagram\InboxBackfillService;
use App\Services\Instagram\InstagramSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class SyncInstagramAnalytics extends Command
{
    protected $signature = 'instagram:sync-analytics {--days=3 : Number of past days to (re)fetch} {--account= : Only sync this channel account id}';

    protected $description = 'Store daily Instagram account, media and competitor snapshots for historical analytics';

    public function handle(InstagramSyncService $sync, CompetitorService $competitors, AlertService $alerts, InboxBackfillService $inbox): int
    {
        $query = ChannelAccount::query()->where('provider', 'instagram')->where('status', 'connected');
        if ($this->option('account')) $query->whereKey((int) $this->option('account'));

        $refreshedWorkspaces = [];
        foreach ($query->get() as $account) {
            try {
                $result = $sync->sync($account, (int) $this->option('days'));
                $this->info(sprintf('Account #%d: %d day(s), %d media, %d gap(s).', $account->id, $result['days'], $result['media'], count($result['errors'])));

                // Safety net for comments/DMs whose webhook was missed.
                try {
                    $inbox->run($account->fresh());
                } catch (\Throwable $exception) {
                    Log::warning('Inbox backfill during sync failed', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
                }
                $alerts->generate($account->fresh());

                if (!in_array($account->workspace_id, $refreshedWorkspaces, true)) {
                    foreach (Competitor::query()->where('workspace_id', $account->workspace_id)->get() as $competitor) {
                        $competitors->refresh($competitor, $account);
                    }
                    $refreshedWorkspaces[] = $account->workspace_id;
                }
            } catch (\Throwable $exception) {
                Log::warning('Scheduled Instagram analytics sync failed', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
                $this->error("Account #{$account->id}: sync failed.");
            }
        }

        return self::SUCCESS;
    }
}
