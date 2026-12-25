<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private function login(User $user, string $password = 'a long password')
    {
        return $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password]);
    }

    public function test_login_and_logout(): void
    {
        $user = $this->user('manager');
        $token = $this->login($user)->assertOk()->assertJsonPath('user.role', 'manager')->assertJsonMissingPath('user.password')->json('token');
        $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.email', $user->email);
        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_wrong_login(): void
    {
        $this->login($this->user(), 'wrong')->assertUnauthorized();
        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'x'])->assertUnauthorized();
        $this->get('/api/auth/me')->assertUnauthorized()->assertJsonStructure(['message']); // no redirect to a page that does not exist
    }

    public function test_guessing_is_slowed_down(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 10; $i++) {
            $this->login($user, 'wrong')->assertUnauthorized();
        }
        $this->login($user)->assertTooManyRequests();
    }

    public function test_there_is_no_open_registration(): void
    {
        $this->postJson('/api/auth/register', ['name' => 'x', 'email' => 'x@example.com', 'password' => 'a long password', 'role' => 'admin', 'tenant_id' => 1])->assertNotFound();
        $data = ['name' => 'New', 'email' => 'new@example.com', 'password' => 'a long password', 'role' => 'employee'];
        $this->postJson('/api/users', $data)->assertUnauthorized();
        $this->as($this->user('manager'))->postJson('/api/users', $data)->assertForbidden();
        $this->as($this->user('admin', 5))->postJson('/api/users', $data + ['tenant_id' => 1])->assertCreated();
        $this->assertSame(5, User::where('email', 'new@example.com')->sole()->tenant_id);
    }

    public function test_account_for_an_employee(): void
    {
        $employee = $this->employee();
        $stranger = $this->employee($this->department(tenant: 2));
        $data = ['name' => 'New', 'email' => 'new@example.com', 'password' => 'a long password', 'role' => 'employee'];
        $admin = $this->user();
        $this->as($admin)->postJson('/api/users', $data + ['employee_id' => $stranger->id])->assertUnprocessable();
        $this->as($admin)->postJson('/api/users', $data + ['employee_id' => $employee->id])->assertCreated()->assertJsonPath('data.employee_id', $employee->id);
        $this->as($admin)->postJson('/api/users', ['email' => 'other@example.com', 'employee_id' => $employee->id] + $data)->assertUnprocessable();
    }

    public function test_whoever_leaves_loses_access_at_once(): void
    {
        foreach (['resigned', 'deleted'] as $how) {
            $user = $this->user('employee');
            $employee = $this->employee(user: $user);
            $this->login($user)->assertOk();
            $this->assertSame(1, $user->tokens()->count());
            $how === 'deleted' ? $employee->delete() : $employee->update(['status' => $how]);
            $this->assertSame(0, $user->tokens()->count(), $how);
            $this->login($user)->assertUnauthorized();
        }
    }
}
