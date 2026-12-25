<?php

namespace Tests;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function user(string $role = 'admin', int $tenant = 1): User
    {
        $n = ++$this->number;

        return User::create(['name' => "User $n", 'email' => "user$n@example.com", 'password' => 'a long password', 'role' => $role, 'tenant_id' => $tenant]);
    }

    protected function department(string $name = 'Engineering', int $tenant = 1): Department
    {
        $department = Department::create(['name' => $name, 'code' => 'D'.++$this->number, 'tenant_id' => $tenant]);
        $department->positions()->create(['title' => 'Staff', 'level' => 'staff', 'tenant_id' => $tenant]);

        return $department;
    }

    protected function employee(?Department $department = null, ?User $user = null, array $data = []): Employee
    {
        $department ??= $this->department();
        $n = ++$this->number;

        return Employee::create($data + [
            'user_id' => $user?->id, 'department_id' => $department->id, 'position_id' => $department->positions()->first()->id,
            'employee_code' => "EMP$n", 'first_name' => "First$n", 'last_name' => "Last$n", 'email' => "employee$n@example.com",
            'hire_date' => '2024-01-15', 'salary' => 60000, 'status' => 'active', 'tenant_id' => $department->tenant_id,
        ]);
    }

    protected function as(User $user): static
    {
        return $this->actingAs($user->refresh(), 'sanctum');
    }
}
