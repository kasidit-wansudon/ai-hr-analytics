<?php

namespace App\Http\Controllers;

use App\Http\Resources\ReportResource;
use App\Models\Report;
use App\Services\ReportGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return ReportResource::collection(Report::latest('id')->paginate($this->perPage($request)));
    }

    public function store(Request $request, ReportGenerator $generator): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', ReportGenerator::TYPES)],
            'title' => ['nullable', 'string', 'max:255'],
        ]);
        [$from, $to] = $this->period($request);
        $report = $generator->generate($data['type'], $from, $to, $request->user()->tenant_id, $data['title'] ?? null, $request->user());

        return ReportResource::make($report)->response()->setStatusCode(201);
    }

    public function download(Report $report): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($report->file_path), 404, 'The file of this report is gone.');

        return Storage::disk('local')->download($report->file_path, (Str::slug($report->title) ?: 'report').'.pdf');
    }
}
