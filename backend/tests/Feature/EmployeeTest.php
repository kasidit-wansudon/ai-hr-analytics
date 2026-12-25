<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    private function data(Department $department, array $more = []): array
    {
        return $more + [
            'department_id' => $department->id, 'position_id' => $department->positions()->first()->id, 'employee_code' => 'NEW1',
            'first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com', 'hire_date' => '2024-01-15', 'salary' => 75000,
        ];
    }

    public function test_admin_creates_changes_and_deletes(): void
    {
        $admin = $this->user();
        $department = $this->department();
        $id = $this->as($admin)->postJson('/api/employees', $this->data($department))->assertCreated()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.hire_date', '2024-01-15')->assertJsonPath('data.department.name', 'Engineering')->json('data.id');
        $this->putJson("/api/employees/$id", ['salary' => 80000])->assertOk()->assertJsonPath('data.salary', 80000)->assertJsonPath('data.first_name', 'Jane');
        $this->deleteJson("/api/employees/$id")->assertNoContent();
        $this->getJson("/api/employees/$id")->assertNotFound();
        $this->assertSoftDeleted('employees', ['id' => $id]);
    }

    public function test_bad_data_is_refused(): void
    {
        $ours = $this->department();
        $other = $this->department('Sales');
        $foreign = $this->department(tenant: 2);
        $this->employee($ours, data: ['employee_code' => 'TAKEN']);
        $this->employee($foreign, data: ['employee_code' => 'NEW1']); // another company may use the same code
        $foreignPosition = $foreign->positions()->first()->id;
        $this->as($this->user());
        foreach ([
            ['employee_code' => 'TAKEN'], ['email' => 'no'], ['salary' => -1], ['hire_date' => 'soon'], ['status' => 'on_leave'],
            ['position_id' => $other->positions()->first()->id],
            ['department_id' => $foreign->id, 'position_id' => $foreignPosition],
        ] as $change) {
            $this->postJson('/api/employees', $this->data($ours, $change))->assertUnprocessable();
        }
        $this->postJson('/api/employees', $this->data($ours))->assertCreated();
    }

    public function test_last_day_follows_the_status(): void
    {
        $id = $this->employee()->id;
        $this->as($this->user());
        $this->putJson("/api/employees/$id", ['status' => 'resigned'])->assertJsonPath('data.resign_date', now()->toDateString());
        $this->putJson("/api/employees/$id", ['resign_date' => '2025-03-31'])->assertJsonPath('data.resign_date', '2025-03-31');
        $this->putJson("/api/employees/$id", ['resign_date' => '2020-01-01'])->assertUnprocessable(); // before the first day
        $this->putJson("/api/employees/$id", ['status' => 'active'])->assertJsonPath('data.resign_date', null);
    }

    public function test_the_last_day_stays_when_somebody_leaves_during_another_change(): void
    {
        $employee = $this->employee();
        DB::listen(function ($query) use ($employee) { // after the check, before the change is saved
            if (str_contains($query->sql, 'count(*)') && in_array('NEW1', $query->bindings, true)) {
                DB::table('employees')->where('id', $employee->id)->update(['status' => 'resigned', 'resign_date' => '2025-03-31']);
            }
        });
        $this->as($this->user())->putJson("/api/employees/{$employee->id}", ['employee_code' => 'NEW1'])->assertOk()
            ->assertJsonPath('data.status', 'resigned')->assertJsonPath('data.resign_date', '2025-03-31');
    }

    public function test_who_sees_whom(): void
    {
        $engineering = $this->department();
        $sales = $this->department('Sales');
        $manager = $this->user('manager');
        $worker = $this->user('employee');
        $lead = $this->employee($engineering, $manager);
        $own = $this->employee($engineering, $worker);
        $colleague = $this->employee($sales);
        $foreign = $this->employee($this->department(tenant: 2));
        $sees = [
            'admin' => [$this->user(), [$lead->id, $own->id, $colleague->id]],
            'manager' => [$manager, [$lead->id, $own->id]],
            'employee' => [$worker, [$own->id]],
            'account without employee' => [$this->user('employee'), []],
            'manager without employee' => [$this->user('manager'), []],
        ];
        foreach ($sees as $who => [$user, $ids]) {
            $this->as($user);
            $this->assertEqualsCanonicalizing($ids, $this->getJson('/api/employees')->assertOk()->json('data.*.id'), $who);
            foreach ([$lead, $own, $colleague, $foreign] as $employee) {
                $status = in_array($employee->id, $ids, true) ? 200 : ($employee->tenant_id === 1 ? 403 : 404);
                $this->getJson("/api/employees/{$employee->id}")->assertStatus($status);
                $expected = $user->isAdmin() ? ($employee->tenant_id === 1 ? 200 : 404) : ($employee->tenant_id === 1 ? 403 : 404);
                $this->putJson("/api/employees/{$employee->id}", ['phone' => '1'])->assertStatus($expected);
            }
        }
    }

    public function test_salary_is_for_the_admin_and_the_person(): void
    {
        $department = $this->department();
        $manager = $this->user('manager');
        $worker = $this->user('employee');
        $this->employee($department, $manager);
        $id = $this->employee($department, $worker)->id;
        $this->as($this->user())->getJson("/api/employees/$id")->assertJsonPath('data.salary', 60000);
        $this->as($worker)->getJson("/api/employees/$id")->assertJsonPath('data.salary', 60000);
        $this->as($manager)->getJson("/api/employees/$id")->assertOk()->assertJsonMissingPath('data.salary');
    }

    public function test_search_filter_and_sort(): void
    {
        $department = $this->department();
        $this->employee($department, data: ['first_name' => 'Alice', 'last_name' => 'Johnson', 'hire_date' => '2025-01-01']);
        $this->employee($department, data: ['first_name' => 'Bob', 'last_name' => 'Johnson', 'status' => 'resigned', 'resign_date' => '2025-02-01']);
        $this->employee($this->department('100% Sales'), data: ['first_name' => 'Zoe', 'last_name' => 'Hundred']);
        $this->as($this->user());
        $names = fn (string $query) => $this->getJson("/api/employees?$query")->assertOk()->json('data.*.first_name');
        $this->assertSame(['Alice'], $names('search=alice+johnson'));
        $this->assertSame([], $names('search=%25'));
        $this->assertSame(['Bob'], $names('status=resigned'));
        $this->assertSame(['Zoe'], $names('department_id='.Department::where('name', '100% Sales')->value('id')));
        $this->assertSame(['Zoe', 'Bob', 'Alice'], $names('sort=name&direction=desc'));
        $this->assertSame(['Zoe'], $names('per_page=2&page=2'));
        $this->getJson('/api/employees?sort=salary')->assertUnprocessable();
        $this->getJson('/api/employees?per_page=100000')->assertUnprocessable();
    }

    public function test_risk_is_calculated_from_the_records(): void
    {
        $manager = $this->user('manager');
        $department = $this->department('Sales');
        $own = $this->employee($department, $manager);
        $employee = $this->employee($department, data: ['hire_date' => now()->subMonthsNoOverflow(5)]);
        foreach (['present', 'late', 'absent', 'present'] as $i => $status) {
            $employee->attendances()->create(['date' => now()->subDays($i + 1), 'status' => $status, 'tenant_id' => 1]);
        }
        $employee->attendances()->create(['date' => now()->subDays(200), 'status' => 'absent', 'tenant_id' => 1]); // too old
        foreach (['approved' => 4, 'rejected' => 9] as $status => $days) {
            $employee->leaves()->create(['type' => 'annual', 'start_date' => now()->subDays(20), 'end_date' => now()->subDays(10), 'days' => $days, 'reason' => 'x', 'status' => $status, 'tenant_id' => 1]);
        }
        Http::fake(['*/predict/turnover' => Http::response(['predictions' => [['risk_score' => 0.42, 'risk_level' => 'medium', 'factors' => ['absence_rate' => 0.5]]]])]);
        $this->as($manager)->getJson("/api/employees/{$employee->id}/risk")->assertOk()->assertJsonPath('data.risk_level', 'medium');
        $facts = ['tenure_months' => 5, 'absence_rate' => 0.25, 'department' => 'Sales', 'recent_leave_days' => 4];
        Http::assertSent(fn ($r) => $r->data() == ['employees' => [$facts]]);
        $this->getJson("/api/employees/{$own->id}/risk")->assertForbidden();
        $this->as($this->user())->getJson("/api/employees/{$employee->id}/risk")->assertOk();
        Http::assertSent(fn ($r) => $r->data() == ['employees' => [$facts + ['salary' => 60000]]]);
    }

    public function test_the_risk_does_not_tell_a_manager_the_salary(): void
    {
        $manager = $this->user('manager');
        $department = $this->department();
        $this->employee($department, $manager);
        $id = $this->employee($department)->id;
        Http::fake(['*/predict/turnover' => fn ($r) => Http::response(['predictions' => array_map(fn () => ['risk_score' => 0.1, 'risk_level' => 'low', 'factors' => []], $r['employees'])])]);
        $this->as($manager);
        $this->getJson("/api/employees/$id/risk")->assertOk();
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.risk_levels.low', 1);
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($r) => str_contains($r->body(), 'salary'));
    }

    public function test_analysis_service_is_down(): void
    {
        $id = $this->employee()->id;
        Http::fake(['*' => Http::response('secret details', 500)]);
        $response = $this->as($this->user())->getJson("/api/employees/$id/risk")->assertStatus(503);
        $this->assertStringNotContainsString('secret', $response->content());
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.risk_levels', null)->assertJsonPath('data.headcount', 1);
    }

    public function test_departments(): void
    {
        $department = $this->department();
        $foreign = $this->department(tenant: 2);
        $employee = $this->employee($department);
        $this->as($this->user());
        $this->assertCount(1, $this->getJson('/api/departments')->assertOk()->json('data'));
        $id = $this->postJson('/api/departments', ['name' => 'Legal', 'code' => 'LEG', 'manager_id' => $employee->id])->assertCreated()->assertJsonPath('data.manager', $employee->full_name)->json('data.id');
        $this->postJson("/api/departments/$id/positions", ['title' => 'Lawyer', 'level' => 'senior'])->assertCreated();
        $this->putJson("/api/departments/$id", ['name' => 'Law'])->assertOk()->assertJsonPath('data.positions.0.title', 'Lawyer');
        $this->putJson("/api/departments/{$foreign->id}", ['name' => 'Law'])->assertNotFound();
        $employee->delete();
        $this->deleteJson("/api/departments/{$department->id}")->assertConflict();
        $this->deleteJson("/api/departments/$id")->assertNoContent();
        $this->as($this->user('manager'))->postJson('/api/departments', ['name' => 'X', 'code' => 'X'])->assertForbidden();
        $this->assertSame(1, Employee::withTrashed()->count());
    }
}
