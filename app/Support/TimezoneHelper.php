<?php

namespace App\Support;

use Carbon\Carbon;

class TimezoneHelper
{
    /**
     * Featured / common international & regional timezones displayed at the top of selectors.
     * Values are strictly valid PHP IANA identifiers.
     *
     * @return array<string, string>
     */
    public static function featured(): array
    {
        return [
            'Asia/Karachi' => 'Pakistan — Asia/Karachi (PKT, UTC+05:00)',
            'America/New_York' => 'United States (Eastern) — America/New_York',
            'America/Chicago' => 'United States (Central) — America/Chicago',
            'America/Denver' => 'United States (Mountain) — America/Denver',
            'America/Los_Angeles' => 'United States (Pacific) — America/Los_Angeles',
            'America/Toronto' => 'Canada (Eastern) — America/Toronto',
            'America/Vancouver' => 'Canada (Pacific) — America/Vancouver',
            'Europe/London' => 'United Kingdom — Europe/London',
            'Europe/Berlin' => 'Central Europe — Europe/Berlin',
            'Asia/Dubai' => 'UAE — Asia/Dubai (GST, UTC+04:00)',
            'Asia/Riyadh' => 'Saudi Arabia — Asia/Riyadh (AST, UTC+03:00)',
            'Asia/Kolkata' => 'India — Asia/Kolkata (IST, UTC+05:30)',
            'Asia/Singapore' => 'Singapore — Asia/Singapore (SGT, UTC+08:00)',
            'Australia/Sydney' => 'Australia (Sydney) — Australia/Sydney',
            'UTC' => 'UTC — Coordinated Universal Time',
        ];
    }

    /**
     * All standard IANA timezones excluding the featured ones (for clean optgroup rendering).
     *
     * @return array<int, string>
     */
    public static function remainingIdentifiers(): array
    {
        $featuredKeys = array_keys(self::featured());
        return array_values(array_diff(\DateTimeZone::listIdentifiers(), $featuredKeys));
    }

    /**
     * Friendly short label for displaying a timezone alongside meeting schedules.
     */
    public static function friendlyName(?string $timezone): string
    {
        $tz = $timezone ?: 'UTC';
        if ($tz === 'Asia/Karachi') {
            return 'Pakistan (Asia/Karachi)';
        }

        return $tz;
    }

    /**
     * Format a UTC meeting window into a readable range in the target timezone with TZ abbreviation.
     */
    public static function formatRange(Carbon $startUtc, ?Carbon $endUtc, ?string $timezone, bool $includeDay = false): string
    {
        $tz = $timezone ?: 'UTC';
        $localStart = $startUtc->copy()->setTimezone($tz);
        $dateFmt = $includeDay ? 'D, M d, Y · g:i A' : 'M d, Y · g:i A';

        if ($endUtc) {
            $localEnd = $endUtc->copy()->setTimezone($tz);
            return $localStart->format($dateFmt) . ' – ' . $localEnd->format('g:i A T');
        }

        return $localStart->format($dateFmt . ' T');
    }
}
