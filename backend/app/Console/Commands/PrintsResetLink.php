<?php

namespace App\Console\Commands;

use App\Models\User;
use Carbon\CarbonInterface;

trait PrintsResetLink
{
    private function printLink(User $user, string $code, CarbonInterface $expires): void
    {
        $this->line("With this link {$user->name} chooses a password. It works once and until {$expires->format('Y-m-d H:i T')}. Give it to nobody else:");
        // The code stands behind the #, which browsers never send to a server.
        $this->line(config('hr.page_url').'/reset#'.$code);
    }

    /** @param  list<string>  $reasons */
    private function refuse(array $reasons): int
    {
        foreach ($reasons as $reason) {
            $this->error($reason);
        }

        return self::FAILURE;
    }
}
