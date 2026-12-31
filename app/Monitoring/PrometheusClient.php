<?php

namespace App\Monitoring;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class PrometheusClient
{
    private string $endpoint;

    public function __construct()
    {
        $url = config('monitoring.endpoint');
        abort_unless(is_string($url) && in_array($url, config('monitoring.approved_endpoints'), true)
            && preg_match('~^https?://127\.0\.0\.1:[1-9][0-9]{0,4}$~D', $url)
            && parse_url($url, PHP_URL_PORT) !== false, 503, 'Unapproved monitoring endpoint.');
        $this->endpoint = $url;
    }

    public function matrix(string $query, array $window = []): ?array
    {
        $data = $this->request($window ? 'query_range' : 'query', ['query' => $query] + $window);
        if (($data['resultType'] ?? null) !== 'matrix') {
            return null;
        }

        return $this->listOfRows($data['result'] ?? null);
    }

    public function alerts(): ?array
    {
        return $this->listOfRows($this->request('alerts', [])['alerts'] ?? null);
    }

    private function listOfRows(mixed $rows): ?array
    {
        return is_array($rows) && array_is_list($rows) && ! array_filter($rows, fn ($row) => ! is_array($row))
            ? $rows : null;
    }

    private function request(string $path, array $parameters): ?array
    {
        $url = $this->endpoint.'/api/v1/'.$path;
        $key = 'infrawatch:'.hash('sha256', $url.serialize($parameters));

        return Cache::remember($key, 10, function () use ($url, $parameters) {
            $timeout = max(1, min(10, config('monitoring.timeout')));
            try {
                $response = Http::acceptJson()->withoutRedirecting()
                    ->withOptions(['proxy' => '', 'curl' => [CURLOPT_PROXY => '']])
                    ->connectTimeout(max(1, min($timeout, config('monitoring.connect_timeout'))))
                    ->timeout($timeout)->get($url, $parameters);
            } catch (ConnectionException) {
                return null;
            }
            if (! $response->ok()) {
                return null;
            }
            $body = $response->json();
            if (($body['status'] ?? null) !== 'success' || ! empty($body['warnings']) || ! is_array($body['data'] ?? null)) {
                return null;
            }

            return $body['data'];
        });
    }
}
