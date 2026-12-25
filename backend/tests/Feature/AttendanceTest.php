<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\AnomalyDetector;
use Illuminate\Support\Facades\DB;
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

    public function test_a_second_check_out_does_not_end_the_shift_of_yesterday(): void
    {
        $user = $this->user('employee');
        $yesterday = $this->employee(user: $user)->attendances()->create(['date' => '2026-03-02', 'check_in' => '2026-03-02 18:00', 'tenant_id' => 1]);
        $this->travelTo('2026-03-03 09:00');
        $this->as($user)->postJson('/api/attendance/check-in')->assertCreated();
        $this->travelTo('2026-03-03 16:00');
        $this->postJson('/api/attendance/check-out')->assertOk()->assertJsonPath('data.hours_worked', 7);
        $this->postJson('/api/attendance/check-out')->assertConflict();
        $this->assertNull($yesterday->refresh()->check_out);
    }

    public function test_the_time_after_which_somebody_is_late_can_be_written_without_a_zero(): void
    {
        $read = function (string $value) {
            $_SERVER['HR_LATE_AFTER'] = $value;
            try {
                return (require config_path('hr.php'))['late_after'];
            } finally {
                unset($_SERVER['HR_LATE_AFTER']);
            }
        };
        $this->assertSame(['09:15', '09:15', '14:00'], array_map($read, ['9:15', '', '14:00']));
        $this->expectExceptionMessage('HR_LATE_AFTER must be a time such as 09:15, not "quarter past nine"');
        $read('quarter past nine');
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

    public function test_whoever_does_not_come_is_absent(): void
    {
        $this->travelTo('2026-03-02 08:00'); // a Monday
        $admin = $this->user();
        $department = $this->department();
        $came = $this->employee($department);
        $away = $this->employee($department);
        $ill = $this->employee($department);
        $this->employee($department, data: ['hire_date' => '2026-03-04']); // begins the day after
        $this->employee($department, data: ['status' => 'resigned', 'resign_date' => '2026-03-02']);
        $this->employee($department)->delete();
        $this->user('admin', 2);
        $this->employee($this->department(tenant: 2)); // a company that does not use the check-in
        $leave = fn (Employee $e, string $status) => $e->leaves()->create(['type' => 'sick', 'start_date' => '2026-03-03', 'end_date' => '2026-03-04', 'days' => 2, 'reason' => 'x', 'status' => $status, 'tenant_id' => 1]);
        $leave($away, 'approved');
        $asked = $leave($ill, 'pending');
        $this->travelTo('2026-03-03 08:30');
        $late = $this->employee($department); // entered today
        $this->day($came, '2026-03-03');
        $this->travelTo('2026-03-04 01:00');
        foreach (['Company 1: 1 absence', 'Company 1: 0 absences'] as $said) { // nothing twice
            $this->artisan('attendance:record-absences')->expectsOutput($said)->expectsOutput('Company 2: 0 absences')->assertSuccessful();
            $this->assertSame([[$ill->id, '2026-03-03']], Attendance::where('status', 'absent')->get()->map(fn (Attendance $a) => [$a->employee_id, $a->date->toDateString()])->all());
        }
        $this->as($admin)->getJson('/api/attendance/stats')->assertJsonPath('data.attendance_rate', 50)->assertJsonPath('data.absent_days', 1);

        $this->postJson("/api/leaves/{$asked->id}/approve")->assertOk(); // the reason came later
        $this->getJson('/api/attendance/stats')->assertJsonPath('data.attendance_rate', 100)->assertJsonPath('data.absent_days', 0);

        $this->day($came, '2026-03-06');
        $this->travelTo('2026-03-10 01:00'); // the server stood still since Wednesday; Saturday and Sunday do not count
        $this->day($came, '2026-03-07');
        $this->artisan('attendance:record-absences')->expectsOutput('Company 1: 4 absences')->assertSuccessful();
        $this->assertSame(['2026-03-06'], Attendance::where('status', 'absent')->get()->map(fn (Attendance $a) => $a->date->toDateString())->unique()->all());
        $this->assertContains($late->id, Attendance::where('status', 'absent')->pluck('employee_id')->all());
        $this->postJson('/api/holidays', ['date' => '2026-03-06', 'name' => 'Founding day'])->assertCreated();
        $this->artisan('attendance:record-absences')->expectsOutput('Company 1: 0 absences')->assertSuccessful();
        $this->assertSame(0, Attendance::where('status', 'absent')->count());
    }

    public function test_whoever_comes_back_was_not_absent_before(): void
    {
        $this->travelTo('2026-03-02 08:00');
        $department = $this->department();
        $came = $this->employee($department);
        $back = $this->employee($department, data: ['status' => 'resigned', 'resign_date' => '2026-01-31']);
        foreach (['2026-04-02', '2026-04-03', '2026-04-06', '2026-04-07'] as $day) {
            $this->day($came, $day);
        }
        $this->travelTo('2026-04-06 10:00');
        $this->as($this->user())->putJson("/api/employees/{$back->id}", ['status' => 'active'])->assertOk();
        $this->travelTo('2026-04-08 01:00');
        $this->artisan('attendance:record-absences')->expectsOutput('Company 1: 1 absence')->assertSuccessful();
        $this->assertSame('2026-04-07', $back->attendances()->sole()->date->toDateString());
    }

    public function test_a_holiday_entered_by_mistake_loses_no_absence(): void
    {
        $this->travelTo('2026-03-02 08:00');
        foreach ([1, 2] as $tenant) {
            $department = $this->department(tenant: $tenant);
            $this->day($this->employee($department), '2026-03-10');
            $this->employee($department)->attendances()->create(['date' => '2026-03-10', 'status' => 'absent', 'tenant_id' => $tenant]);
        }
        $absent = fn () => Attendance::withoutGlobalScopes()->where('status', 'absent')->orderBy('tenant_id')->pluck('tenant_id')->all();
        $this->travelTo('2026-05-04 10:00'); // longer ago than the command looks back
        $id = $this->as($this->user())->postJson('/api/holidays', ['date' => '2026-03-10', 'name' => 'Wrong day'])->assertCreated()->json('data.id');
        $this->assertSame([2], $absent());
        $this->deleteJson("/api/holidays/$id")->assertOk();
        $this->assertSame([1, 2], $absent());
    }

    public function test_absences_of_a_very_large_company(): void
    {
        $this->travelTo('2026-03-04 01:00');
        $this->user();
        $first = $this->employee();
        $this->day($first, '2026-03-03');
        $person = ['department_id' => $first->department_id, 'position_id' => $first->position_id, 'first_name' => 'x', 'last_name' => 'x', 'hire_date' => '2024-01-15', 'salary' => 1, 'tenant_id' => 1, 'created_at' => '2024-01-15 08:00'];
        foreach (array_chunk(range(1, 6000), 1000) as $some) { // more than SQLite takes in one command
            DB::table('employees')->insert(array_map(fn (int $n) => $person + ['employee_code' => "X$n", 'email' => "x$n@example.com"], $some));
        }
        $this->artisan('attendance:record-absences')->expectsOutput('Company 1: 6000 absences')->assertSuccessful();
    }

    public function test_a_large_company_is_checked_in_groups_of_employees(): void
    {
        $department = $this->department();
        foreach (range(1, 5) as $n) {
            $employee = $this->employee($department);
            $this->day($employee, now()->subDays(1)->toDateString());
            $this->day($employee, now()->subDays(2)->toDateString(), more: ['is_anomaly' => true]);
        }
        $first = now()->subDay()->toDateString();
        Http::fake(['*' => fn ($r) => Http::response(['results' => array_map(fn (array $day) => ['is_anomaly' => $day['date'] === $first, 'score' => 0], $r['records'])])]);
        $this->app->when(AnomalyDetector::class)->needs('$atOnce')->give(4);
        $this->as($this->user())->postJson('/api/attendance/detect-anomalies')->assertOk()->assertJsonPath('data.anomalies', 5);
        $this->assertSame([$first], Attendance::where('is_anomaly', true)->get()->map(fn (Attendance $a) => $a->date->toDateString())->unique()->all());
        $this->assertSame([2, 2, 1], Http::recorded()->map(fn ($pair) => count(array_unique(array_column($pair[0]['records'], 'employee_id'))))->all());
        $this->assertSame([4, 4, 2], Http::recorded()->map(fn ($pair) => count($pair[0]['records']))->all());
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
