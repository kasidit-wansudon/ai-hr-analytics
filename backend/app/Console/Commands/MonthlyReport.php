<?php

namespace App\Console\Commands;

use App\Services\ReportGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class MonthlyReport extends Command
{
    use WorksForEveryCompany;

    protected $signature = 'reports:monthly';

    protected $description = 'Write the report about the last month for every company';

    public function handle(ReportGenerator $generator): int
    {
        $from = Carbon::today()->subMonthNoOverflow()->startOfMonth();

        return $this->forEveryCompany(
            fn (int $tenantId) => 'report '.$generator->generate('comprehensive', $from, $from->copy()->endOfMonth(), $tenantId, 'Monthly report '.$from->format('F Y'))->id);
    }
}
