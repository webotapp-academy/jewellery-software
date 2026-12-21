<?php

use App\Modules\Rates\Support\LiveMetalRateService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('rates:sync {--city=guwahati : City for live Indian retail gold rates} {--branch= : Optional branch ID to update}', function () {
    $this->info('Fetching live Indian domestic bullion market prices...');

    try {
        $city = (string) ($this->option('city') ?: 'guwahati');
        $branchId = $this->option('branch') ? (int) $this->option('branch') : null;

        $result = LiveMetalRateService::sync($city, $branchId);

        $this->info("Live rates for {$result['city']} ({$result['source']}):");
        foreach ($result['published'] as $label => $rate) {
            $this->line(" - {$label}: Rs {$rate}/g published");
        }
        foreach ($result['pending'] as $label => $rate) {
            $this->warn(" - {$label}: Rs {$rate}/g held for approval (moved more than 10%)");
        }
        if ($result['silver_999'] === null) {
            $this->warn(' - Silver 999: skipped, no feed gave a usable price');
        }

        return 0;
    } catch (Throwable $e) {
        $this->error('Failed to sync live rates: '.$e->getMessage());

        return 1;
    }
})->purpose('Fetch and update live metal rates from bullion market feed');

// Automatically run daily at 9:30 AM (bullion market opening)
Schedule::command('rates:sync')->dailyAt('09:30');
