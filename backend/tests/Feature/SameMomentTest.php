<?php

namespace Tests\Feature;

use App\Models\LogEntry;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Request;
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
     * Asks six times at once for an account with the same address.
     *
     * @return array<int, array{status: int, body: array}> the refused requests last
     */
    private function askTogether(array $data = []): array
    {
        $token = $this->user()->createToken('web', expiresAt: now()->addDay())->plainTextToken;
        $meeting = storage_path('framework/testing/'.uniqid('same-moment-'));
        File::ensureDirectoryExists($meeting);
        $requests = 6;
        $tasks = [];
        foreach (range(1, $requests) as $n) {
            $tasks[] = static function () use ($token, $meeting, $requests, $data, $n) {
                // Nobody saves before everybody has seen that the address is free.
                DB::listen(function (QueryExecuted $query) use ($meeting, $requests, $n) {
                    if (str_contains($query->sql, 'count(*)') && in_array('new@example.com', $query->bindings, true) && ! file_exists("$meeting/$n")) {
                        touch("$meeting/$n");
                        for ($i = 0; $i < 1000 && count(glob("$meeting/*")) < $requests; $i++) {
                            usleep(10_000);
                        }
                    }
                });
                $request = Request::create('/api/users', 'POST', $data + ['name' => "New $n", 'email' => 'new@example.com', 'role' => 'employee'], server: [
                    'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer $token",
                ]);
                $response = app(Kernel::class)->handle($request);

                return ['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true)];
            };
        }
        try {
            $answers = Concurrency::driver('process')->run($tasks);
            $this->assertCount($requests, File::files($meeting));
        } finally {
            File::deleteDirectory($meeting);
        }

        return collect($answers)->sortBy('status')->values()->all();
    }

    public function test_one_address_asked_for_by_many_requests_makes_one_account(): void
    {
        $answers = $this->askTogether();
        $this->assertSame([201, 422, 422, 422, 422, 422], array_column($answers, 'status'));
        foreach (array_slice($answers, 1) as $answer) {
            $this->assertSame(['email' => ['The email has already been taken.']], $answer['body']['errors']);
        }
        $this->assertSame(1, User::where('email', 'new@example.com')->count());
        $this->assertSame(1, LogEntry::where('action', 'account.created')->count());
    }

    public function test_many_requests_that_are_all_refused_do_not_block_each_other(): void
    {
        $left = $this->employee(data: ['status' => 'resigned', 'resign_date' => '2025-01-01']);
        $answers = $this->askTogether(['employee_id' => $left->id]);
        $this->assertSame(array_fill(0, 6, 422), array_column($answers, 'status'));
        $this->assertSame(['This employee has an account already or has left the company.'], array_values(array_unique(array_column(array_column($answers, 'body'), 'message'))));
        $this->assertSame(0, User::where('email', 'new@example.com')->count());
    }
}
