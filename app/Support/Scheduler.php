<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Tracks the cron heartbeat so the interface can say when timed work is paused.
 */
class Scheduler
{
    public static function beat(): void
    {
        app(Settings::class)->set('scheduler_last_run_at', now()->toIso8601String());
    }

    public static function lastRun(): ?CarbonImmutable
    {
        $value = app(Settings::class)->get('scheduler_last_run_at');

        return $value ? CarbonImmutable::parse($value) : null;
    }

    public static function isRunning(): bool
    {
        $last = self::lastRun();

        return $last !== null && $last->gt(now()->subMinutes((int) config('starter.scheduler.stale_after_minutes')));
    }
}
