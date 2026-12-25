<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LogTest extends TestCase
{
    /** @return list<array> the newest first */
    private function entries(string $query = ''): array
    {
        return $this->getJson("/api/log?per_page=100$query")->assertOk()->json('data');
    }

    public function test_accounts_and_roles(): void
    {
        $admin = $this->user();
        $employee = $this->employee();
        $this->as($admin);
        $id = $this->postJson('/api/users', ['name' => 'Jane', 'email' => 'jane@example.com', 'role' => 'employee', 'password' => 'the first password'])->json('data.id');
        $this->patchJson("/api/users/$id", ['role' => 'manager', 'employee_id' => $employee->id, 'is_active' => true])->assertOk();
        $this->patchJson("/api/users/$id", ['role' => 'manager', 'employee_id' => $employee->id])->assertOk(); // no change, no entry
        $code = $this->postJson("/api/users/$id/reset-code")->json('data.code');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/reset-password', ['code' => $code, 'password' => 'the second password'])->assertOk();
        $token = $this->postJson('/api/auth/login', ['email' => 'jane@example.com', 'password' => 'the second password'])->json('token');
        $this->withToken($token)->putJson('/api/auth/password', ['current_password' => 'the second password', 'password' => 'the third password'])->assertNoContent();
        $this->as($admin)->patchJson("/api/users/$id", ['name' => 'Jane', 'email' => 'doe@example.com'])->assertOk();
        $this->patchJson("/api/users/$id", ['is_active' => false])->assertOk();
        $this->patchJson("/api/users/$id", ['is_active' => true])->assertOk();

        $entries = array_reverse($this->entries());
        $this->assertEquals([ // MySQL sorts the keys of the details
            ['account.created', $admin->name, ['role' => 'employee']],
            ['account.role', $admin->name, ['from' => 'employee', 'to' => 'manager']],
            ['account.employee', $admin->name, ['from' => null, 'to' => $employee->full_name]],
            ['account.reset_link', $admin->name, []],
            ['account.password_reset', 'Jane', []],
            ['account.password_changed', 'Jane', []],
            ['account.email', $admin->name, ['from' => 'jane@example.com', 'to' => 'doe@example.com']],
            ['account.switched_off', $admin->name, []],
            ['account.switched_on', $admin->name, []],
        ], array_map(fn ($e) => [$e['action'], $e['by'], $e['details']], $entries));
        $this->assertSame(['Jane'], array_unique(array_column($entries, 'about')));

        $everything = json_encode(DB::table('log_entries')->get());
        $secrets = ['the first', 'the second', 'the third', $code, hash('sha256', $code), json_decode(json_encode(DB::table('users')->where('id', $id)->value('password')))];
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString(trim(json_encode($secret), '"'), $everything);
        }
    }

    public function test_salaries_and_people_who_leave(): void
    {
        $department = $this->department();
        $this->as($this->user());
        $id = $this->postJson('/api/employees', [
            'department_id' => $department->id, 'position_id' => $department->positions()->first()->id, 'employee_code' => 'NEW1',
            'first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com', 'hire_date' => '2024-01-15', 'salary' => 75000,
        ])->assertCreated()->json('data.id');
        $this->putJson("/api/employees/$id", ['salary' => 75000, 'phone' => '1'])->assertOk(); // the same salary
        $this->putJson("/api/employees/$id", ['salary' => 80000.5])->assertOk();
        $this->putJson("/api/employees/$id", ['salary' => -1])->assertUnprocessable();
        $this->putJson("/api/employees/$id", ['status' => 'resigned'])->assertOk();
        $this->deleteJson("/api/employees/$id")->assertNoContent();
        $entries = array_reverse($this->entries());
        $this->assertSame(['salary.set', 'salary.set', 'employee.status', 'employee.deleted'], array_column($entries, 'action'));
        $this->assertEquals(['from' => null, 'to' => 75000], $entries[0]['details']);
        $this->assertEquals(['from' => 75000, 'to' => 80000.5], $entries[1]['details']);
        $this->assertEquals(['from' => 'active', 'to' => 'resigned'], $entries[2]['details']);
        $this->assertSame('Jane Doe', $entries[3]['about']);
        $this->assertCount(2, $this->entries('&kind=salary'));
        $this->assertCount(4, $this->entries('&search=doe'));
        $this->assertCount(0, $this->entries('&search=smith'));
        $this->getJson('/api/log?kind=secret')->assertUnprocessable();
    }

    public function test_leave_decisions(): void
    {
        $department = $this->department();
        $manager = $this->user('manager');
        $this->employee($department, $manager);
        $employee = $this->employee($department);
        $leave = fn () => $employee->leaves()->create(['type' => 'sick', 'start_date' => '2026-03-09', 'end_date' => '2026-03-10', 'days' => 2, 'reason' => 'private matter', 'tenant_id' => 1]);
        [$first, $second] = [$leave(), $leave()];
        $this->as($manager)->postJson("/api/leaves/{$first->id}/approve")->assertOk();
        $this->postJson("/api/leaves/{$first->id}/reject")->assertConflict();
        $this->postJson("/api/leaves/{$second->id}/reject")->assertOk();
        $entries = $this->as($this->user())->entries();
        $this->assertSame(['leave.rejected', 'leave.approved'], array_column($entries, 'action'));
        $this->assertSame([$manager->name, $employee->full_name], [$entries[1]['by'], $entries[1]['about']]);
        $this->assertEquals(['type' => 'sick', 'start_date' => '2026-03-09', 'end_date' => '2026-03-10', 'days' => 2], $entries[1]['details']);
    }

    public function test_each_company_reads_its_own_log(): void
    {
        foreach ([1, 2] as $tenant) {
            $user = $this->user('employee', $tenant);
            $this->as($this->user('admin', $tenant))->patchJson("/api/users/{$user->id}", ['role' => 'manager'])->assertOk();
            $this->assertSame([$user->name], array_column($this->entries(), 'about'));
        }
        // The two entries without a session name the company themselves.
        $code = $this->postJson("/api/users/{$user->id}/reset-code")->json('data.code');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/reset-password', ['code' => $code, 'password' => 'another long password'])->assertOk();
        $this->assertCount(3, $this->as($this->user('admin', 2))->entries());
        $this->assertCount(1, $this->as($this->user())->entries());
        // Nobody can change it.
        foreach (['post', 'put', 'patch', 'delete'] as $method) {
            $this->json($method, '/api/log')->assertMethodNotAllowed();
        }
    }
}
