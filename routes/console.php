<?php

declare(strict_types=1);

use App\Models\LoginHistory;
use App\Support\Health\Checks\ScheduleCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// The health endpoint's schedule check reads this timestamp; if the
// scheduler stops running, the heartbeat goes stale and the check degrades.
Schedule::call(fn () => Cache::put(ScheduleCheck::KEY, now()->getTimestamp(), now()->addMinutes(config()->integer('health.schedule_max_age_minutes') * 2)))
    ->everyMinute()
    ->name('health-heartbeat');

Schedule::command('app:expire-feature-overrides')->daily();
Schedule::command('model:prune', ['--model' => [LoginHistory::class]])->daily();
Schedule::command('uploads:prune')->daily();
Schedule::command('tokens:prune')->daily();
Schedule::command('api:prune-logs')->daily();
Schedule::command('api:prune-idempotency-keys')->hourly();
Schedule::command('api:report-risk')->dailyAt('07:00');
Schedule::command('audit:prune')->daily();
Schedule::command('audit:verify')->dailyAt('00:30');
Schedule::command('gdpr:purge')->daily();
Schedule::command('organizations:purge-archived')->daily();
Schedule::command('organizations:prune-exports')->daily();
Schedule::command('domains:recheck')->daily();
Schedule::command('billing:sync-seats')->daily();
Schedule::command('billing:report-usage')->hourlyAt(5)->withoutOverlapping(55);
Schedule::command('billing:auto-top-up')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('billing:snapshot-revenue')->dailyAt('00:10');
Schedule::command('impersonation:end-stale')->hourly();
Schedule::command('ai:release-stale-reservations')->everyFiveMinutes();
