<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Leave;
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
