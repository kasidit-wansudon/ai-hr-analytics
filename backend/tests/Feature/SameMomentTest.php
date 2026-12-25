<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LogEntry;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Requests that really run side by side, each in its own process. They need a
 * database server; SQLite in memory belongs to one process only.
 */
class SameMomentTest extends TestCase
{
    /** The other processes have to see the data, so no transaction around the test. */
    protected $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('Needs a database server, for example MySQL.');
        }
    }

    protected function tearDown(): void
    {
        // What this test saved is still there: the next one starts with new tables.
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    /**
     * Sends requests at once. All of them ask the database about one of the values.
     *
     * @param  string|list<string>  $value
     * @param  list<array{string, string, array}>  $requests  method, address and data
     * @return array<int, array{status: int, body: array}> the refused requests last
     */
    private function askTogether(string|array $value, array $requests): array
    {
        $token = $this->user()->createToken('web', expiresAt: now()->addDay())->plainTextToken;
        // One closure in a line: the package that sends them to the processes cannot tell more apart.
        $tasks = [];
        foreach ($requests as [$method, $url, $data]) {
            $tasks[] = static function () use ($method, $url, $data, $token) {
                $response = app(Kernel::class)->handle(Request::create($url, $method, $data, server: [
                    'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer $token",
                ]));

                return ['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true)];
            };
        }

        return collect($this->together($value, $tasks))->sortBy('status')->values()->all();
    }

    /**
     * Runs every task in a process of its own. Nobody saves before everybody
     * has seen that the value is free.
     *
     * @param  string|list<string>  $value
     */
    private function together(string|array $value, array $tasks): array
    {
        $meeting = storage_path('framework/testing/'.uniqid('same-moment-'));
        File::ensureDirectoryExists($meeting);
        $all = count($tasks);
        foreach ($tasks as $n => $task) {
            $tasks[$n] = static function () use ($task, $meeting, $all, $value, $n) {
                DB::listen(function (QueryExecuted $query) use ($meeting, $all, $value, $n) {
                    if (str_contains($query->sql, 'count(*)') && array_intersect((array) $value, $query->bindings) && ! file_exists("$meeting/$n")) {
                        touch("$meeting/$n");
                        for ($i = 0; $i < 1000 && count(glob("$meeting/*")) < $all; $i++) {
                            usleep(10_000);
                        }
                        time_sleep_until(ceil(10 * microtime(true)) / 10); // all go on at the same tenth of a second
                    }
                });

                return $task();
            };
        }
        try {
            $answers = Concurrency::driver('process')->run($tasks);
            $this->assertCount($all, File::files($meeting));
        } finally {
            File::deleteDirectory($meeting);
        }

        return $answers;
    }

    /** The other processes have the real clock, and leave cannot begin in the past. */
    private function monday(int $week, int $days = 0): string
    {
        return Carbon::parse('next monday')->addWeeks($week)->addDays($days)->toDateString();
    }

    /** Six requests for a new account with the same address. */
    private function askForAccounts(array $data = []): array
    {
        return $this->askTogether('new@example.com', array_map(
            fn (int $n) => ['POST', '/api/users', $data + ['name' => "New $n", 'email' => 'new@example.com', 'role' => 'employee']], range(1, 6)));
    }

    /** One is saved, all others get the usual answer. */
    private function assertOneWins(int $status, string $field, string $message, array $answers): void
    {
        $this->assertSame([$status, ...array_fill(1, count($answers) - 1, 422)], array_column($answers, 'status'), json_encode($answers));
        foreach (array_slice($answers, 1) as $answer) {
            $this->assertSame([$field => [$message]], $answer['body']['errors']);
        }
    }

    public function test_one_address_asked_for_by_many_requests_makes_one_account(): void
    {
        $this->assertOneWins(201, 'email', 'The email has already been taken.', $this->askForAccounts());
        $this->assertSame(1, User::where('email', 'new@example.com')->count());
        $this->assertSame(1, LogEntry::where('action', 'account.created')->count());
    }

    public function test_many_requests_that_are_all_refused_do_not_block_each_other(): void
    {
        $left = $this->employee(data: ['status' => 'resigned', 'resign_date' => '2025-01-01']);
        $answers = $this->askForAccounts(['employee_id' => $left->id]);
        $this->assertSame(array_fill(0, 6, 422), array_column($answers, 'status'));
        $this->assertSame(['This employee has an account already or has left the company.'], array_values(array_unique(array_column(array_column($answers, 'body'), 'message'))));
        $this->assertSame(0, User::where('email', 'new@example.com')->count());
    }

    public function test_one_address_for_changed_and_new_accounts(): void
    {
        $requests = [];
        foreach (range(1, 6) as $n) {
            $requests[] = $n % 2
                ? ['PATCH', '/api/users/'.$this->user('employee')->id, ['name' => "Changed $n", 'email' => 'new@example.com']]
                : ['POST', '/api/users', ['name' => "New $n", 'email' => 'new@example.com', 'role' => 'employee']];
        }
        $answers = $this->askTogether('new@example.com', $requests);
        $this->assertOneWins($answers[0]['status'] === 200 ? 200 : 201, 'email', 'The email has already been taken.', $answers);
        $this->assertSame(1, User::where('email', 'new@example.com')->count());
        $this->assertSame(1, LogEntry::whereIn('action', ['account.created', 'account.email'])->count());
        $this->assertSame($answers[0]['status'] === 200 ? 1 : 0, User::where('name', 'like', 'Changed%')->count());
    }

    public function test_one_holiday_entered_by_many(): void
    {
        $this->employee()->leaves()->create(['type' => 'annual', 'start_date' => '2026-03-09', 'end_date' => '2026-03-13', 'days' => 5, 'reason' => 'x', 'status' => 'approved', 'tenant_id' => 1]);
        $answers = $this->askTogether('2026-03-11', array_map(fn (int $n) => ['POST', '/api/holidays', ['date' => '2026-03-11', 'name' => "Day $n"]], range(1, 6)));
        $this->assertOneWins(201, 'date', 'There is a holiday on this day already.', $answers);
        $this->assertSame([1, 1, 4], [Holiday::count(), LogEntry::count(), Leave::sole()->days]);
    }

    public function test_the_same_leave_asked_for_twice(): void
    {
        $id = (string) $this->employee()->id;
        foreach ([1, 2, 3] as $week) {
            $data = ['employee_id' => $id, 'type' => 'annual', 'start_date' => $this->monday($week), 'end_date' => $this->monday($week, 4), 'reason' => 'x'];
            $answers = $this->askTogether($id, array_fill(0, 6, ['POST', '/api/leaves', $data]));
            $this->assertSame([201, 422, 422, 422, 422, 422], array_column($answers, 'status'), json_encode($answers));
            $this->assertSame('There is a request for a part of this period already.', $answers[5]['body']['message']);
            $this->assertSame($week, Leave::count());
        }
    }

    public function test_leave_and_a_holiday_inside_of_it(): void
    {
        foreach ([1, 2, 3] as $week) {
            $holiday = $this->monday($week, 2);
            $requests = [['POST', '/api/holidays', ['date' => $holiday, 'name' => 'Founding day']]];
            $ids = [];
            foreach (range(1, 5) as $n) {
                $ids[] = $id = (string) $this->employee()->id;
                $requests[] = ['POST', '/api/leaves', ['employee_id' => $id, 'type' => 'annual', 'start_date' => $this->monday($week), 'end_date' => $this->monday($week, 4), 'reason' => 'x']];
            }
            $answers = $this->askTogether([$holiday, ...$ids], $requests);
            $this->assertSame(array_fill(0, 6, 201), array_column($answers, 'status'), json_encode($answers));
            $this->assertSame([4, 4, 4, 4, 4], Leave::where('start_date', $this->monday($week))->pluck('days')->all());
        }
    }

    public function test_one_code_for_new_and_changed_departments(): void
    {
        $requests = [['PUT', '/api/departments/'.$this->department()->id, ['code' => 'NEW']]];
        foreach (range(1, 5) as $n) {
            $requests[] = ['POST', '/api/departments', ['name' => "Department $n", 'code' => 'NEW']];
        }
        $answers = $this->askTogether('NEW', $requests);
        $this->assertOneWins($answers[0]['status'] === 200 ? 200 : 201, 'code', 'The code has already been taken.', $answers);
        $this->assertSame(1, Department::where('code', 'NEW')->count());
    }

    public function test_one_employee_entered_by_many(): void
    {
        $department = $this->department();
        $data = [
            'department_id' => $department->id, 'position_id' => $department->positions()->first()->id, 'employee_code' => 'NEW',
            'first_name' => 'Jane', 'last_name' => 'Doe', 'hire_date' => '2024-01-15', 'salary' => 1,
        ];
        $answers = $this->askTogether('NEW', array_map(fn (int $n) => ['POST', '/api/employees', $data + ['email' => "new$n@example.com"]], range(1, 6)));
        $this->assertOneWins(201, 'employee_code', 'The employee code has already been taken.', $answers);
        $this->assertSame([1, 1], [Employee::count(), LogEntry::count()]);
    }

    public function test_new_companies_never_share_a_number(): void
    {
        foreach ([false, true] as $others) { // also when the database is still empty
            if ($others) {
                $this->user('admin', 20);
            }
            $tasks = [];
            foreach (range(1, 6) as $n) {
                $email = $others ? "later$n@example.com" : "first$n@example.com";
                $tasks[] = static fn () => Artisan::call('company:create', ['name' => "Admin $n", 'email' => $email, '--no-interaction' => true]);
            }
            $this->assertSame(array_fill(0, 6, 0), Concurrency::driver('process')->run($tasks));
        }
        $this->assertSame([1, 2, 3, 4, 5, 6, 20, 21, 22, 23, 24, 25, 26], User::orderBy('tenant_id')->pluck('tenant_id')->all());
    }
}
