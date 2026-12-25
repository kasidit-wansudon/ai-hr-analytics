<?php

namespace App\Services;

use App\Models\Report;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ReportGenerator
{
    public const TYPES = ['attendance', 'leave', 'turnover', 'department', 'comprehensive'];

    public function generate(string $type, Carbon $from, Carbon $to, int $tenantId, ?string $title = null, ?User $user = null): Report
    {
        $title ??= ucfirst($type).' report';
        $path = "reports/$tenantId/".Str::uuid().'.pdf';
        $pdf = Pdf::loadView('report', [
            'title' => $title,
            'from' => $from,
            'to' => $to,
            'sections' => $this->sections($type, new Metrics($tenantId), $from, $to),
        ])->setPaper('a4');
        throw_unless(Storage::disk('local')->put($path, $pdf->output()), 'The file of the report could not be saved.');

        return Report::create([
            'title' => $title, 'type' => $type, 'date_from' => $from, 'date_to' => $to,
            'file_path' => $path, 'generated_by' => $user?->id, 'tenant_id' => $tenantId,
        ]);
    }

    /**
     * @return array<string, array<string, string>> heading => rows of label and value
     */
    public function sections(string $type, Metrics $metrics, Carbon $from, Carbon $to): array
    {
        $total = fn (string ...$names) => collect($names)->mapWithKeys(
            fn ($m) => [Metrics::NAMES[$m] => self::show($m, $metrics->value($m, $from, $to))])->all();
        $perDepartment = fn (string $m) => array_map(fn ($v) => self::show($m, $v), $metrics->byDepartment($m, $from, $to));
        $sections = [
            'attendance' => fn () => [
                'Attendance' => $total('attendance_rate', 'late_days', 'absent_days'),
                'Attendance rate by department' => $perDepartment('attendance_rate'),
            ],
            'leave' => fn () => [
                'Leave' => $total('leave_days', 'pending_leaves'),
                'Leave days by type' => collect($metrics->leaveByType($from, $to))->mapWithKeys(fn ($v, $k) => [ucfirst($k) => (string) $v])->all(),
                'Leave days by department' => $perDepartment('leave_days'),
            ],
            'turnover' => fn () => [
                'Turnover' => $total('leavers', 'headcount'),
                'Employees who left, by department' => $perDepartment('leavers'),
            ],
            'department' => fn () => ['Employees by department' => $perDepartment('headcount')],
        ];

        return $type === 'comprehensive'
            ? array_merge(...array_values(array_map(fn ($make) => $make(), $sections)))
            : $sections[$type]();
    }

    public static function show(string $metric, int|float|null $value): string
    {
        return $value === null ? 'no data' : $value.($metric === 'attendance_rate' ? '%' : '');
    }
}
