<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LogEntry;
use Tests\TestCase;

class HolidayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-04 12:00'); // a Wednesday
    }

    private function ask(string $from, string $to)
    {
        return $this->postJson('/api/leaves', ['type' => 'annual', 'start_date' => $from, 'end_date' => $to, 'reason' => 'x']);
    }

    public function test_holidays_of_the_own_company_do_not_count(): void
    {
        $worker = $this->user('employee');
        $this->employee(user: $worker);
        $add = fn (int $tenant, string $date) => $this->as($this->user('admin', $tenant))->postJson('/api/holidays', ['date' => $date, 'name' => 'Founding day']);
        $add(1, '2026-03-11')->assertCreated()->assertJsonPath('data.date', '2026-03-11')->assertJsonPath('recounted', 0);
        $add(1, '2026-03-14')->assertCreated(); // a Saturday, which does not count anyway
        $add(2, '2026-03-12')->assertCreated();
        $this->as($worker);
        $this->ask('2026-03-09', '2026-03-15')->assertCreated()->assertJsonPath('data.days', 4);
        Leave::query()->delete();
        $this->ask('2026-03-11', '2026-03-11')->assertUnprocessable();
        $this->ask('2026-03-12', '2026-03-12')->assertCreated()->assertJsonPath('data.days', 1);
    }

    public function test_requests_are_counted_again(): void
    {
        $leave = fn (int $tenant, string $status, string $from, string $to, int $days) => $this->employee($this->department(tenant: $tenant))
            ->leaves()->create(['type' => 'annual', 'start_date' => $from, 'end_date' => $to, 'days' => $days, 'reason' => 'x', 'status' => $status, 'tenant_id' => $tenant]);
        $open = $leave(1, 'pending', '2026-03-09', '2026-03-13', 5);
        $approved = $leave(1, 'approved', '2026-03-11', '2026-03-11', 1);
        $rejected = $leave(1, 'rejected', '2026-03-09', '2026-03-13', 5);
        $before = $leave(1, 'approved', '2026-03-09', '2026-03-10', 2);
        $foreign = $leave(2, 'approved', '2026-03-09', '2026-03-13', 5);
        $days = fn () => array_map(fn (Leave $l) => Leave::withoutGlobalScopes()->find($l->id)->days, [$open, $approved, $rejected, $before, $foreign]);
        $this->as($this->user());
        $id = $this->postJson('/api/holidays', ['date' => '2026-03-11', 'name' => 'Founding day'])->assertCreated()->assertJsonPath('recounted', 2)->json('data.id');
        $this->assertSame([4, 0, 5, 2, 5], $days());
        $this->deleteJson("/api/holidays/$id")->assertOk()->assertJsonPath('recounted', 2);
        $this->assertSame([5, 1, 5, 2, 5], $days());
        $this->assertSame(['holiday.added', 'holiday.removed'], LogEntry::orderBy('id')->pluck('action')->all());
    }

    public function test_who_reads_and_who_changes(): void
    {
        $ours = Holiday::create(['date' => '2026-03-11', 'name' => 'Ours', 'tenant_id' => 1]);
        Holiday::create(['date' => '2027-03-11', 'name' => 'Next year', 'tenant_id' => 1]);
        $theirs = Holiday::create(['date' => '2026-03-12', 'name' => 'Theirs', 'tenant_id' => 2]);
        $this->getJson('/api/holidays')->assertUnauthorized();
        foreach (['manager', 'employee'] as $role) {
            $this->as($this->user($role));
            $this->assertSame(['Ours'], $this->getJson('/api/holidays')->assertOk()->json('data.*.name'));
            $this->assertSame(['Next year'], $this->getJson('/api/holidays?year=2027')->json('data.*.name'));
            $this->postJson('/api/holidays', ['date' => '2026-05-05', 'name' => 'Mine'])->assertForbidden();
            $this->deleteJson("/api/holidays/{$ours->id}")->assertForbidden();
        }
        $this->as($this->user());
        $this->deleteJson("/api/holidays/{$theirs->id}")->assertNotFound();
        $this->postJson('/api/holidays', ['date' => '2026-03-11', 'name' => 'Twice'])->assertUnprocessable();
        $this->postJson('/api/holidays', ['date' => '2026-03-12', 'name' => 'As in the other company'])->assertCreated();
        $this->postJson('/api/holidays', ['date' => 'tomorrow', 'name' => 'x'])->assertUnprocessable();
        $this->assertSame(4, Holiday::withoutGlobalScopes()->count());
    }
}
