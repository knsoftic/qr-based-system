<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Day and month boundaries in Pakistan time, returned in the app timezone
 * (UTC) so they can be used directly in database queries. Wallet and bank
 * limits reset at midnight in Pakistan, not at midnight UTC (5 AM PKT).
 */
final class LocalTime
{
    public const TZ = 'Asia/Karachi';

    public static function now(): Carbon
    {
        return now(self::TZ);
    }

    public static function startOfDay(): Carbon
    {
        return self::now()->startOfDay()->setTimezone(config('app.timezone'));
    }

    public static function startOfMonth(): Carbon
    {
        return self::now()->startOfMonth()->setTimezone(config('app.timezone'));
    }

    public static function endOfMonth(): Carbon
    {
        return self::now()->endOfMonth()->setTimezone(config('app.timezone'));
    }
}
