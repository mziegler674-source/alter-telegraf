<?php

use App\Services\Channel\ChannelConfig;
use App\Services\Channel\ChannelSync;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Geplanter Lauf der Kanalsynchronisierung - entspricht GET /api/cron/channel
| der Quelle (Vercel-Cron "0 4 * * *", taeglich 04:00 UTC). Auf Managed
| Hosting: ein Cronjob "php artisan schedule:run" jede Minute.
| Ohne eingerichteten Kanal tut der Lauf nichts.
*/
Artisan::command('channel:run {--limit=25}', function (ChannelSync $sync) {
    if (! ChannelConfig::configured()) {
        $this->info('Kein Vertriebskanal eingerichtet.');

        return 0;
    }

    ChannelSync::enqueueBookingPull();
    $result = $sync->runDueJobs((int) $this->option('limit'));
    $this->info(json_encode($result, JSON_UNESCAPED_UNICODE));

    return 0;
})->purpose('Kanalsynchronisierung: Abruf anlegen und fällige Aufträge abarbeiten');

Schedule::command('channel:run')->dailyAt('04:00')->timezone('UTC')->withoutOverlapping();
