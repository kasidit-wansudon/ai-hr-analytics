<?php

namespace App\Console\Commands;

use App\Services\Absences;
use App\Services\WorkingDays;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Nobody reports the own absence, so it is written down when the day is over.
 */
class RecordAbsences extends Command
{
    use WorksForEveryCompany;

    // More than one day, for nights in which the server did not run.
    private const DAYS = 7;

    protected $signature = 'attendance:record-absences';

    protected $description = 'Write an absence for everybody without a check-in or approved leave on the last working days';

    public function handle(): int
    {
        return $this->forEveryCompany(fn (int $tenantId) => WorkingDays::inTurn($tenantId, function () use ($tenantId) {
            $count = 0;
            for ($i = self::DAYS; $i >= 1; $i--) {
                $count += Absences::record($tenantId, Carbon::today()->subDays($i));
            }

            return $count.' '.Str::plural('absence', $count);
        }));
    }
}
