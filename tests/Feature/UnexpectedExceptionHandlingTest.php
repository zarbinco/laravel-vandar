<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use LogicException;
use Zarbinco\LaravelVandar\Exceptions\VandarRequestException;
use Zarbinco\LaravelVandar\Http\VandarClient;
use Zarbinco\LaravelVandar\Tests\TestCase;

final class UnexpectedExceptionHandlingTest extends TestCase
{
    public function test_unexpected_exceptions_are_wrapped_by_default(): void
    {
        Http::fake([
            'https://api.vandar.io/*' => fn (): never => throw new LogicException('Fake callback failed.'),
        ]);

        try {
            $this->app->make(VandarClient::class)->get('api', '/v2/manual', auth: false);
        } catch (VandarRequestException $exception) {
            $this->assertInstanceOf(LogicException::class, $exception->getPrevious());

            return;
        }

        $this->fail('Expected Vandar request exception was not thrown.');
    }

    public function test_unexpected_exceptions_can_escape_with_original_type(): void
    {
        config()->set('vandar.http.wrap_unexpected_exceptions', false);
        Http::fake([
            'https://api.vandar.io/*' => fn (): never => throw new LogicException('Fake callback failed.'),
        ]);

        try {
            $this->app->make(VandarClient::class)->get('api', '/v2/manual', auth: false);
        } catch (LogicException $exception) {
            $this->assertSame('Fake callback failed.', $exception->getMessage());

            return;
        } catch (VandarRequestException) {
            $this->fail('Unexpected exception was wrapped as a Vandar request exception.');
        }

        $this->fail('Expected original logic exception was not thrown.');
    }

    public function test_connection_exceptions_remain_package_exceptions_when_unexpected_wrapping_disabled(): void
    {
        config()->set('vandar.http.wrap_unexpected_exceptions', false);
        Http::fake([
            'https://api.vandar.io/*' => fn (): never => throw new ConnectionException('Connection failed.'),
        ]);

        try {
            $this->app->make(VandarClient::class)->get('api', '/v2/manual', auth: false);
        } catch (VandarRequestException $exception) {
            $this->assertInstanceOf(ConnectionException::class, $exception->getPrevious());

            return;
        }

        $this->fail('Expected Vandar request exception was not thrown.');
    }

    public function test_http_request_exceptions_remain_package_exceptions_in_strict_mode(): void
    {
        config()->set('vandar.http.wrap_unexpected_exceptions', false);
        config()->set('vandar.http.retry.enabled', true);
        config()->set('vandar.http.retry.times', 2);
        config()->set('vandar.http.retry.sleep_ms', 0);

        Http::fake([
            'https://api.vandar.io/*' => Http::sequence()
                ->push(['message' => 'Temporary upstream error'], 500)
                ->push(['message' => 'Temporary upstream error'], 500),
        ]);

        try {
            $this->app->make(VandarClient::class)->get('api', '/v2/manual', auth: false);
        } catch (VandarRequestException $exception) {
            $context = $exception->context();

            $this->assertInstanceOf(RequestException::class, $exception->getPrevious());
            $this->assertSame('GET', $context['response']['method'] ?? null);
            $this->assertSame('https://api.vandar.io/v2/manual', $context['response']['url'] ?? null);
            $this->assertSame([], $context['response']['payload'] ?? null);

            return;
        }

        $this->fail('Expected Vandar request exception was not thrown.');
    }
}
