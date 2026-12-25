<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\LogEntry;
use App\Models\PasswordReset;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    /** @return array{int, string} what the command answers and what it prints */
    private function command(string $command, array $arguments): array
    {
        return [Artisan::call($command, $arguments + ['--no-interaction' => true]), Artisan::output()];
    }

    private function codeIn(string $output): string
    {
        $this->assertSame(1, preg_match('~^https://hr\.example\.com/reset#(\w{48})$~m', $output, $found), $output);

        return $found[1];
    }

    public function test_a_new_company_with_its_first_admin(): void
    {
        config(['hr.page_url' => 'https://hr.example.com']);
        $this->employee(user: $this->user());
        Holiday::create(['date' => '2026-03-11', 'name' => 'Of a company whose accounts are gone', 'tenant_id' => 7]);
        [$status, $output] = $this->command('company:create', ['name' => ' Jane Doe ', 'email' => 'jane@example.com']);
        $this->assertSame(0, $status);
        $jane = User::where('email', 'jane@example.com')->sole();
        $this->assertSame(['Jane Doe', 'admin', 8], [$jane->name, $jane->role, $jane->tenant_id]);

        $code = $this->codeIn($output);
        $this->assertStringNotContainsString($code, json_encode(PasswordReset::sole()->getAttributes()));
        $this->postJson('/api/auth/reset-password', ['code' => $code, 'password' => 'the first password'])->assertOk()->assertJsonPath('data.email', 'jane@example.com');
        $this->postJson('/api/auth/reset-password', ['code' => $code, 'password' => 'the second password'])->assertUnprocessable();
        $token = $this->postJson('/api/auth/login', ['email' => 'jane@example.com', 'password' => 'the first password'])->assertOk()->json('token');

        $this->withToken($token);
        $this->assertSame([$jane->id], $this->getJson('/api/users')->assertOk()->json('data.*.id'));
        $this->assertSame([], $this->getJson('/api/employees')->json('data'));
        $this->assertSame([], $this->getJson('/api/holidays?year=2026')->json('data'));
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.headcount', 0);
        $log = $this->getJson('/api/log')->json('data');
        $this->assertSame(['account.password_reset', 'account.reset_link', 'account.created'], array_column($log, 'action'));
        $this->assertSame(['Jane Doe', 'a command on the server', 'a command on the server'], array_column($log, 'by'));
        $this->assertStringNotContainsString($code, json_encode($log));
    }

    public function test_the_first_company_of_all(): void
    {
        $this->assertSame(0, $this->command('company:create', ['name' => 'Jane', 'email' => 'jane@example.com'])[0]);
        $this->assertSame(0, $this->command('company:create', ['name' => 'Bob', 'email' => 'bob@example.com'])[0]);
        $this->assertSame([1, 2], User::orderBy('id')->pluck('tenant_id')->all());
    }

    public function test_wrong_or_taken_makes_nothing(): void
    {
        $taken = $this->user('employee', 3);
        foreach ([['Jane', $taken->email, 'taken'], ['Jane', 'no address', 'valid email'], [' ', 'jane@example.com', 'name field is required']] as [$name, $email, $reason]) {
            [$status, $output] = $this->command('company:create', ['name' => $name, 'email' => $email]);
            $this->assertSame(1, $status);
            $this->assertStringContainsString($reason, $output);
        }
        $this->assertSame([1, 0, 0], [User::count(), PasswordReset::count(), LogEntry::count()]);
    }

    public function test_the_command_asks_for_what_is_missing(): void
    {
        $this->artisan('company:create')
            ->expectsQuestion('Name of the first administrator', 'Jane Doe')
            ->expectsQuestion('Address with which the administrator signs in', 'jane@example.com')
            ->expectsOutputToContain('Jane Doe is its administrator and signs in with jane@example.com')
            ->assertSuccessful();
    }

    public function test_another_link_for_an_admin_whom_nobody_else_can_help(): void
    {
        config(['hr.page_url' => 'https://hr.example.com']);
        $admin = $this->user();
        $old = $this->codeIn($this->command('account:reset-link', ['email' => $admin->email])[1]);
        $code = $this->codeIn($this->command('account:reset-link', ['email' => $admin->email])[1]);
        $this->postJson('/api/auth/reset-password', ['code' => $old, 'password' => 'another long password'])->assertUnprocessable();
        $this->postJson('/api/auth/reset-password', ['code' => $code, 'password' => 'another long password'])->assertOk();
        $this->assertSame([1, 1], LogEntry::where('action', 'account.reset_link')->pluck('tenant_id')->all());

        $this->assertSame(1, $this->command('account:reset-link', ['email' => 'nobody@example.com'])[0]);
        $admin->update(['is_active' => false]);
        $this->assertSame(1, $this->command('account:reset-link', ['email' => $admin->email])[0]);
        $this->assertSame(0, PasswordReset::count());
    }
}
