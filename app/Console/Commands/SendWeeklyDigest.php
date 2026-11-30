<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Services\Reports\WeeklyDigestService;
use Illuminate\Console\Command;

final class SendWeeklyDigest extends Command
{
    protected $signature = 'analytics:weekly-digest';

    protected $description = 'Send the weekly Instagram summary to workspaces that enabled it';

    public function handle(WeeklyDigestService $digest): int
    {
        foreach (Workspace::query()->get() as $workspace) {
            if (!$digest->settings($workspace->id)['enabled']) continue;
            $result = $digest->send($workspace);
            $this->info("Workspace #{$workspace->id}: email=".var_export($result['email'], true).' telegram='.var_export($result['telegram'], true));
        }

        return self::SUCCESS;
    }
}
