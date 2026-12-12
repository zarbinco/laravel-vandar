# Token Refresh in Production

[English](token-refresh.md) | [فارسی](../fa/token-refresh.md)

## Schedule refresh and monitor failures

Use a writable token store. The `cache` store encrypts tokens by default. A `custom` store can persist tokens in your application's database with your existing encryption. The `config` store is read-only and cannot refresh tokens at runtime.

Schedule `php artisan vandar:refresh-token --if-needed` in your application at an interval shorter than `VANDAR_REFRESH_BEFORE_EXPIRATION_SECONDS` (default `3600`). The conditional command uses the recorded expiry and exits successfully when no refresh is due. Running `php artisan vandar:refresh-token` without the option still requests a forced refresh. Both modes return a nonzero exit code on failure and print sanitized output. The package leaves scheduling to your application.

An application-owned job can call `app(TokenManager::class)->refresh()` for conditional refresh and use the classified exception information below for alerts or cooldown. Persist real expiry timestamps, especially with a custom store. `VANDAR_AUTO_REFRESH=true` optionally refreshes an expiring access token before an authenticated API request. This puts refresh latency and failures on the request path, so test it with your token store before enabling it.

A successful refresh response must establish a future expiration before the package saves the new pair. It can supply a positive `expires_in` duration in seconds or a valid future `expires_at` timestamp. When neither field establishes a usable expiry, the existing stored pair and its expiry are preserved.

## Use a shared refresh lock

Use an atomic-lock-capable Laravel cache such as Redis. All web workers, queue workers, scheduler processes, and manual replacement paths for the same credentials must use the same cache backend, prefix, and `VANDAR_TOKEN_LOCK_KEY`. This applies even when tokens themselves are stored in a database. Choose a separate lock key for independent sets of credentials sharing the same cache namespace.

- `VANDAR_TOKEN_STRICT_LOCKING=true` makes refresh fail if a lock cannot be used. The default is `false`, which preserves lockless refresh on stores that lack lock support. Enable strict locking in production.
- `VANDAR_TOKEN_LOCK_WAIT_SECONDS` limits the wait per lock acquisition attempt for both refresh and manual writes. When the acquisition attempts are exhausted, the operation fails before it submits a refresh request.
- `VANDAR_TOKEN_LOCK_SECONDS` sets the configured lease floor. The package raises the effective lease to cover the configured HTTP timeout, bounded retry delays, and a persistence allowance. Increase the configured floor if writes can take longer and keep storage operations bounded.

The package re-reads the shared token store after taking the lock. A worker can reuse a usable replacement already written by another process, including when a forced refresh was waiting. All writers must participate in the lock protocol for it to coordinate them. A cache outage or expired lease can break coordination. Use a store that returns the latest committed data and writes the pair atomically.

## Use a custom encrypted store

Set `VANDAR_TOKEN_STORE=custom` and bind `Zarbinco\LaravelVandar\Contracts\TokenStore` to your implementation in an application service provider. The contract still consists of `accessToken()`, `refreshToken()`, `save(TokenSet $tokens)`, and `clear()`. The package delegates persistence to this binding. Your application owns encryption, keys, and database schema.

Return a fresh committed view on each read. A custom store may also expose `tokens(): ?TokenSet` to return the pair and its actual expiry from one read. Preserve the token type and absolute `expiresAt` when saving the encrypted pair. A store can return `expiresIn: null` when it reconstructs the set from the saved timestamp. Have `save()` write the full set atomically, throw on unsuccessful writes, and support a safe repeat of the same write. The built-in cache store still encrypts its payload by default.

## Coordinate manual replacement

After authorizing the administrator and validating and constructing a `TokenSet`, use the same lock as refresh for the write. This example assumes `$tokenSet` already holds the approved replacement.

```php
use Zarbinco\LaravelVandar\Contracts\TokenStore;
use Zarbinco\LaravelVandar\Token\TokenManager;

app(TokenManager::class)->withRefreshLock(
    fn () => app(TokenStore::class)->save($tokenSet),
);
```

`withRefreshLock()` requires a working lock even when strict locking is disabled. Start any database transaction that writes credentials inside the callback, then commit before returning. Keep the callback limited to local work and avoid calling `refresh()` or `withRefreshLock()` from inside it. If lock acquisition fails, report that the update did not run. Keep submitted tokens out of application logs and admin audit events.

## Handle classified refresh failures

Catch `Zarbinco\LaravelVandar\Exceptions\VandarTokenException` to handle refresh failures in an application job. `context()` provides a machine-readable `reason`, `status` (HTTP status or `0`), `attempts`, and `remote_outcome_unknown`. The attempt count can refer to lock acquisition or HTTP, depending on the reason. Refresh failures may also provide `lock_wait_seconds` and `retry_after_seconds`. `VandarTokenUnavailableException` covers missing credentials. The package omits raw refresh responses and credentials from its failure diagnostics.

| Reason | Meaning and response |
| --- | --- |
| `unauthorized` (`401`), `forbidden` (`403`) | Vandar rejected the refresh. On `401`, the package checks the store again for a newer usable token before it reports failure. Stop repeating the rejected credential and have an administrator verify or replace the credentials if the store has no replacement. |
| `rate_limited` (`429`) | With `VANDAR_RATE_LIMIT_AWARE=true`, the package may retry within `VANDAR_TOKEN_REFRESH_ATTEMPTS`. With `VANDAR_RESPECT_RETRY_AFTER=true`, a valid `Retry-After` above `VANDAR_MAX_RETRY_AFTER_SECONDS` is surfaced for a later application attempt. Set the application's cooldown using `retry_after_seconds` when present. |
| `connection_failure` | The HTTP client reported a connection failure. The package retries within the attempt budget only when transport details show that the request failed before connecting. If `remote_outcome_unknown` is `true`, treat the credentials as possibly rotated. |
| `timeout`, `unknown_remote_outcome`, `server_error` (`5xx`) | Vandar may have processed the refresh. Suspend automated refresh for the affected credentials and investigate before retrying. |
| `invalid_response` | Vandar returned a successful HTTP status with an unusable token set, including when its expiration cannot be established. The package sets `remote_outcome_unknown` and ends the refresh without another request. Treat this as a possible rotation and investigate before retrying. |
| `missing_credentials` | Provision credentials through the application's secured workflow. |
| `lock_unavailable`, `lock_acquisition_failed`, `store_read_failed` | Check the cache and token store. A later conditional attempt can re-read the latest state after the local issue is resolved. |
| `persistence_failed` | Check storage. If the remote rotation succeeded and the new pair was not durably stored, obtain a valid replacement and save it under the shared lock. |
| `http_error` | Review the sanitized HTTP status and check the integration before attempting refresh again. |

`VANDAR_TOKEN_REFRESH_ATTEMPTS` caps eligible remote attempts and `VANDAR_TOKEN_REFRESH_RETRY_SLEEP_MS` sets the ordinary delay. Refresh has its own retry policy. General HTTP retry settings cannot replay the refresh request. The package uses best-effort shared-cache markers to suppress a repeat for a rejected or possibly consumed refresh token and to carry a terminal `Retry-After` delay across workers. The marker contains failure metadata, with a lifetime capped by `VANDAR_REFRESH_TOKEN_TTL_SECONDS`. Keep a durable cooldown or manual-recovery flag in the application if it must survive cache loss, expiry, or a worker crash. Scope that flag to the affected credential set and clear it after verifying a valid replacement.

## Recover after an uncertain rotation

The provider's rotation and the local store write are separate operations. After receiving a usable new pair, the package tries to save it before reporting success. If `save()` throws after committing, the package can verify the commit by reading back the same access token, refresh token, token type, and absolute expiration at second precision. If the read-back does not confirm the write, the package may retry the local save once when it is safe to do so. It never issues another refresh with the previous token to fix a write failure.

A process crash or storage outage between provider rotation and durable save can leave the application holding a refresh token that Vandar has already consumed. A timeout, server error, or unusable success response can leave the same uncertainty. The package has no provider guarantee that it can safely replay the old refresh token or recover the newly issued pair. Check whether a valid pair has already been stored. If no valid pair is available and the outcome cannot be established, have an administrator obtain new credentials through the authorized Vandar workflow and replace the pair under the shared lock.

## Recovery after an API request returns `401`

With `VANDAR_RETRY_SAFE_REQUESTS_AFTER_UNAUTHORIZED=true`, a `401` on an authenticated `GET`, `HEAD`, or `OPTIONS` request using package credentials and `allowRetry: true` triggers recovery. The first `401` goes directly to recovery. The package checks whether the rejected access token has already been replaced. It can reuse a newer usable token or refresh under the shared lock. A classified refresh failure stops the recovery and propagates to the caller.

The package sends at most one replay with the recovered token. That replay has no HTTP or rate-limit retry of its own. The original request retains its existing retry policy for eligible transient responses, and a `401` after an eligible rate-limit retry can still trigger recovery. Requests with an explicit `Authorization` header or HTTP `auth` option use caller-managed authentication. Unsafe and money-moving requests are never replayed through this recovery path.
