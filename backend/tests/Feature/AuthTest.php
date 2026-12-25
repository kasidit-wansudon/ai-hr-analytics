<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Hashing\HashManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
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

    public function test_the_mistakes_of_others_lock_nobody_out(): void
    {
        [$victim, $other] = [$this->user(), $this->user()];
        for ($i = 0; $i < 10; $i++) {
            $this->login($victim, 'wrong')->assertUnauthorized();
        }
        $victim->email = ' '.strtoupper($victim->email);
        $this->login($victim)->assertTooManyRequests();
        $this->login($other)->assertOk();
        for ($i = 0; $i < 49; $i++) {
            $this->postJson('/api/auth/login', ['email' => "nobody$i@example.com", 'password' => 'x']);
        }
        $this->login($other)->assertTooManyRequests(); // whoever tries many accounts is stopped as well
    }

    public function test_only_a_trusted_proxy_names_the_visitor(): void
    {
        $user = $this->user();
        foreach (['' => 429, '*' => 200] as $trusted => $status) {
            config(['trustedproxy.proxies' => $trusted ?: null]);
            Cache::flush();
            for ($i = 0; $i < 10; $i++) {
                $this->withHeader('X-Forwarded-For', '203.0.113.1')->login($user, 'wrong')->assertUnauthorized();
            }
            $this->withHeader('X-Forwarded-For', '203.0.113.2')->login($user)->assertStatus($status);
        }
    }

    public function test_an_unknown_address_takes_no_longer_than_a_known_one(): void
    {
        $hash = new class($this->app) extends HashManager
        {
            public array $calls = [];

            public function make($value, array $options = [])
            {
                $this->calls[] = 'make';

                return parent::make($value, $options);
            }

            public function check($value, $hashedValue, array $options = [])
            {
                $this->calls[] = 'check';

                return parent::check($value, $hashedValue, $options);
            }
        };
        $user = $this->user();
        $this->login($user, 'wrong');
        Hash::swap($hash);
        $this->login($user, 'wrong')->assertUnauthorized();
        $known = $hash->calls;
        $hash->calls = [];
        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'x'])->assertUnauthorized();
        $this->assertSame([['check'], ['check']], [$known, $hash->calls]);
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
