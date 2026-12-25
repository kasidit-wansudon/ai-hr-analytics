<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * An invented company for trying things out. Every account has the password
 * "password", so this must never run on a server that others can reach.
 */
class DatabaseSeeder extends Seeder
{
    private const TENANT = 1;

    // name, code, position of the manager, position of the others, and the people: name, yearly salary
    private const COMPANY = [
        ['Engineering', 'ENG', 'Engineering Manager', 'Software Engineer', [
            'Alice Johnson' => 140000, 'Bob Smith' => 110000, 'Charlie Brown' => 72000, 'Diana Lee' => 68000,
            'Edward Wilson' => 95000, 'Rachel Hall' => 75000, 'Samuel Allen' => 105000,
        ]],
        ['Human Resources', 'HR', 'HR Manager', 'HR Specialist', ['Fiona Davis' => 95000, 'George Martinez' => 62000, 'Hannah Taylor' => 58000]],
        ['Marketing', 'MKT', 'Marketing Manager', 'Marketing Analyst', ['Ivan Anderson' => 100000, 'Julia Thomas' => 52000, 'Kevin Jackson' => 55000, 'Tina Young' => 50000]],
        ['Finance', 'FIN', 'Finance Manager', 'Financial Analyst', ['Laura White' => 98000, 'Michael Harris' => 72000, 'Nancy Clark' => 65000]],
        ['Operations', 'OPS', 'Operations Manager', 'Operations Coordinator', ['Oscar Lewis' => 90000, 'Patricia Robinson' => 48000, 'Quentin Walker' => 45000]],
    ];

    private const LEFT = ['Quentin Walker' => ['resigned', 15], 'Tina Young' => ['terminated', 40]];

    // These two are absent often, so that the risk score has something to show.
    private const OFTEN_ABSENT = ['Charlie Brown', 'Patricia Robinson'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data has public passwords and is not for production.');
        }
        mt_srand(7); // the same company every time
        $password = Hash::make('password');
        $account = fn (string $name, string $email, string $role) => User::create([
            'name' => $name, 'email' => $email, 'password' => $password, 'role' => $role, 'tenant_id' => self::TENANT,
        ]);
        $admin = $account('Admin', 'admin@example.com', 'admin');

        $number = 0;
        foreach (self::COMPANY as [$name, $code, $managerTitle, $title, $people]) {
            $department = Department::create(['name' => $name, 'code' => $code, 'tenant_id' => self::TENANT]);
            $manager = $department->positions()->create(['title' => $managerTitle, 'level' => 'manager', 'tenant_id' => self::TENANT]);
            $staff = $department->positions()->create(['title' => $title, 'level' => 'staff', 'tenant_id' => self::TENANT]);
            foreach ($people as $person => $salary) {
                $leads = $person === array_key_first($people);
                [$first, $last] = explode(' ', $person);
                $email = strtolower("$first.$last@example.com");
                [$status, $daysAgo] = self::LEFT[$person] ?? ['active', null];
                $employee = Employee::create([
                    'user_id' => $account($person, $email, $leads ? 'manager' : 'employee')->id,
                    'department_id' => $department->id,
                    'position_id' => $leads ? $manager->id : $staff->id,
                    'employee_code' => sprintf('EMP%04d', ++$number),
                    'first_name' => $first, 'last_name' => $last, 'email' => $email,
                    'phone' => sprintf('+1-555-0100-%02d', $number), // 555-01xx is reserved for examples
                    'hire_date' => today()->subDays(mt_rand(90, 1500)),
                    'resign_date' => $daysAgo ? today()->subDays($daysAgo) : null,
                    'salary' => $salary, 'status' => $status, 'tenant_id' => self::TENANT,
                ]);
                if ($leads) {
                    $department->update(['manager_id' => $employee->id]);
                }
                $this->attendance($employee, in_array($person, self::OFTEN_ABSENT, true) ? 30 : 4);
                $this->leaves($employee, $admin);
            }
        }
    }

    private function attendance(Employee $employee, int $absentPercent): void
    {
        $last = $employee->resign_date ?? today()->subDay();
        $rows = [];
        for ($day = today()->subDays(90); $day <= $last; $day = $day->copy()->addDay()) {
            if ($day->isWeekend()) {
                continue;
            }
            $row = [
                'employee_id' => $employee->id, 'date' => $day->toDateString(), 'check_in' => null, 'check_out' => null,
                'hours_worked' => null, 'status' => 'absent', 'is_anomaly' => false, 'tenant_id' => self::TENANT,
                'created_at' => now(), 'updated_at' => now(),
            ];
            if (mt_rand(1, 100) > $absentPercent) {
                $odd = mt_rand(1, 150) === 1; // a very early or a very short day
                $in = $day->copy()->setTime(8, 30)->addMinutes($odd ? mt_rand(-240, 240) : mt_rand(0, 40) + (mt_rand(1, 10) === 1 ? mt_rand(10, 60) : 0));
                $minutes = $odd ? mt_rand(60, 840) : mt_rand(490, 550);
                $row = [
                    'check_in' => $in, 'check_out' => $in->copy()->addMinutes($minutes),
                    'hours_worked' => round($minutes / 60, 2),
                    'status' => $in->format('H:i') > config('hr.late_after') ? 'late' : 'present',
                ] + $row;
            }
            $rows[] = $row;
        }
        Attendance::insert($rows);
    }

    private function leaves(Employee $employee, User $admin): void
    {
        $reasons = ['annual' => 'Family holiday', 'sick' => 'Flu', 'personal' => 'Moving house'];
        for ($i = mt_rand(2, 5); $i > 0; $i--) {
            $start = Carbon::today()->subDays(mt_rand(10, 350));
            $start = $start->isWeekend() ? $start->next('Monday') : $start;
            $days = mt_rand(1, 6 - min(5, $start->dayOfWeekIso)); // within one week
            $type = array_rand($reasons);
            Leave::create([
                'employee_id' => $employee->id, 'type' => $type, 'reason' => $reasons[$type],
                'start_date' => $start, 'end_date' => $start->copy()->addDays($days - 1), 'days' => $days,
                'status' => mt_rand(1, 6) === 1 ? 'rejected' : 'approved', 'decided_by' => $admin->id, 'tenant_id' => self::TENANT,
            ]);
        }
        if ($employee->status === 'active' && mt_rand(1, 3) === 1) {
            $start = Carbon::today()->next('Monday')->addWeeks(mt_rand(0, 6));
            Leave::create([
                'employee_id' => $employee->id, 'type' => 'annual', 'reason' => 'Holiday', 'start_date' => $start,
                'end_date' => $start->copy()->addDays(2), 'days' => 3, 'tenant_id' => self::TENANT,
            ]);
        }
    }
}
