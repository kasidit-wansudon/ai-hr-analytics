<?php

namespace Tests\Feature;

use App\Models\LogEntry;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Somebody else saves the same value after the check and before the save.
 * Here one process plays both; SameMomentTest does it with real ones.
 */
class TakenMeanwhileTest extends TestCase
{
    /** Saves the row at the moment in which a check has just found the value free. */
    private function meanwhile(string $table, string $column, array $row): void
    {
        $done = false;
        DB::listen(function (QueryExecuted $query) use ($table, $column, $row, &$done) {
            if (! $done && str_contains($query->sql, 'count(*)') && str_contains($query->sql, $table) && in_array($row[$column], $query->bindings, true)) {
                $done = true;
                DB::table($table)->insert($row);
            }
        });
    }

    public function test_holiday(): void
    {
        $this->as($this->user());
        $this->meanwhile('holidays', 'date', ['date' => '2026-03-11', 'name' => 'First', 'tenant_id' => 1]);
        $this->postJson('/api/holidays', ['date' => '2026-03-11', 'name' => 'Second'])
            ->assertUnprocessable()->assertJsonPath('errors.date', ['There is a holiday on this day already.']);
        $this->assertSame(['First'], DB::table('holidays')->pluck('name')->all());
        $this->assertSame(0, LogEntry::count());
    }

    public function test_new_department(): void
    {
        $this->as($this->user());
        $this->meanwhile('departments', 'code', ['name' => 'First', 'code' => 'NEW', 'tenant_id' => 1]);
        $this->postJson('/api/departments', ['name' => 'Second', 'code' => 'NEW'])
            ->assertUnprocessable()->assertJsonPath('errors.code', ['The code has already been taken.']);
        $this->assertSame(['First'], DB::table('departments')->pluck('name')->all());
    }

    public function test_other_code_for_a_department(): void
    {
        $department = $this->department();
        $this->as($this->user());
        $this->meanwhile('departments', 'code', ['name' => 'First', 'code' => 'NEW', 'tenant_id' => 1]);
        $this->putJson("/api/departments/{$department->id}", ['name' => 'Second', 'code' => 'NEW'])
            ->assertUnprocessable()->assertJsonPath('errors.code', ['The code has already been taken.']);
        $this->assertSame('Engineering', $department->refresh()->name);
    }

    public function test_employee(): void
    {
        $there = $this->employee();
        $this->as($this->user());
        $row = array_diff_key($there->getAttributes(), ['id' => 0]);
        $this->meanwhile('employees', 'employee_code', ['employee_code' => 'NEW', 'email' => 'first@example.com'] + $row);
        $this->postJson('/api/employees', ['employee_code' => 'NEW', 'email' => 'second@example.com'] + $row)
            ->assertUnprocessable()->assertJsonPath('errors.employee_code', ['The employee code has already been taken.']);
        $this->assertSame(0, LogEntry::count());
    }

    public function test_other_address_for_an_account(): void
    {
        $user = $this->user('employee');
        $this->as($this->user());
        $this->meanwhile('users', 'email', ['name' => 'First', 'email' => 'new@example.com', 'password' => 'x', 'tenant_id' => 2]);
        $this->patchJson("/api/users/{$user->id}", ['name' => 'Second', 'email' => 'new@example.com'])
            ->assertUnprocessable()->assertJsonPath('errors.email', ['The email has already been taken.']);
        $this->assertSame([$user->name, $user->email], [$user->refresh()->name, $user->email]);
        $this->assertSame(0, LogEntry::count());
    }

    public function test_new_company(): void
    {
        $this->meanwhile('users', 'email', ['name' => 'First', 'email' => 'new@example.com', 'password' => 'x', 'tenant_id' => 1]);
        $this->artisan('company:create', ['name' => 'Second', 'email' => 'new@example.com'])
            ->expectsOutputToContain('The email has already been taken.')->assertFailed();
        $this->assertSame(['First'], DB::table('users')->pluck('name')->all());
    }
}
