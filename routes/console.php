<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('app:about', function (): void {
    $this->comment('Sosmed Command Center API');
})->purpose('Display application information');

Schedule::command('instagram:refresh-tokens')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('instagram:sync-analytics')->dailyAt('02:17')->withoutOverlapping();
Schedule::command('instagram:sync-analytics --days=1')->everySixHours()->withoutOverlapping();
Schedule::command('analytics:generate-alerts')->hourlyAt(23)->withoutOverlapping();
