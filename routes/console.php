<?php

use App\Jobs\DeleteStaleTemporaryUploadsJob;
use App\Jobs\ExpireStalePurchasesJob;
use App\Models\EmailLog;
use App\Models\PhotoCompetition;
use App\Models\UserEvent;
use App\Models\UserIpDay;
use App\Models\UserLogin;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Prune Telescope entries older than 30 days
Schedule::command('telescope:prune --hours=720')->daily();

// TODO: `websockets:clean` came from the old laravel-websockets package,
// which this project no longer uses (replaced by Reverb). Remove or swap
// in a Reverb-equivalent cleanup task, then re-enable.
// Schedule::command('websockets:clean')->weekly();

Schedule::job(new DeleteStaleTemporaryUploadsJob)
    // ->everyMinute();
    ->dailyAt("01:00");

// Weekly photo challenge: day/time are admin-configurable (see
// AdminPhotoCompetitionController::updateSchedule and
// PhotoCompetition::schedule()). Checked every minute via a `when()`
// closure — evaluated only while the scheduler is actually running —
// rather than read eagerly here, so a DB hiccup can't break every artisan
// command that loads this file.
Schedule::command('app:start-photo-competition')
    ->everyMinute()
    ->when(fn() => PhotoCompetition::matchesScheduledMoment('start'));

Schedule::command('app:end-photo-competition')
    ->everyMinute()
    ->when(fn() => PhotoCompetition::matchesScheduledMoment('end'));

// Halfway through the active challenge, nudge non-entrants to enter and
// entrants to share their referral link. The command itself checks the
// midpoint and marks reminder_sent_at, so it's safe to run every minute.
Schedule::command('app:send-photo-competition-reminder')
    ->everyMinute()
    ->withoutOverlapping();

// Seed users post an Unsplash photo a day from the active challenge's
// first day, as many as the admin page sets. The command works out
// whether one is due, so it's safe to run often.
Schedule::command('app:post-seed-photos')
    ->everyTenMinutes()
    ->withoutOverlapping();

// Seed users like every photo in the active challenge, a few at a time
// until a day before it ends (more for seed users' own photos). The command
// works out which likes are due, so it's safe to run often.
Schedule::command('app:post-seed-likes')
    ->everyTenMinutes()
    ->withoutOverlapping();

// Last month's leaderboard challenge winners, once every weekly challenge
// ending in it has ended. The command does each month once, so it's safe
// to run often.
Schedule::command('app:end-leaderboard-challenge')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('app:reconcile-kopokopo-transfers')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Sign-in records and daily IP addresses older than
// UserLogin::RETENTION_DAYS, raw page views older than
// UserEvent::PAGE_VIEW_RETENTION_DAYS (their daily totals are kept) and
// email logs older than EmailLog::RETENTION_DAYS.
Schedule::command('model:prune', ['--model' => [UserLogin::class, UserIpDay::class, UserEvent::class, EmailLog::class]])
    ->daily();

// Daily usage totals for the analytics agent, counted once the day is over.
Schedule::command('app:summarize-user-events')
    ->dailyAt('00:30')
    ->withoutOverlapping();

// Purchases whose M-Pesa prompt was ignored and never got a webhook.
Schedule::job(new ExpireStalePurchasesJob)
    ->everyFiveMinutes()
    ->withoutOverlapping();
