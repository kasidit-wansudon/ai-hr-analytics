<?php

namespace App\Console\Commands;

use App\Models\PasswordReset;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Illuminate\Support\Str;

/**
 * For the only administrator of a company, whom nobody else can help: the
 * first link was not used in time, or the password is forgotten.
 */
class MakeResetLink extends Command implements PromptsForMissingInput
{
    use PrintsResetLink;

    protected $signature = 'account:reset-link {email : Address of the account}';

    protected $description = 'Make a one-time link with which somebody chooses a new password';

    public function handle(): int
    {
        $user = User::where('email', Str::lower(trim($this->argument('email'))))->first();
        if ($user === null) {
            return $this->refuse(['There is no account with this address.']);
        }
        if (! $user->mayLogIn()) {
            return $this->refuse(['This account is switched off or belongs to somebody who has left.']);
        }
        $this->printLink($user, ...PasswordReset::issue($user, null));

        return self::SUCCESS;
    }
}
