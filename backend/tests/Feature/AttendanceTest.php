<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    private function day(Employee $employee, string $date, string $status = 'present', array $more = []): Attendance
    {
        $times = $status === 'absent' ? [] : ['check_in' => "$date 08:30:00", 'check_out' => "$date 17:00:00", 'hours_worked' => 8.5];

        return $employee->attendances()->create($more + $times + ['date' => $date, 'status' => $status, 'tenant_id' => $employee->tenant_id]);
    }

    public function test_check_in_is_late_after_a_quarter_past_nine(): void
    {
        foreach (['08:59' => 'present', '09:15' => 'present', '09:16' => 'late', '10:00' => 'late', '13:00' => 'late'] as $time => $status) {
            $user = $this->user('employee');
            $this->employee(user: $user);
            $this->travelTo("2026-03-02 $time:30");
            $this->as($user)->postJson('/api/attendance/check-in')->assertCreated()
                ->assertJsonPath('data.status', $status)->assertJsonPath('data.date', '2026-03-02')->assertJsonPath('data.check_in', $time);
        }
    }

    public function test_one_check_in_a_day(): void
    {
        $user = $this->user('employee');
        $this->employee(user: $user);
        $this->travelTo('2026-03-02 09:00');
        $this->as($user)->postJson('/api/attendance/check-in')->assertCreated();
        $this->postJson('/api/attendance/check-in')->assertConflict();
        $this->travelTo('2026-03-03 09:00');
        $this->postJson('/api/attendance/check-in')->assertCreated();
    }

    public function test_check_out(): void
    {
        $user = $this->user('employee');
        $this->employee(user: $user);
        $this->as($user)->postJson('/api/attendance/check-out')->assertConflict();
        $this->travelTo('2026-03-02 22:00');
        $this->postJson('/api/attendance/check-in')->assertCreated();
        $this->travelTo('2026-03-03 06:30'); // after midnight
        $this->postJson('/api/attendance/check-out')->assertOk()->assertJsonPath('data.hours_worked', 8.5)->assertJsonPath('data.date', '2026-03-02');
        $this->postJson('/api/attendance/check-out')->assertConflict();
    }

    public function test_nobody_checks_in_for_others(): void
    {
        $department = $this->department();
        $manager = $this->user('manager');
        $this->employee($department, $manager);
        $other = $this->employee($department);
        $foreign = $this->employee($this->department(tenant: 2));
        $left = $this->employee($department, data: ['status' => 'resigned', 'resign_date' => '2025-01-01']);
        $this->as($manager)->postJson('/api/attendance/check-in', ['employee_id' => $other->id])->assertForbidden();
        $this->as($this->user());
        $this->postJson('/api/attendance/check-in', ['employee_id' => $foreign->id])->assertUnprocessable();
        $this->postJson('/api/attendance/check-in', ['employee_id' => $left->id])->assertUnprocessable();
        $this->postJson('/api/attendance/check-in')->assertUnprocessable(); // the admin has no own record
        $this->postJson('/api/attendance/check-in', ['employee_id' => $other->id])->assertCreated();
    }

    public function test_list_and_numbers_follow_the_permissions(): void
    {
        $this->travelTo('2026-03-10 12:00');
        $worker = $this->user('employee');
        $own = $this->employee(user: $worker);
        $other = $this->employee($this->department('Sales'));
        $foreign = $this->employee($this->department(tenant: 2));
        $this->day($own, '2026-03-02', 'late');
        $this->day($own, '2026-03-03', 'absent');
        $this->day($other, '2026-03-02', 'present', ['is_anomaly' => true]);
        $this->day($other, '2026-03-03');
        $this->day($other, '2025-12-31', 'absent'); // before the period
        $this->day($foreign, '2026-03-02', 'absent');

        $this->as($worker)->getJson('/api/attendance/stats')->assertOk()->assertJsonPath('data.attendance_rate', 50)->assertJsonPath('data.anomalies', 0);
        $this->assertCount(2, $this->getJson('/api/attendance')->json('data'));
        $this->as($this->user())->getJson('/api/attendance/stats')->assertJson(['data' => [
            'attendance_rate' => 75, 'late_days' => 1, 'absent_days' => 1, 'anomalies' => 1,
            'by_day' => [['date' => '2026-03-02', 'rate' => 100, 'anomalies' => 1], ['date' => '2026-03-03', 'rate' => 50, 'anomalies' => 0]],
        ]]);
        $this->assertCount(4, $this->getJson('/api/attendance')->json('data'));
        $this->assertCount(1, $this->getJson('/api/attendance?anomalies=1')->json('data'));
        $this->assertCount(2, $this->getJson('/api/attendance?date_from=2026-03-03&date_to=2026-03-03')->json('data'));
        $this->getJson('/api/attendance/stats?date_from=2027-01-01&date_to=2027-01-02')->assertJsonPath('data.attendance_rate', null);
        $this->getJson('/api/attendance?date_from=2026-03-03&date_to=2026-03-01')->assertUnprocessable();
    }

    public function test_detection_sets_and_removes_flags(): void
    {
        $employee = $this->employee();
        $foreign = $this->employee($this->department(tenant: 2));
        $yesterday = now()->subDay()->toDateString();
        $odd = $this->day($employee, $yesterday);
        $wasOdd = $this->day($employee, now()->subDays(2)->toDateString(), more: ['is_anomaly' => true]);
        $this->day($employee, now()->subDays(3)->toDateString(), 'absent');
        $this->day($foreign, $yesterday);
        Http::fake(['*/analyze/anomalies' => Http::response(['results' => [['is_anomaly' => true, 'score' => -0.1], ['is_anomaly' => false, 'score' => 0.1]]])]);
        $this->as($this->user('manager'))->postJson('/api/attendance/detect-anomalies')->assertForbidden();
        $this->as($this->user())->postJson('/api/attendance/detect-anomalies')->assertOk()->assertJsonPath('data.anomalies', 1);
        $this->assertTrue($odd->refresh()->is_anomaly);
        $this->assertFalse($wasOdd->refresh()->is_anomaly);
        Http::assertSent(fn ($r) => count($r['records']) === 2 && $r['records'][0] == [
            'employee_id' => $employee->id, 'date' => $yesterday, 'check_in' => '08:30', 'check_out' => '17:00', 'hours_worked' => 8.5,
        ]);
    }
}
