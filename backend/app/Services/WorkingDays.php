<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\Leave;
use App\Models\User;
use Carbon\CarbonPeriod;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Counts the days from Monday to Friday that are no holiday of the company.
 */
class WorkingDays
{
    /**
     * Runs a change of leave requests or holidays. Those of one company wait
     * here for each other, so that every request is counted with the holidays
     * there are, and nobody asks for the same day twice at the same moment.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public static function inTurn(int $tenantId, Closure $change): mixed
    {
        return DB::transaction(function () use ($tenantId, $change) {
            User::where('tenant_id', $tenantId)->orderBy('id')->lockForUpdate()->value('id');

            return $change();
        }, attempts: 5);
    }

    public static function count(int $tenantId, Carbon $from, Carbon $to): int
    {
        return self::without(self::holidays($tenantId, $from, $to), $from, $to);
    }

    /** @return Collection<string, int> with the days as keys */
    private static function holidays(int $tenantId, Carbon $from, Carbon $to): Collection
    {
        return Holiday::where('tenant_id', $tenantId)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
            ->map(fn (Holiday $h) => $h->date->toDateString())->flip();
    }

    private static function without(Collection $holidays, Carbon $from, Carbon $to): int
    {
        // In UTC: where the clock changes at midnight, a day has no 00:00 and the last day would be missed.
        return CarbonPeriod::create($from->toDateString().' UTC', $to->toDateString().' UTC')
            ->filter(fn (DateTimeInterface $d) => Carbon::instance($d)->isWeekday() && ! $holidays->has($d->format('Y-m-d')))
            ->count();
    }

    /**
     * Tells how many days of a leave request are inside a period, so that
     * leave over the end of a month is divided between the months.
     *
     * @return Closure(Leave): int
     */
    public static function inside(int $tenantId, Carbon $from, Carbon $to): Closure
    {
        $holidays = null;

        return function (Leave $leave) use ($tenantId, $from, $to, &$holidays): int {
            if ($leave->start_date >= $from && $leave->end_date <= $to) {
                return $leave->days;
            }
            $holidays ??= self::holidays($tenantId, $from, $to);

            return self::without($holidays, $leave->start_date->max($from), $leave->end_date->min($to));
        };
    }

    /**
     * Corrects the requests that contain this day, after it became a holiday
     * or stopped being one. Returns how many got another number of days.
     */
    public static function recount(int $tenantId, Carbon $day): int
    {
        return Leave::where('tenant_id', $tenantId)->where('status', '!=', 'rejected')
            ->touching($day->toDateString(), $day->toDateString())
            ->lockForUpdate()->get()
            ->each(fn (Leave $leave) => $leave->update(['days' => self::count($tenantId, $leave->start_date, $leave->end_date)]))
            ->filter(fn (Leave $leave) => $leave->wasChanged('days'))
            ->count();
    }
}
