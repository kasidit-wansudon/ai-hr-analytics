<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use App\Services\Metrics;
use App\Services\ReportGenerator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportAndChatTest extends TestCase
{
    private function interpretation(array $found): void
    {
        Http::fake(['*/chat/interpret' => Http::response($found + ['by_department' => false, 'date_from' => null, 'date_to' => null, 'method' => 'rules'])]);
    }

    private function fillTheDiskOfCompanyOne(): void
    {
        $disk = Storage::fake('local');
        Storage::set('local', new class($disk->getDriver(), $disk->getAdapter(), $disk->getConfig()) extends FilesystemAdapter
        {
            public function put($path, $contents, $options = [])
            {
                return ! str_starts_with($path, 'reports/1/') && parent::put($path, $contents, $options);
            }
        });
    }

    public function test_report_is_a_pdf_for_the_own_company(): void
    {
        Storage::fake('local');
        $this->employee($this->department('R&D <script>'));
        $admin = $this->user();
        foreach (ReportGenerator::TYPES as $type) {
            $id = $this->as($admin)->postJson('/api/reports', ['type' => $type, 'title' => 'März / "2026"', 'date_from' => '2026-03-01', 'date_to' => '2026-03-31'])->assertCreated()->json('data.id');
            $download = $this->get("/api/reports/$id/download")->assertOk()->assertDownload('marz-2026.pdf');
            $this->assertStringStartsWith('%PDF-', $download->streamedContent());
        }
        $this->assertCount(5, $this->getJson('/api/reports')->json('data'));
        $this->as($this->user('admin', 2))->getJson("/api/reports/$id/download")->assertNotFound();
        $this->as($this->user('manager'))->getJson('/api/reports')->assertForbidden();
        $this->as($admin)->postJson('/api/reports', ['type' => 'performance'])->assertUnprocessable();
    }

    public function test_thai_letters_have_a_font(): void
    {
        Storage::fake('local');
        $this->employee($this->department('Sales'));
        $this->as($this->user());
        $file = fn () => $this->get('/api/reports/'.$this->postJson('/api/reports', ['type' => 'department'])->json('data.id').'/download')->streamedContent();
        $this->assertStringNotContainsString('Sarabun', $file());
        $this->employee($this->department('ฝ่ายขาย'));
        $this->assertStringContainsString('Sarabun-Regular', $file());
    }

    public function test_every_section_has_content(): void
    {
        $employee = $this->employee();
        $employee->attendances()->create(['date' => '2026-03-02', 'status' => 'late', 'tenant_id' => 1]);
        $employee->leaves()->create(['type' => 'sick', 'start_date' => '2026-03-03', 'end_date' => '2026-03-04', 'days' => 2, 'reason' => 'x', 'status' => 'approved', 'tenant_id' => 1]);
        $this->employee($this->department('Sales'), data: ['status' => 'resigned', 'resign_date' => '2026-03-15']);
        $this->employee($this->department(tenant: 2));
        $sections = app(ReportGenerator::class)->sections('comprehensive', new Metrics(1), Carbon::parse('2026-03-01'), Carbon::parse('2026-03-31'));
        $this->assertSame([
            'Attendance' => ['Attendance rate' => '100%', 'Late arrivals' => '1', 'Absent days' => '0'],
            'Attendance rate by department' => ['Engineering' => '100%'],
            'Leave' => ['Approved leave days' => '2', 'Open leave requests' => '0'],
            'Leave days by type' => ['Sick' => '2'],
            'Leave days by department' => ['Engineering' => '2'],
            'Turnover' => ['Employees who left' => '1', 'Employees' => '1'],
            'Employees who left, by department' => ['Sales' => '1'],
            'Employees by department' => ['Engineering' => '1'],
        ], $sections);
    }

    public function test_a_report_counts_the_same_as_the_pages(): void
    {
        foreach ([1, 2] as $n) {
            $employee = $this->employee();
            foreach (['present', 'late', 'absent'] as $i => $status) {
                $employee->attendances()->create(['date' => '2026-03-1'.$i, 'status' => $status, 'tenant_id' => 1]);
            }
            foreach (['approved', 'pending'] as $i => $status) {
                $employee->leaves()->create(['type' => 'sick', 'start_date' => '2026-03-0'.($i + 3), 'end_date' => '2026-03-0'.($i + 3), 'days' => 1, 'reason' => 'x', 'status' => $status, 'tenant_id' => 1]);
            }
        }
        $employee->delete();
        $period = [Carbon::parse('2026-03-01'), Carbon::parse('2026-03-31')];
        foreach (array_combine(array_keys(Metrics::NAMES), [1, 0, 66.7, 1, 1, 1, 1]) as $metric => $value) {
            $this->assertSame([$value, $value], [(new Metrics(1))->value($metric, ...$period), Metrics::for($this->user())->value($metric, ...$period)], $metric);
        }
    }

    public function test_scheduled_commands_run_for_every_company(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-03-31 03:00');
        foreach ([1, 2] as $tenant) {
            $this->user('admin', $tenant);
            $this->employee($this->department(tenant: $tenant))->attendances()
                ->create(['date' => '2026-03-30', 'check_in' => '2026-03-30 03:00', 'check_out' => '2026-03-30 23:00', 'hours_worked' => 20, 'tenant_id' => $tenant]);
        }
        $this->artisan('reports:monthly')->assertSuccessful();
        $this->assertSame(['2026-02-01', '2026-02-28'], [Report::first()->date_from->toDateString(), Report::first()->date_to->toDateString()]);
        $this->assertSame([1, 2], Report::orderBy('id')->pluck('tenant_id')->all());

        config(['hr.dingtalk' => ['webhook_url' => 'https://robot.example.com/send?access_token=t', 'secret' => 's']]);
        Http::fake(['*/analyze/anomalies' => Http::response(['results' => [['is_anomaly' => true, 'score' => -1]]]), 'robot.example.com/*' => Http::response(['errcode' => 0])]);
        $this->artisan('attendance:detect-anomalies')->assertSuccessful();
        $sent = Http::recorded(fn ($r) => str_starts_with($r->url(), 'https://robot.example.com/send?access_token=t&timestamp='));
        $this->assertCount(2, $sent);
        $this->assertStringNotContainsString('First', $sent->first()[0]->body(), 'names do not belong in a chat group');
    }

    public function test_the_failure_of_one_company_does_not_stop_the_others(): void
    {
        $days = [];
        foreach ([1, 2] as $tenant) {
            $this->user('admin', $tenant);
            $days[$tenant] = $this->employee($this->department(tenant: $tenant))->attendances()
                ->create(['date' => now()->subDay(), 'check_in' => now()->subDay(), 'check_out' => now(), 'hours_worked' => 20, 'tenant_id' => $tenant]);
        }
        Http::fake(['*/analyze/anomalies' => fn ($r) => $r['records'][0]['employee_id'] === $days[1]->employee_id
            ? Http::response([], 422) : Http::response(['results' => [['is_anomaly' => true, 'score' => -1]]])]);
        $this->artisan('attendance:detect-anomalies')->expectsOutput('Company 1: The analysis service could not process this.')
            ->expectsOutput('Company 2: 1 unusual days')->assertFailed();
        $this->assertSame([false, true], [$days[1]->refresh()->is_anomaly, $days[2]->refresh()->is_anomaly]);

        $this->fillTheDiskOfCompanyOne();
        $this->artisan('reports:monthly')->assertFailed();
        $this->assertSame([2], Report::pluck('tenant_id')->all());
    }

    public function test_a_report_without_a_file_is_not_made(): void
    {
        $this->fillTheDiskOfCompanyOne();
        $this->as($this->user())->postJson('/api/reports', ['type' => 'department'])->assertServerError();
        $this->assertSame(0, Report::count());
    }

    public function test_chat_counts_only_what_the_user_may_see(): void
    {
        $worker = $this->user('employee');
        $this->employee(user: $worker);
        $this->employee($this->department('Sales'));
        $this->interpretation(['metric' => 'headcount', 'by_department' => true]);
        $this->as($this->user())->postJson('/api/chat/data', ['question' => 'employees by department?'])->assertOk()
            ->assertJsonPath('data.answer', "Employees, now: 2\nEngineering: 1\nSales: 1");
        $this->as($worker)->postJson('/api/chat/data', ['question' => 'employees by department?'])
            ->assertJsonPath('data.answer', "Employees, now: 1\nEngineering: 1")->assertJsonPath('data.sources', ['Records of yourself']);
    }

    public function test_chat_uses_the_period_and_admits_what_it_cannot(): void
    {
        $this->employee(data: ['status' => 'resigned', 'resign_date' => '2026-02-10']);
        $this->interpretation(['metric' => 'leavers', 'date_from' => '2026-01-01', 'date_to' => '2026-03-31']);
        $this->as($this->user())->postJson('/api/chat/data', ['question' => 'Who left in Q1?'])
            ->assertJsonPath('data.answer', 'Employees who left, 2026-01-01 to 2026-03-31: 1');
        $this->travelTo('2026-03-01 12:00');
        Http::swap(new Factory);
        $this->interpretation(['metric' => 'leavers']);
        $this->postJson('/api/chat/data', ['question' => 'Who left before Easter?'])
            ->assertJsonPath('data.answer', 'Employees who left, 2026-01-31 to 2026-03-01 (the last 30 days, because I found no period in the question): 1');
        Http::swap(new Factory);
        $this->interpretation(['metric' => null]);
        $this->assertStringContainsString('Please ask for one of these', $this->postJson('/api/chat/data', ['question' => 'weather?'])->json('data.answer'));
    }

    public function test_chat_history_belongs_to_one_user(): void
    {
        Http::fake(['*/chat/policy' => Http::response(['answer' => '12 days', 'sources' => ['Leave Policy: Sick Leave'], 'method' => 'search'])]);
        $this->as($this->user())->postJson('/api/chat/policy', ['question' => 'sick days?'])->assertJsonPath('data.answer', '12 days');
        $this->getJson('/api/chat/history')->assertJsonPath('data.0.question', 'sick days?')->assertJsonCount(1, 'data');
        $this->as($this->user())->getJson('/api/chat/history')->assertJsonCount(0, 'data');
    }

    public function test_demo_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        Http::fake(['*' => fn ($r) => Http::response(['predictions' => array_map(fn () => ['risk_score' => 0.1, 'risk_level' => 'low', 'factors' => []], $r['employees'])])]);
        $this->as(User::where('role', 'admin')->sole())->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.headcount', 18)->assertJsonPath('data.risk_levels', ['low' => 18, 'medium' => 0, 'high' => 0])
            ->assertJsonPath('data.departments.Engineering', 7);
        $this->app['env'] = 'production';
        $this->expectExceptionMessage('not for production');
        app(DatabaseSeeder::class)->run();
    }
}
