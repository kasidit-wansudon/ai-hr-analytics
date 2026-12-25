<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

abstract class Controller
{
    /**
     * Rule for the id of a record of the same company. The exists rule of
     * Laravel asks the table and knows nothing about companies.
     */
    protected function ours(Request $request, string $table): Exists
    {
        return Rule::exists($table, 'id')->where('tenant_id', $request->user()->tenant_id);
    }

    /**
     * Saves what must exist only once. Another request can take the value
     * after the check and before this one saves. Then the check is asked again,
     * so that whoever is second gets its usual answer.
     *
     * @template T
     *
     * @param  Closure(): array  $check
     * @param  Closure(array): T  $save
     * @return T
     */
    protected function saveOnce(Closure $check, Closure $save): mixed
    {
        $data = $check();
        try {
            return $save($data);
        } catch (UniqueConstraintViolationException $e) {
            $check();
            throw $e;
        }
    }

    /**
     * The address of an account is saved and looked for in lower case. Call
     * this before the check: some databases tell capitals apart, others do not.
     */
    protected function lowerEmail(Request $request): void
    {
        if (is_string($email = $request->input('email'))) {
            $request->merge(['email' => Str::lower($email)]);
        }
    }

    protected function perPage(Request $request): int
    {
        $valid = $request->validate(['per_page' => ['integer', 'between:1,100'], 'page' => ['integer', 'min:1']]);

        return (int) ($valid['per_page'] ?? 15);
    }

    /**
     * The period of the request, by default the last 30 days.
     *
     * @return array{Carbon, Carbon}
     */
    protected function period(Request $request): array
    {
        $dates = $request->validate([
            'date_from' => ['date_format:Y-m-d'],
            'date_to' => ['date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        $to = isset($dates['date_to']) ? Carbon::parse($dates['date_to']) : Carbon::today();

        return [isset($dates['date_from']) ? Carbon::parse($dates['date_from']) : $to->copy()->subDays(29), $to];
    }

    /**
     * The employee of the request; without an id the user's own record.
     */
    protected function employeeFor(Request $request): Employee
    {
        $id = $request->validate(['employee_id' => ['integer', $this->ours($request, 'employees')]])['employee_id'] ?? null;
        $employee = $id === null ? $request->user()->employee : Employee::find($id);
        abort_if($employee === null, 422, 'Name an employee: your account does not belong to one.');

        return $employee;
    }
}
