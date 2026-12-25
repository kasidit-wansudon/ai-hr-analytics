<?php

namespace App\Http\Controllers;

use App\Services\Metrics;
use App\Services\MlService;
use App\Services\ReportGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The Python service only finds out which metric a question means. The number
 * is counted here, from the records this user may see.
 */
class ChatController extends Controller
{
    private const KEEP = 50;

    public function __construct(private MlService $ml) {}

    public function data(Request $request): JsonResponse
    {
        $question = $this->question($request);
        $found = $this->ml->interpret($question);
        $metric = $found['metric'] ?? null;
        if (! isset(Metrics::NAMES[$metric])) {
            return $this->reply($request, $question, 'I can count employees, people who left, attendance, late arrivals, absences and leave days, for a period or by department. Please ask for one of these.');
        }
        $to = isset($found['date_to']) ? Carbon::parse($found['date_to']) : Carbon::today();
        $from = isset($found['date_from']) ? Carbon::parse($found['date_from']) : $to->copy()->subDays(29);
        $metrics = Metrics::for($request->user());
        $period = Metrics::isCurrent($metric) ? 'now' : $from->toDateString().' to '.$to->toDateString();
        if (! Metrics::isCurrent($metric) && ! isset($found['date_from']) && ! isset($found['date_to'])) {
            $period .= ' (the last 30 days, because I found no period in the question)';
        }
        $answer = Metrics::NAMES[$metric].", $period: ".ReportGenerator::show($metric, $metrics->value($metric, $from, $to));
        if ($found['by_department']) {
            foreach ($metrics->byDepartment($metric, $from, $to) as $department => $value) {
                $answer .= "\n$department: ".ReportGenerator::show($metric, $value);
            }
        }

        return $this->reply($request, $question, $answer, ['Records of '.($request->user()->isAdmin() ? 'the company' : ($request->user()->isManager() ? 'your department' : 'yourself'))]);
    }

    public function policy(Request $request): JsonResponse
    {
        $question = $this->question($request);
        $found = $this->ml->policy($question);

        return $this->reply($request, $question, $found['answer'], $found['sources']);
    }

    public function history(Request $request): JsonResponse
    {
        return response()->json(['data' => Cache::get($this->key($request), [])]);
    }

    private function question(Request $request): string
    {
        return $request->validate(['question' => ['required', 'string', 'max:1000']])['question'];
    }

    /** @param  list<string>  $sources */
    private function reply(Request $request, string $question, string $answer, array $sources = []): JsonResponse
    {
        $entry = ['question' => $question, 'answer' => $answer, 'sources' => $sources, 'asked_at' => now()->toIso8601String()];
        $history = [...Cache::get($this->key($request), []), $entry];
        Cache::put($this->key($request), array_slice($history, -self::KEEP), now()->addDays(30));

        return response()->json(['data' => $entry]);
    }

    private function key(Request $request): string
    {
        return 'chat:'.$request->user()->id;
    }
}
