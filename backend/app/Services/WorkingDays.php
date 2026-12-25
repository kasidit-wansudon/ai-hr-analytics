<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\Leave;
use Carbon\CarbonPeriod;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Counts the days from Monday to Friday that are no holiday of the company.
 */
class WorkingDays
{
    public static function count(int $tenantId, Carbon $from, Carbon $to): int
    {
        $holidays = Holiday::where('tenant_id', $tenantId)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
            ->map(fn (Holiday $h) => $h->date->toDateString())->flip();

        // In UTC: where the clock changes at midnight, a day has no 00:00 and the last day would be missed.
        return CarbonPeriod::create($from->toDateString().' UTC', $to->toDateString().' UTC')
            ->filter(fn (DateTimeInterface $d) => Carbon::instance($d)->isWeekday() && ! $holidays->has($d->format('Y-m-d')))
            ->count();
    }

    /**
     * Corrects the requests that contain this day, after it became a holiday
     * or stopped being one. Returns how many got another number of days.
     */
    public static function recount(int $tenantId, Carbon $day): int
    {
        return Leave::where('tenant_id', $tenantId)->where('status', '!=', 'rejected')
            ->where('start_date', '<=', $day->toDateString())->where('end_date', '>=', $day->toDateString())
            ->lockForUpdate()->get()
            ->each(fn (Leave $leave) => $leave->update(['days' => self::count($tenantId, $leave->start_date, $leave->end_date)]))
            ->filter(fn (Leave $leave) => $leave->wasChanged('days'))
            ->count();
    }
}
