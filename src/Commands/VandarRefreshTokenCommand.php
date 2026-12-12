<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Commands;

use Illuminate\Console\Command;
use Throwable;
use Zarbinco\LaravelVandar\Exceptions\VandarTokenRefreshException;
use Zarbinco\LaravelVandar\Exceptions\VandarTokenUnavailableException;
use Zarbinco\LaravelVandar\Token\TokenManager;
use Zarbinco\LaravelVandar\Token\TokenRefreshFailure;

final class VandarRefreshTokenCommand extends Command
{
    protected $signature = 'vandar:refresh-token {--if-needed : Refresh only when the current token needs renewal}';

    protected $description = 'Refresh the configured Vandar access token.';

    public function handle(TokenManager $tokens): int
    {
        $ifNeeded = (bool) $this->option('if-needed');

        try {
            $tokenSet = $tokens->refresh(force: ! $ifNeeded);
        } catch (VandarTokenUnavailableException) {
            $this->error('Unable to refresh Vandar token (missing_credentials).');

            return self::FAILURE;
        } catch (VandarTokenRefreshException $exception) {
            $reason = $exception->context()['reason'] ?? null;
            $reason = is_string($reason) ? TokenRefreshFailure::tryFrom($reason) : null;
            $this->error($reason === null
                ? 'Unable to refresh Vandar token.'
                : 'Unable to refresh Vandar token ('.$reason->value.').');

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Unable to refresh Vandar token.');

            return self::FAILURE;
        }

        $this->info($ifNeeded ? 'Vandar token is ready.' : 'Vandar token refreshed successfully.');

        if ($tokenSet->tokenType === 'Bearer' || ! $tokenSet->tokenType) {
            $this->line('Token type: Bearer');
        }

        if ($tokenSet->expiresAt !== null) {
            $this->line('Expires at: '.$tokenSet->expiresAt->toIso8601String());
        }

        return self::SUCCESS;
    }
}
