<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LogEntry;
use App\Models\PasswordReset;
use App\Models\User;
use Tests\TestCase;

class AccountTest extends TestCase
{
    private const NEW = 'another long password';

    private function token(User $user): string
    {
        return $user->createToken('web', expiresAt: now()->addDay())->plainTextToken;
    }

    /** A request with a real token, as the page sends it. */
    private function with(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function login(User $user, string $password)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password]);
    }

    private function reset(string $code, string $password = self::NEW)
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/auth/reset-password', ['code' => $code, 'password' => $password]);
    }

    public function test_only_admins_reach_the_accounts(): void
    {
        $user = $this->user('employee');
        $calls = [
            ['get', '/api/users'], ['get', "/api/users/{$user->id}"], ['get', '/api/users/employees-without-account'], ['post', '/api/users'],
            ['patch', "/api/users/{$user->id}"], ['post', "/api/users/{$user->id}/reset-code"], ['get', '/api/log'], ['post', '/api/holidays'],
        ];
        foreach ($calls as [$method, $url]) {
            $this->json($method, $url)->assertUnauthorized();
        }
        foreach (['manager', 'employee'] as $role) {
            $this->as($this->user($role));
            foreach ($calls as [$method, $url]) {
                $this->json($method, $url, ['role' => 'admin'])->assertForbidden();
            }
        }
        $this->as($user)->patchJson("/api/users/{$user->id}", ['role' => 'admin'])->assertForbidden();
        $this->assertSame('employee', $user->refresh()->role);
        $this->assertSame(0, PasswordReset::count());
    }

    public function test_accounts_of_another_company_do_not_exist(): void
    {
        $admin = $this->user();
        $stranger = $this->user('employee', 2);
        $theirs = $this->employee($this->department(tenant: 2));
        $ours = $this->employee();
        $this->as($admin);
        $this->assertSame([$admin->id], $this->getJson('/api/users')->assertOk()->json('data.*.id'));
        $this->assertSame([], $this->getJson('/api/users?search='.$stranger->email)->json('data'));
        $this->assertSame([$ours->id], $this->getJson('/api/users/employees-without-account')->json('data.*.id'));
        $this->getJson("/api/users/{$stranger->id}")->assertNotFound();
        $this->patchJson("/api/users/{$stranger->id}", ['is_active' => false, 'role' => 'admin'])->assertNotFound();
        $this->patchJson("/api/users/{$stranger->id}", ['name' => 'Ours', 'email' => 'ours@example.com'])->assertNotFound();
        $this->postJson("/api/users/{$stranger->id}/reset-code")->assertNotFound();
        $this->patchJson("/api/users/{$admin->id}", ['employee_id' => $theirs->id])->assertUnprocessable();
        $stranger = User::withoutGlobalScopes()->find($stranger->id);
        $this->assertTrue($stranger->is_active);
        $this->assertSame(['employee', 'user2@example.com', 'User 2'], [$stranger->role, $stranger->email, $stranger->name]);
        $this->assertNull(Employee::withoutGlobalScopes()->find($theirs->id)->user_id);
        $this->assertSame(0, PasswordReset::withoutGlobalScopes()->count());
    }

    public function test_new_account_without_a_password(): void
    {
        $employee = $this->employee();
        $data = ['name' => 'New', 'email' => 'new@example.com', 'role' => 'manager', 'employee_id' => $employee->id];
        $this->as($this->user())->postJson('/api/users', ['password' => 'short'] + $data)->assertUnprocessable();
        $this->postJson('/api/users', $data)->assertCreated()->assertJsonPath('data.employee.name', $employee->full_name)
            ->assertJsonPath('data.is_active', true)->assertJsonMissingPath('data.password');
        $this->postJson('/api/users', ['email' => 'other@example.com', 'employee_id' => null] + $data)->assertCreated()->assertJsonPath('data.employee', null);
        $left = $this->employee(data: ['status' => 'resigned', 'resign_date' => '2025-01-01']);
        $this->postJson('/api/users', ['email' => 'third@example.com', 'employee_id' => $left->id] + $data)->assertUnprocessable();
        $this->assertFalse(User::where('email', 'third@example.com')->exists()); // no half of it stays
        $this->postJson('/api/users', $data)->assertUnprocessable(); // the address is taken
    }

    public function test_name_and_address_are_corrected(): void
    {
        $user = $this->user('employee');
        $old = clone $user;
        $colleague = $this->user('employee');
        $stranger = $this->user('employee', 2);
        $admin = $this->user();
        $session = $this->token($user);
        $adminSession = $this->token($admin);
        $change = fn (User $who, array $data) => $this->with($adminSession)->patchJson("/api/users/{$who->id}", $data);

        foreach ([$colleague->email, $stranger->email, 'no address', '', null] as $email) {
            $change($user, ['name' => 'Jane Doe', 'email' => $email])->assertUnprocessable()->assertJsonValidationErrors('email');
        }
        $change($user, ['name' => ' '])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertSame($old->only('name', 'email'), $user->refresh()->only('name', 'email'));
        $change($user, ['name' => $user->name, 'email' => $user->email])->assertOk(); // its own address is not taken
        $this->assertSame(0, LogEntry::count());

        $change($user, ['name' => 'Jane Doe', 'email' => 'jane@example.com'])->assertOk()
            ->assertJsonPath('data.name', 'Jane Doe')->assertJsonPath('data.email', 'jane@example.com')->assertJsonPath('data.role', 'employee');
        $this->assertEquals([
            ['account.name', $admin->name, 'Jane Doe', ['from' => $old->name, 'to' => 'Jane Doe']],
            ['account.email', $admin->name, 'Jane Doe', ['from' => $old->email, 'to' => 'jane@example.com']],
        ], LogEntry::orderBy('id')->get()->map(fn (LogEntry $e) => [$e->action, $e->user_name, $e->subject_name, $e->details])->all());
        $this->login($old, 'a long password')->assertUnauthorized();
        $this->login($user->refresh(), 'a long password')->assertOk();
        $this->with($session)->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.email', 'jane@example.com');
    }

    public function test_the_person_is_told_about_a_new_address(): void
    {
        $user = $this->user('employee');
        $admin = $this->user();
        $adminSession = $this->token($admin);
        $session = $this->token($user);
        $told = fn (string $token) => $this->with($token)->getJson('/api/auth/me')->assertOk()->json('data.email_changed_by');
        $this->travel(1)->minutes();
        $this->with($adminSession)->patchJson("/api/users/{$user->id}", ['name' => 'Jane Doe'])->assertOk();
        $this->assertNull($told($session)); // nothing to know for signing in
        $this->with($adminSession)->patchJson("/api/users/{$user->id}", ['email' => 'jane@example.com'])->assertOk();
        $this->assertSame($admin->name, $told($session));
        $this->assertNull($told($adminSession));
        $this->travel(1)->minutes();
        $this->assertNull($told($this->login($user->refresh(), 'a long password')->json('token'))); // knows it now
        $this->with($adminSession)->patchJson("/api/users/{$admin->id}", ['email' => 'boss@example.com'])->assertOk()->assertJsonPath('data.is_self', true);
        $this->assertNull($told($adminSession)); // did it himself
    }

    public function test_link_to_an_employee(): void
    {
        $user = $this->user('employee');
        $other = $this->user('employee');
        $first = $this->employee(user: $user);
        $second = $this->employee();
        $taken = $this->employee(user: $other);
        $this->as($this->user());
        $link = fn (?int $id) => $this->patchJson("/api/users/{$user->id}", ['employee_id' => $id]);
        $link($second->id)->assertOk()->assertJsonPath('data.employee.id', $second->id);
        $this->assertNull($first->refresh()->user_id);
        $link($taken->id)->assertUnprocessable();
        $this->assertSame($user->id, $second->refresh()->user_id);
        $this->patchJson("/api/users/{$user->id}", ['role' => 'manager'])->assertOk()->assertJsonPath('data.employee.id', $second->id); // not named, not changed
        $link(null)->assertOk()->assertJsonPath('data.employee', null);
        $this->assertNull($second->refresh()->user_id);
        $link($second->id)->assertOk();
        $second->update(['status' => 'terminated']);
        $link(null)->assertConflict(); // otherwise the account would work again
        $this->getJson("/api/users/{$user->id}")->assertJsonPath('data.employee.has_left', true);
        $this->assertFalse($user->refresh()->mayLogIn());
    }

    public function test_switched_off_means_out_at_once(): void
    {
        $user = $this->user('manager');
        $token = $this->token($user);
        $admin = $this->token($this->user());
        $this->with($token)->getJson('/api/auth/me')->assertOk();
        $code = $this->with($admin)->postJson("/api/users/{$user->id}/reset-code")->assertCreated()->json('data.code');
        $this->patchJson("/api/users/{$user->id}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertSame(0, $user->tokens()->count());
        $this->with($token)->getJson('/api/auth/me')->assertUnauthorized();
        $this->login($user, 'a long password')->assertUnauthorized();
        $this->reset($code)->assertUnprocessable();
        $this->with($admin)->postJson("/api/users/{$user->id}/reset-code")->assertConflict();
        // A token that was made in the same moment does not work either.
        $this->with($this->token($user))->getJson('/api/auth/me')->assertUnauthorized();
        $this->with($admin)->patchJson("/api/users/{$user->id}", ['is_active' => true])->assertOk();
        $this->reset($code)->assertUnprocessable(); // the old code does not come back
        $this->login($user, 'a long password')->assertOk();
    }

    public function test_nobody_switches_himself_off(): void
    {
        $admin = $this->user();
        $this->user(); // so this is not about the last admin
        $this->as($admin)->patchJson("/api/users/{$admin->id}", ['is_active' => false])->assertConflict();
        $this->assertTrue($admin->refresh()->is_active);
    }

    public function test_the_last_admin_stays(): void
    {
        $admin = $this->user();
        $own = $this->employee(user: $admin);
        $this->user('admin', 2); // does not help company 1
        $off = $this->user();
        $off->update(['is_active' => false]);
        $gone = $this->user();
        $this->employee(user: $gone, data: ['status' => 'resigned', 'resign_date' => '2025-01-01']);
        $this->as($admin);
        $this->patchJson("/api/users/{$admin->id}", ['role' => 'manager'])->assertConflict();
        $this->putJson("/api/employees/{$own->id}", ['status' => 'resigned'])->assertConflict();
        $this->deleteJson("/api/employees/{$own->id}")->assertConflict();
        $this->assertSame('admin', $admin->refresh()->role);
        $this->assertSame('active', $own->refresh()->status);
        $this->assertTrue($admin->mayLogIn());
        $this->assertSame(0, LogEntry::count()); // nothing happened, so nothing is logged
        $second = $this->user('manager');
        $this->patchJson("/api/users/{$second->id}", ['role' => 'admin'])->assertOk();
        $this->patchJson("/api/users/{$admin->id}", ['role' => 'manager'])->assertOk();
        $this->as($admin)->getJson('/api/users')->assertForbidden();
    }

    public function test_change_of_the_own_password(): void
    {
        $user = $this->user('employee');
        $stranger = $this->user('employee');
        $here = $this->token($user);
        $elsewhere = $this->token($user);
        $this->token($stranger);
        $change = fn (string $old, string $new) => $this->with($here)->putJson('/api/auth/password', ['current_password' => $old, 'password' => $new]);
        $this->putJson('/api/auth/password', ['current_password' => 'a long password', 'password' => self::NEW])->assertUnauthorized();
        $change('wrong', self::NEW)->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $change('a long password', 'short')->assertUnprocessable()->assertJsonValidationErrors('password');
        $change('a long password', 'a long password')->assertUnprocessable();
        $this->with($elsewhere)->getJson('/api/auth/me')->assertOk(); // nothing has changed yet
        $change('a long password', self::NEW)->assertNoContent();
        $this->with($here)->getJson('/api/auth/me')->assertOk();
        $this->with($elsewhere)->getJson('/api/auth/me')->assertUnauthorized();
        $this->assertSame(1, $stranger->tokens()->count());
        $this->login($user, 'a long password')->assertUnauthorized();
        $this->login($user, self::NEW)->assertOk();
    }

    public function test_guessing_the_current_password_is_slowed_down(): void
    {
        $this->with($this->token($this->user('employee')));
        for ($i = 0; $i < 10; $i++) {
            $this->putJson('/api/auth/password', ['current_password' => 'wrong', 'password' => self::NEW])->assertUnprocessable();
        }
        $this->putJson('/api/auth/password', ['current_password' => 'a long password', 'password' => self::NEW])->assertTooManyRequests();
    }

    public function test_reset_with_a_code_of_the_admin(): void
    {
        $user = $this->user('employee');
        $session = $this->token($user);
        $admin = $this->user();
        $adminToken = $this->token($admin);
        $make = fn () => $this->with($adminToken)->postJson("/api/users/{$user->id}/reset-code")->assertCreated()->json('data.code');
        $this->with($adminToken)->postJson("/api/users/{$admin->id}/reset-code")->assertConflict(); // the own one needs the current password

        $old = $make();
        $code = $make();
        $stored = (array) PasswordReset::sole()->getAttributes();
        $this->assertStringNotContainsString($code, json_encode($stored));
        $this->with($session)->getJson('/api/auth/me')->assertOk(); // making a code changes nothing yet
        $this->reset($old)->assertUnprocessable(); // the new code replaced it
        $this->reset('wrong')->assertUnprocessable();
        $this->reset($stored['code_hash'])->assertUnprocessable(); // whoever reads the database cannot use it
        $this->reset($code, 'short')->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->reset($code)->assertOk()->assertExactJson(['data' => ['email' => $user->email]]); // the mistake before did not use it up
        $this->reset($code, 'a third long password')->assertUnprocessable();
        $this->with($session)->getJson('/api/auth/me')->assertUnauthorized();
        $this->with($adminToken)->getJson('/api/auth/me')->assertOk();
        $this->login($user, self::NEW)->assertOk();
    }

    public function test_a_code_ends(): void
    {
        $user = $this->user('employee');
        $admin = $this->user();
        $make = fn () => $this->as($admin)->postJson("/api/users/{$user->id}/reset-code")->assertCreated()->json('data.code');

        $code = $make();
        $this->travel(PasswordReset::MINUTES)->minutes();
        $this->reset($code)->assertUnprocessable();

        $code = $make();
        $this->with($this->token($user))->putJson('/api/auth/password', ['current_password' => 'a long password', 'password' => self::NEW])->assertNoContent();
        $this->reset($code)->assertUnprocessable();

        $employee = $this->employee(user: $user);
        $code = $make();
        $employee->update(['status' => 'resigned']);
        $this->reset($code)->assertUnprocessable();
        $this->as($admin)->postJson("/api/users/{$user->id}/reset-code")->assertConflict();
    }
}
