<?php

namespace App\Console\Commands;

use App\Models\User;
use Closure;
use Throwable;

trait WorksForEveryCompany
{
    /**
     * A failure of one company does not take the work away from the others,
     * but the command says at the end that something went wrong.
     *
     * @param  Closure(int): string  $work  gets the number of the company and says what was done
     */
    private function forEveryCompany(Closure $work): int
    {
        $status = self::SUCCESS;
        foreach (User::distinct()->orderBy('tenant_id')->pluck('tenant_id') as $tenantId) {
            try {
                $this->info("Company $tenantId: ".$work($tenantId));
            } catch (Throwable $e) {
                report($e);
                $this->error("Company $tenantId: {$e->getMessage()}");
                $status = self::FAILURE;
            }
        }

        return $status;
    }
}
