<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client of the Python service. All answers keep the order of the request.
 */
class MlService
{
    /**
     * @param  list<array<string, mixed>>  $employees
     * @return list<array{risk_score: float, risk_level: string, factors: array<string, float>}>
     */
    public function turnover(array $employees): array
    {
        return $this->post('/predict/turnover', ['employees' => $employees])['predictions'];
    }

    /**
     * @param  list<array<string, mixed>>  $records
     * @return list<array{is_anomaly: bool, score: float}>
     */
    public function anomalies(array $records): array
    {
        return $this->post('/analyze/anomalies', ['records' => $records])['results'];
    }

    /**
     * @param  list<int>  $monthlyDays
     * @return array{predicted_days: float, confidence: float}
     */
    public function leave(array $monthlyDays): array
    {
        return $this->post('/predict/leave', ['monthly_leave_days' => $monthlyDays]);
    }

    /**
     * @return array{metric: ?string, by_department: bool, date_from: ?string, date_to: ?string}
     */
    public function interpret(string $question): array
    {
        return $this->post('/chat/interpret', ['question' => $question, 'today' => today()->toDateString()]);
    }

    /**
     * @return array{answer: string, sources: list<string>}
     */
    public function policy(string $question): array
    {
        return $this->post('/chat/policy', ['question' => $question]);
    }

    private function post(string $path, array $body): array
    {
        try {
            $response = Http::baseUrl(config('hr.ml.url'))
                ->timeout(config('hr.ml.timeout'))
                ->connectTimeout(3)
                ->withHeaders(array_filter(['X-API-Key' => config('hr.ml.key')]))
                ->acceptJson()
                ->post($path, $body);
        } catch (ConnectionException $e) {
            Log::error('ML service cannot be reached', ['path' => $path, 'error' => $e->getMessage()]);
            throw new MlServiceUnavailable('The analysis service cannot be reached.');
        }
        if ($response->failed() || ! is_array($response->json())) {
            Log::error('ML service refused a request', ['path' => $path, 'status' => $response->status(), 'body' => $response->body()]);
            throw new MlServiceUnavailable('The analysis service could not process this.');
        }

        return $response->json();
    }
}
