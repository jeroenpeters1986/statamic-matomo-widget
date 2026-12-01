<?php

namespace Jeroenpeters1986\MatomoWidget\Tests;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Jeroenpeters1986\MatomoWidget\Widgets\MatomoWidget;
use Statamic\Widgets\Loader;

class MatomoWidgetTest extends TestCase
{
    public function test_widget_is_registered_and_resolved_by_loader(): void
    {
        $widget = app(Loader::class)->load('matomo', ['width' => 50]);

        $this->assertInstanceOf(MatomoWidget::class, $widget);
        $this->assertSame(50, $widget->config('width'));
    }

    public function test_returns_unconfigured_state_without_http_requests(): void
    {
        Http::fake();

        config()->set('statamic.matomo_widget.url', '');
        config()->set('statamic.matomo_widget.token', '');

        $component = (new MatomoWidget)->component();

        $this->assertInstanceOf(Arrayable::class, $component);

        $payload = $component->toArray();

        $this->assertSame('MatomoWidget', $payload['name']);
        $this->assertFalse($payload['props']['configured']);
        $this->assertNull($payload['props']['dashboardUrl']);
        $this->assertNull($payload['props']['error']);
        $this->assertSame([], $payload['props']['stats']);
        Http::assertNothingSent();
    }

    public function test_treats_placeholder_example_domain_as_unconfigured(): void
    {
        Http::fake();

        config()->set('statamic.matomo_widget.url', 'https://analytics.example.com');
        config()->set('statamic.matomo_widget.token', 'secret-token');

        $payload = (new MatomoWidget)->component()->toArray();

        $this->assertFalse($payload['props']['configured']);
        Http::assertNothingSent();
    }

    public function test_fetches_and_caches_matomo_statistics_in_minutes(): void
    {
        Cache::flush();

        $sampleStats = [
            '2026-11-28' => ['nb_visits' => 12, 'nb_actions' => 45],
            '2026-11-29' => ['nb_visits' => 20, 'nb_actions' => 60],
        ];

        Http::fake([
            'https://matomo.test/index.php*' => Http::response($sampleStats, 200),
        ]);

        config()->set('statamic.matomo_widget.url', 'https://matomo.test/');
        config()->set('statamic.matomo_widget.site_id', 3);
        config()->set('statamic.matomo_widget.token', 'secret-token');
        config()->set('statamic.matomo_widget.cache_minutes', 5);

        $widget = new MatomoWidget;
        $widget->setConfig([
            'title' => 'Site Analytics',
            'chart_type' => 'bar',
            'chart_height' => 420,
            'metrics' => ['nb_visits', 'nb_uniq_visitors'],
            'days' => 14,
        ]);

        $firstPayload = $widget->component()->toArray();

        $this->assertTrue($firstPayload['props']['configured']);
        $this->assertSame('Site Analytics', $firstPayload['props']['title']);
        $this->assertSame('https://matomo.test/index.php?idSite=3', $firstPayload['props']['dashboardUrl']);
        $this->assertSame('bar', $firstPayload['props']['chartType']);
        $this->assertSame(420, $firstPayload['props']['chartHeight']);
        $this->assertSame(['nb_visits', 'nb_uniq_visitors'], $firstPayload['props']['metrics']);
        $this->assertSame($sampleStats, $firstPayload['props']['stats']);
        $this->assertNull($firstPayload['props']['error']);

        // Second call should hit cache rather than sending another HTTP request.
        $secondPayload = $widget->component()->toArray();
        $this->assertSame($sampleStats, $secondPayload['props']['stats']);

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://matomo.test/index.php')
                && $request['method'] === 'VisitsSummary.get'
                && (int) $request['idSite'] === 3
                && $request['date'] === 'last14'
                && $request['token_auth'] === 'secret-token';
        });
    }

    public function test_sanitizes_invalid_chart_type_and_height(): void
    {
        Http::fake([
            'https://matomo.test/index.php*' => Http::response(['2026-11-29' => ['nb_visits' => 5]], 200),
        ]);

        config()->set('statamic.matomo_widget.url', 'https://matomo.test');
        config()->set('statamic.matomo_widget.token', 'secret-token');
        config()->set('statamic.matomo_widget.cache_minutes', 0);

        $widget = new MatomoWidget;
        $widget->setConfig([
            'chart_type' => 'pie',
            'chart_height' => 20,
        ]);

        $payload = $widget->component()->toArray();

        $this->assertSame('line', $payload['props']['chartType']);
        $this->assertSame(120, $payload['props']['chartHeight']);
    }

    public function test_handles_http_error_without_exposing_response_body_or_token(): void
    {
        Cache::flush();

        Http::fake([
            'https://matomo.test/index.php*' => Http::response('Internal secret debug body secret-token', 500),
        ]);

        config()->set('statamic.matomo_widget.url', 'https://matomo.test');
        config()->set('statamic.matomo_widget.site_id', 1);
        config()->set('statamic.matomo_widget.token', 'secret-token');
        config()->set('statamic.matomo_widget.cache_minutes', 5);

        $payload = (new MatomoWidget)->component()->toArray();

        $this->assertTrue($payload['props']['configured']);
        $this->assertSame([], $payload['props']['stats']);
        $this->assertSame('Matomo API request failed with HTTP 500.', $payload['props']['error']);
        $this->assertStringNotContainsString('secret-token', $payload['props']['error']);
        $this->assertStringNotContainsString('Internal secret debug body', $payload['props']['error']);
    }

    public function test_handles_matomo_json_error_payload_and_does_not_cache_failures(): void
    {
        Cache::flush();

        Http::fakeSequence()
            ->push(['result' => 'error', 'message' => 'Unable to authenticate token_auth=secret-token'], 200)
            ->push(['2026-11-29' => ['nb_visits' => 7]], 200);

        config()->set('statamic.matomo_widget.url', 'https://matomo.test');
        config()->set('statamic.matomo_widget.site_id', 1);
        config()->set('statamic.matomo_widget.token', 'secret-token');
        config()->set('statamic.matomo_widget.cache_minutes', 5);

        $widget = new MatomoWidget;

        $errorPayload = $widget->component()->toArray();
        $this->assertSame(
            'Matomo API returned an error response. Verify your site ID and API token.',
            $errorPayload['props']['error']
        );
        $this->assertStringNotContainsString('secret-token', $errorPayload['props']['error']);

        $successPayload = $widget->component()->toArray();
        $this->assertNull($successPayload['props']['error']);
        $this->assertSame(['2026-11-29' => ['nb_visits' => 7]], $successPayload['props']['stats']);
    }

    public function test_handles_connection_exception_safely(): void
    {
        Cache::flush();

        Http::fake(function () {
            throw new ConnectionException('cURL error 28 for https://matomo.test/index.php?token_auth=secret-token');
        });

        config()->set('statamic.matomo_widget.url', 'https://matomo.test');
        config()->set('statamic.matomo_widget.token', 'secret-token');

        $payload = (new MatomoWidget)->component()->toArray();

        $this->assertSame('Could not connect to the Matomo server.', $payload['props']['error']);
        $this->assertStringNotContainsString('secret-token', $payload['props']['error']);
    }
}
