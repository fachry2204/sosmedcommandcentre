<?php

namespace App\Console\Commands;

use App\Models\ChannelAccount;
use App\Services\Analytics\AlertService;
use Illuminate\Console\Command;

final class GenerateAnalyticsAlerts extends Command
{
    protected $signature = 'analytics:generate-alerts';

    protected $description = 'Create alerts from stored analytics and inbox data (no Meta API calls)';

    public function handle(AlertService $alerts): int
    {
        $total = 0;
        foreach (ChannelAccount::query()->where('provider', 'instagram')->get() as $account) {
            $total += $alerts->generate($account);
        }
        $this->info("{$total} alert baru.");

        return self::SUCCESS;
    }
}
