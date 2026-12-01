<?php

namespace Jeroenpeters1986\MatomoWidget\Widgets;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Statamic\Widgets\Widget;

class MatomoWidget extends Widget
{
    public function component()
    {
        $config = config('statamic.matomo_widget', []);
        $widgetConfig = $config['widget'] ?? [];

        $url = rtrim((string) ($config['url'] ?? ''), '/');
        $siteId = (int) $this->config('site_id', $config['site_id'] ?? 1);
        $token = trim((string) ($config['token'] ?? ''));
        $cacheMinutes = max(0, (int) ($config['cache_minutes'] ?? 5));

        $title = (string) $this->config('title', $widgetConfig['title'] ?? 'Matomo Statistics');
        $days = max(1, (int) $this->config('days', $widgetConfig['days'] ?? 30));
        $metrics = array_values(array_filter(
            (array) $this->config('metrics', $widgetConfig['metrics'] ?? ['nb_visits', 'nb_actions']),
            static fn ($metric) => is_string($metric) && $metric !== ''
        ));
        $chartType = $this->config('chart_type', $widgetConfig['chart_type'] ?? 'line');
        $chartType = in_array($chartType, ['line', 'bar'], true) ? $chartType : 'line';
        $chartHeight = max(120, (int) $this->config('chart_height', $widgetConfig['chart_height'] ?? 300));

        $baseProps = [
            'title' => $title,
            'metrics' => $metrics ?: ['nb_visits', 'nb_actions'],
            'chartType' => $chartType,
            'chartHeight' => $chartHeight,
        ];

        if (! $this->isConfigured($url, $token, $siteId)) {
            return $this->renderVueComponent('MatomoWidget', array_merge($baseProps, [
                'configured' => false,
                'dashboardUrl' => null,
                'stats' => [],
                'error' => null,
            ]));
        }

        $dashboardUrl = "{$url}/index.php?idSite={$siteId}";

        try {
            $cacheKey = 'matomo_widget_data_'.md5("{$url}|{$siteId}|{$days}");

            $stats = $cacheMinutes > 0
                ? Cache::remember($cacheKey, now()->addMinutes($cacheMinutes), fn () => $this->fetchMatomoData($url, $siteId, $token, $days))
                : $this->fetchMatomoData($url, $siteId, $token, $days);

            return $this->renderVueComponent('MatomoWidget', array_merge($baseProps, [
                'configured' => true,
                'dashboardUrl' => $dashboardUrl,
                'stats' => $stats,
                'error' => null,
            ]));
        } catch (\RuntimeException $e) {
            Log::warning('Matomo widget failed to load statistics.', [
                'site_id' => $siteId,
                'message' => $e->getMessage(),
            ]);

            return $this->renderVueComponent('MatomoWidget', array_merge($baseProps, [
                'configured' => true,
                'dashboardUrl' => $dashboardUrl,
                'stats' => [],
                'error' => $e->getMessage(),
            ]));
        } catch (\Throwable $e) {
            Log::warning('Matomo widget encountered an unexpected error.', [
                'site_id' => $siteId,
                'exception' => $e::class,
            ]);

            return $this->renderVueComponent('MatomoWidget', array_merge($baseProps, [
                'configured' => true,
                'dashboardUrl' => $dashboardUrl,
                'stats' => [],
                'error' => 'Unable to load Matomo statistics.',
            ]));
        }
    }

    private function renderVueComponent(string $name, array $props): Arrayable
    {
        if (class_exists(\Statamic\Support\VueComponent::class)) {
            return \Statamic\Support\VueComponent::render($name, $props);
        }

        return \Statamic\Widgets\VueComponent::render($name, $props);
    }

    private function isConfigured(string $url, string $token, int $siteId): bool
    {
        if ($url === '' || $token === '' || $siteId < 1) {
            return false;
        }

        $parsed = parse_url($url);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || $host === 'analytics.example.com') {
            return false;
        }

        return true;
    }

    private function fetchMatomoData(string $url, int $siteId, string $token, int $days): array
    {
        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->get("{$url}/index.php", [
                    'module' => 'API',
                    'method' => 'VisitsSummary.get',
                    'idSite' => $siteId,
                    'period' => 'day',
                    'date' => "last{$days}",
                    'format' => 'JSON',
                    'token_auth' => $token,
                ]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new \RuntimeException('Could not connect to the Matomo server.');
        }

        if ($response->failed()) {
            throw new \RuntimeException("Matomo API request failed with HTTP {$response->status()}.");
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new \RuntimeException('Matomo API returned an unexpected response.');
        }

        if (($data['result'] ?? null) === 'error') {
            throw new \RuntimeException('Matomo API returned an error response. Verify your site ID and API token.');
        }

        return $data;
    }
}