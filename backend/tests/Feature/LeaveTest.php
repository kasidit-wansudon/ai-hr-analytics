<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Services\Metrics;
use App\Services\WorkingDays;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeaveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-04 12:00'); // a Wednesday
    }

    private function leave(Employee $employee, array $data = []): Leave
    {
        return $employee->leaves()->create($data + ['type' => 'annual', 'start_date' => '2026-03-09', 'end_date' => '2026-03-10', 'days' => 2, 'reason' => 'x', 'tenant_id' => $employee->tenant_id]);
    }

    public function test_weekends_do_not_count(): void
    {
        $user = $this->user('employee');
        $this->employee(user: $user);
        $this->as($user);
        $ask = fn (string $from, string $to, string $type = 'annual') => $this->postJson('/api/leaves', ['type' => $type, 'start_date' => $from, 'end_date' => $to, 'reason' => 'x']);
        $ask('2026-03-05', '2026-03-10')->assertCreated()->assertJsonPath('data.days', 4)->assertJsonPath('data.status', 'pending')->assertJsonPath('data.can_decide', false);
        $ask('2026-03-10', '2026-03-11')->assertUnprocessable(); // overlaps
        $ask('2026-03-14', '2026-03-15')->assertUnprocessable(); // only a weekend
        $ask('2026-03-02', '2026-03-03')->assertUnprocessable(); // in the past
        $ask('2026-03-02', '2026-03-03', 'sick')->assertCreated();
        $ask('2026-04-02', '2026-04-01')->assertUnprocessable();
        Leave::query()->update(['status' => 'rejected']);
        $ask('2026-03-10', '2026-03-11')->assertCreated(); // a rejected request does not block
    }

    public function test_a_day_without_midnight_counts(): void
    {
        date_default_timezone_set('America/Santiago'); // on 2027-09-05 the clock goes from 23:59 to 01:00
        try {
            $count = fn (string $from, string $to) => WorkingDays::count(1, Carbon::parse($from), Carbon::parse($to));
            $this->assertSame(2, $count('2027-09-03', '2027-09-06'));
            $this->assertSame(1, $count('2027-09-05', '2027-09-06'));
        } finally {
            date_default_timezone_set(config('app.timezone'));
        }
    }

    public function test_who_decides(): void
    {
        $department = $this->department();
        $manager = $this->user('manager');
        $worker = $this->user('employee');
        $admin = $this->user();
        $cases = [
            [$worker, $this->employee($department, $worker), 403],
            [$worker, $this->employee($department), 403],
            [$manager, $this->employee($department, $manager), 403], // the own request
            [$manager, $this->employee($this->department('Sales')), 403],
            [$manager, $this->employee($department), 200],
            [$admin, $this->employee($department), 200],
            [$admin, $this->employee($this->department(tenant: 2)), 404],
        ];
        foreach ($cases as $i => [$user, $employee, $status]) {
            $leave = $this->leave($employee);
            $response = $this->as($user)->postJson("/api/leaves/{$leave->id}/".($i % 2 ? 'reject' : 'approve'));
            $this->assertSame($status, $response->status(), "case $i");
            $this->assertSame($status === 200 ? ($i % 2 ? 'rejected' : 'approved') : 'pending', Leave::withoutGlobalScopes()->find($leave->id)->status);
        }
    }

    public function test_a_decision_is_final(): void
    {
        $leave = $this->leave($this->employee());
        $admin = $this->user();
        $this->as($admin)->postJson("/api/leaves/{$leave->id}/approve")->assertOk()->assertJsonPath('data.decided_by', $admin->name);
        $this->postJson("/api/leaves/{$leave->id}/reject")->assertConflict();
        $this->assertSame('approved', $leave->refresh()->status);
    }

    public function test_sick_leave_begins_at_most_30_days_ago(): void
    {
        $user = $this->user('employee');
        $this->employee(user: $user);
        $this->as($user);
        $ask = fn (string $from, string $type) => $this->postJson('/api/leaves', ['type' => $type, 'start_date' => $from, 'end_date' => '2026-02-03', 'reason' => 'x']);
        $ask('2026-02-01', 'sick')->assertUnprocessable()->assertJsonPath('message', 'Sick leave can begin at most 30 days ago.');
        $ask('2026-02-02', 'sick')->assertCreated();
        $ask('2026-02-02', 'annual')->assertUnprocessable()->assertJsonPath('message', 'Only sick leave can begin in the past.');
    }

    public function test_nobody_decides_about_a_deleted_employee(): void
    {
        $leave = $this->leave($this->employee());
        $leave->employee->delete();
        $this->as($this->user())->postJson("/api/leaves/{$leave->id}/approve")->assertConflict()->assertJsonPath('message', 'This employee was deleted.');
        $this->assertSame('pending', $leave->refresh()->status);
    }

    public function test_list_follows_the_permissions(): void
    {
        $worker = $this->user('employee');
        $own = $this->leave($this->employee(user: $worker));
        $other = $this->leave($this->employee(), ['status' => 'approved', 'start_date' => '2026-05-04', 'end_date' => '2026-05-05']);
        $this->leave($this->employee($this->department(tenant: 2)));
        $this->assertSame([$own->id], $this->as($worker)->getJson('/api/leaves')->json('data.*.id'));
        $this->assertSame([$own->id, $other->id], $this->as($this->user())->getJson('/api/leaves')->json('data.*.id')); // open ones first
        $this->assertSame([$other->id], $this->getJson('/api/leaves?status=approved')->json('data.*.id'));
    }

    public function test_leave_is_divided_between_months_and_years(): void
    {
        $this->travelTo('2026-12-25 12:00');
        $employee = $this->employee();
        $this->leave($employee, ['type' => 'sick', 'start_date' => '2026-11-26', 'end_date' => '2026-12-18', 'days' => 16, 'status' => 'approved']);
        $this->leave($employee, ['start_date' => '2026-12-30', 'end_date' => '2027-01-05', 'days' => 5, 'status' => 'approved']);
        $this->leave($employee, ['start_date' => '2027-03-01', 'end_date' => '2027-03-12', 'days' => 10, 'status' => 'approved']);
        $this->leave($employee, ['start_date' => '2026-11-27', 'end_date' => '2026-12-02', 'days' => 4]); // open
        Holiday::create(['date' => '2026-12-08', 'name' => 'Founding day', 'tenant_id' => 1]);
        Holiday::create(['date' => '2026-12-09', 'name' => 'Of another company', 'tenant_id' => 2]);
        $metrics = new Metrics(1);
        $days = fn (string $from, string $to) => $metrics->value('leave_days', Carbon::parse($from), Carbon::parse($to));
        $this->assertSame(3, $days('2026-11-01', '2026-11-30'));
        $this->assertSame(13 + 2, $days('2026-12-01', '2026-12-31'));
        $this->assertSame(3, $days('2027-01-01', '2027-01-31'));
        $this->assertSame(16 + 2, $days('2026-01-01', '2026-12-31'));
        $this->assertSame(5, $days('2026-12-14', '2026-12-20')); // inside of the leave
        $this->assertSame(0, $days('2026-12-19', '2026-12-20'));
        $december = [Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')];
        $this->assertSame(['annual' => 2, 'sick' => 13], $metrics->leaveByType(...$december));
        $this->assertSame(['Engineering' => 15], $metrics->byDepartment('leave_days', ...$december));

        Http::fake(['*' => Http::response(['predictions' => [['risk_score' => 0.1, 'risk_level' => 'low', 'factors' => []]]])]);
        $this->as($this->user())->getJson("/api/employees/{$employee->id}")->assertJsonPath('summary.leave_this_year', ['sick' => 16, 'annual' => 2]);
        $this->travelTo('2027-02-20 12:00'); // the last 90 days begin on 2026-11-22, and in March nobody has been away yet
        $this->getJson("/api/employees/{$employee->id}/risk")->assertOk();
        $this->travelTo('2027-03-10 12:00'); // they begin on 2026-12-10
        $this->getJson("/api/employees/{$employee->id}/risk")->assertOk();
        $this->assertSame([16 + 5, 7 + 5 + 8], Http::recorded()->map(fn ($r) => $r[0]['employees'][0]['recent_leave_days'])->all());
    }

    public function test_forecast_uses_the_last_twelve_months(): void
    {
        $employee = $this->employee();
        foreach (['2025-02-10' => 9, '2025-03-10' => 1, '2026-02-10' => 3, '2026-02-20' => 2, '2026-03-02' => 7] as $start => $days) {
            $this->leave($employee, ['start_date' => $start, 'end_date' => $start, 'days' => $days, 'status' => 'approved']);
        }
        $this->leave($employee, ['start_date' => '2026-02-11', 'days' => 50, 'status' => 'rejected']);
        Http::fake(['*/predict/leave' => Http::response(['predicted_days' => 3.4, 'confidence' => 0.5])]);
        $this->as($this->user())->getJson('/api/leaves/forecast')->assertOk()->assertJsonPath('data.predicted_days', 3.4)
            ->assertJsonPath('data.months.0', ['month' => '2025-03', 'days' => 1])->assertJsonPath('data.months.11', ['month' => '2026-02', 'days' => 5]);
        Http::assertSent(fn ($r) => $r['monthly_leave_days'] === [1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 5]);
        $this->as($this->user('employee'))->getJson('/api/leaves/forecast')->assertForbidden();
    }
}
