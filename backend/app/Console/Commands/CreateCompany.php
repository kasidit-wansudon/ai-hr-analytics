<?php

namespace App\Console\Commands;

use App\Models\LogEntry;
use App\Models\PasswordReset;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Only whoever runs the server can start a company. There is no page for it,
 * so no stranger can.
 */
class CreateCompany extends Command implements PromptsForMissingInput
{
    use PrintsResetLink;

    protected $signature = 'company:create
        {name : Name of the first administrator}
        {email : Address with which the administrator signs in}';

    protected $description = 'Make a new, empty company with its first administrator';

    public function handle(): int
    {
        $data = array_map(trim(...), ['name' => $this->argument('name'), 'email' => Str::lower($this->argument('email'))]);
        $check = fn () => Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
        ])->errors()->all();
        if ($errors = $check()) {
            return $this->refuse($errors);
        }
        try {
            [$user, $code, $expires] = DB::transaction(function () use ($data) {
                // Two commands at once wait here for each other. Otherwise both
                // could take the same number, and two companies would be one.
                User::orderBy('id')->lockForUpdate()->first();
                $user = User::create($data + ['role' => 'admin', 'password' => Str::random(64), 'tenant_id' => $this->freeNumber()]);
                LogEntry::add(null, 'account.created', $user, ['role' => $user->role]);

                return [$user, ...PasswordReset::issue($user, null)];
            }, attempts: 5);
        } catch (UniqueConstraintViolationException $e) {
            return $this->refuse($check() ?: throw $e);
        }
        $this->info("Company {$user->tenant_id} is made. {$user->name} is its administrator and signs in with {$user->email}.");
        $this->printLink($user, $code, $expires);

        return self::SUCCESS;
    }

    /**
     * A number that no record has, not even one of a company without accounts.
     */
    private function freeNumber(): int
    {
        return 1 + collect(Schema::getTableListing(Schema::getCurrentSchemaListing(), schemaQualified: false))
            ->filter(fn (string $table) => Schema::hasColumn($table, 'tenant_id'))
            ->max(fn (string $table) => (int) DB::table($table)->max('tenant_id'));
    }

    protected function promptForMissingArgumentsUsing(): array
    {
        return ['name' => 'Name of the first administrator', 'email' => 'Address with which the administrator signs in'];
    }
}
