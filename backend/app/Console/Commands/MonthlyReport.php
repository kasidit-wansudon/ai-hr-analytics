<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ReportGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class MonthlyReport extends Command
{
    protected $signature = 'reports:monthly';

    protected $description = 'Write the report about the last month for every company';

    public function handle(ReportGenerator $generator): int
    {
        $from = Carbon::today()->subMonthNoOverflow()->startOfMonth();
        foreach (User::distinct()->pluck('tenant_id') as $tenantId) {
            $report = $generator->generate('comprehensive', $from, $from->copy()->endOfMonth(), $tenantId, 'Monthly report '.$from->format('F Y'));
            $this->info("Company $tenantId: report {$report->id}");
        }

        return self::SUCCESS;
    }
}
