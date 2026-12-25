<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\LogEntry;
use App\Services\Absences;
use App\Services\WorkingDays;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HolidayController extends Controller
{
    /**
     * For everybody: they explain the number of days of a leave request.
     */
    public function index(Request $request): JsonResponse
    {
        $year = (int) ($request->validate(['year' => ['integer', 'between:2000,2100']])['year'] ?? now()->year);
        $holidays = Holiday::whereBetween('date', ["$year-01-01", "$year-12-31"])->orderBy('date')->get();

        return response()->json(['data' => $holidays->map($this->show(...))]);
    }

    public function store(Request $request): JsonResponse
    {
        $check = fn () => $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2101-01-01', Rule::unique('holidays')->where('tenant_id', $request->user()->tenant_id)],
            'name' => ['required', 'string', 'max:100'],
        ], ['date.unique' => 'There is a holiday on this day already.']);
        [$holiday, $recounted] = $this->saveOnce($check, fn (array $data) => WorkingDays::inTurn($request->user()->tenant_id, function () use ($data, $request) {
            $holiday = Holiday::create($data);
            Attendance::where('date', $data['date'])->where('status', 'absent')->delete();

            return [$holiday, $this->recount($request, $holiday, 'holiday.added')];
        }));

        return response()->json(['data' => $this->show($holiday), 'recounted' => $recounted], 201);
    }

    public function destroy(Request $request, Holiday $holiday): JsonResponse
    {
        $recounted = WorkingDays::inTurn($holiday->tenant_id, function () use ($request, $holiday) {
            $holiday->delete();
            if ($holiday->date->isBefore(today())) { // adding it took the absences away
                Absences::record($holiday->tenant_id, $holiday->date);
            }

            return $this->recount($request, $holiday, 'holiday.removed');
        });

        return response()->json(['recounted' => $recounted]);
    }

    private function recount(Request $request, Holiday $holiday, string $action): int
    {
        $recounted = WorkingDays::recount($holiday->tenant_id, $holiday->date);
        LogEntry::add($request->user(), $action, $holiday, ['date' => $holiday->date->toDateString(), 'recounted' => $recounted]);

        return $recounted;
    }

    private function show(Holiday $holiday): array
    {
        return ['id' => $holiday->id, 'date' => $holiday->date->toDateString(), 'name' => $holiday->name];
    }
}
