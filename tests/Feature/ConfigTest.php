<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use Zarbinco\LaravelVandar\Exceptions\VandarException;
use Zarbinco\LaravelVandar\LaravelVandar;
use Zarbinco\LaravelVandar\Tests\TestCase;

final class ConfigTest extends TestCase
{
    public function test_default_api_base_url_is_configured(): void
    {
        $this->assertSame('https://api.vandar.io', config('vandar.base_urls.api'));
    }

    public function test_root_object_returns_default_api_base_url(): void
    {
        $vandar = $this->app->make(LaravelVandar::class);

        $this->assertSame('https://api.vandar.io', $vandar->baseUrl('api'));
    }

    public function test_package_logging_is_disabled_by_default(): void
    {
        $vandar = $this->app->make(LaravelVandar::class);

        $this->assertFalse($vandar->isLoggingEnabled());
        $this->assertFalse(config('vandar.logging.enabled'));
    }

    public function test_token_auto_refresh_is_disabled_by_default(): void
    {
        $this->assertFalse(config('vandar.tokens.auto_refresh'));
    }

    public function test_config_fallback_token_lifecycle_options_are_disabled_by_default(): void
    {
        $this->assertNull(config('vandar.tokens.access_token_expires_at'));
        $this->assertFalse(config('vandar.tokens.persist_config_fallback_to_cache'));
    }

    public function test_runtime_hardening_options_keep_backward_compatible_defaults(): void
    {
        $this->assertFalse(config('vandar.tokens.fail_fast_without_token'));
        $this->assertTrue(config('vandar.http.wrap_unexpected_exceptions'));
        $this->assertFalse(config('vandar.tokens.retry_safe_requests_after_unauthorized'));

        $this->assertFalse(config('vandar.tokens.auto_refresh'));
        $this->assertFalse(config('vandar.http.retry.enabled'));
        $this->assertTrue(config('vandar.rate_limit.retry_safe_methods'));
        $this->assertFalse(config('vandar.rate_limit.retry_money_moving_requests'));
    }

    public function test_iban_delete_endpoint_style_defaults_to_path(): void
    {
        $this->assertSame('path', config('vandar.iban.delete_endpoint_style'));
    }

    public function test_unknown_base_url_key_throws_exception(): void
    {
        $this->expectException(VandarException::class);

        $this->app->make(LaravelVandar::class)->baseUrl('unknown');
    }
}
