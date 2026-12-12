# Vandar token refresh reliability review

The baseline is `v1.0.0` and `main` at commit `9e4dc5d61103c3b099510dd7b97ee355cb797654`. The review covers the refresh engine, refresh command, safe HTTP recovery, credential storage, and the package's public API compatibility checks. Production reports of intermittent `401` led to this review. Their provider-side cause remains undetermined.

## Identified weaknesses and changes

| Area | Baseline behavior | Behavior with this change |
| --- | --- | --- |
| Refresh locking | Lock wait could acquire and release without doing the refresh. A missing locked read could fall back to the original snapshot. A fixed lease could expire during HTTP or storage. | The refresh uses the acquired lock, re-reads current credentials, and reuses newer usable tokens. The lease floor covers the configured HTTP and retry budget plus ten seconds for storage. Ownership is checked before submission and before writes. Acquired locks are released after the operation. |
| Manual replacement | Applications had to replicate the lock configuration. | `TokenManager::withRefreshLock()` lets an application write its configured `TokenStore` under the same lock. The callback runs only after acquisition. A nested lock attempt on the same manager fails explicitly. |
| Provider refusal | The attempt loop could submit unchanged refresh credentials repeatedly after `401` or `403`. | A `401` triggers a store re-read for a usable replacement. A rejection without usable replacement surfaces a classified failure. The shared cache can suppress re-submitting the same rejected refresh credential. |
| Retry safety | The attempt loop retried refresh exceptions with little distinction among HTTP errors, malformed replies, and local failure. The generic HTTP layer could also retry rate limits on POST when globally enabled. | The refresh endpoint disables generic retries and redirects. A `429` or verified pre-connect failure can use the configured retry budget. An over-budget `Retry-After` is surfaced for a later attempt. A timeout, server error, or ambiguous connection outcome stops the loop. |
| Guzzle transport | The earlier refresh classifier and its test fixture depended on the handler context API and constructor argument available in Guzzle 7. Laravel 13 can resolve Guzzle 8, which removed both. | The classifier follows Laravel's connection exception to the original transport failure. It uses structured Guzzle handler context when present and accepts the cURL error code from the start of the original Guzzle connection diagnostic. Only cURL codes 5, 6, and 7 on a Guzzle connection failure can authorize a bounded retry. |
| Refresh expiry | A successful refresh could return a token set without an expiry and pass it to the store. | The refresh response must establish a future expiry before persistence. A valid absolute datetime takes precedence over a positive lifetime in whole seconds. A response with neither produces `invalid_response` and an unknown remote outcome. The package preserves the stored set and stops the refresh. |
| Persistence | A remote success followed by a save exception could lead to another remote rotation. A false result from cache `put()` could look successful. | Up to two local saves use the returned pair. The code checks the prior credentials and lease before each save. After either save throws, the store can confirm a commit by returning the same credentials, token type, and absolute expiry. A whole-second stored timestamp less than one second away accommodates common database precision. The `expiresIn` field is optional for read-back. A failed or conflicting write reports `persistence_failed`. Config fallback uses an add-if-absent write on supported cache drivers. |
| Safe API replay | A late `401` forced refresh without identifying the authorization that was actually used. The replay inherited generic retry behavior. | Recovery compares the rejected authorization against the latest token. An eligible request can replay once with a recovered header. It uses the endpoint's `allowRetry` setting and the existing safe methods. |
| Diagnostics | Provider response context, chained exceptions, and the command's provider-supplied token type could expose credential values. | Refresh diagnostics expose classifications, HTTP status, attempt counts, and applicable wait times. HTTP refresh logs carry method, URL, and status. Console results use controlled messages and expiry. |

## Compatibility and configuration

- The `TokenStore` methods, token and response DTOs, facade and resources, existing configuration keys, and exception inheritance retain their existing signatures. Refresh still delegates persistence to the current token store. The package uses the application's custom encryption through that store and retains the cache store's encrypted format.
- `vandar.tokens.strict_locking` or `VANDAR_TOKEN_STRICT_LOCKING` enables fail-closed refresh locking and defaults to `false`. `withRefreshLock()` requires a lock in either mode. A supported backend that fails acquisition yields a classified failure.
- `lock_seconds` is a lease floor. `lock_wait_seconds` applies per acquisition attempt. `refresh_attempts` bounds lock attempts and separately caps eligible remote attempts. `refresh_retry_sleep_ms` supplies the ordinary delay. Refresh rate-limit handling reads the existing rate-limit awareness, Retry-After policy, and maximum wait settings.
- `php artisan vandar:refresh-token` keeps forced refresh semantics and supports an additive `--if-needed` option. Concurrent replacements can satisfy a forced call. Both modes use exit code `0` on success and `1` on failure.
- Catch `VandarTokenException` to cover refresh and missing credentials. Use the exception's `context()` fields `reason`, `status`, `attempts`, `remote_outcome_unknown`, and optional `retry_after_seconds` for operations and alerts. For a remote response, the nested `response.status` is retained. Raw provider bodies and backend exception chains are omitted.
- The read-only config store now rejects a required runtime write before contacting the provider. A usable existing token can still satisfy a conditional call. Existing request auto-refresh and safe unauthorized recovery remain opt-in. The financial resources retain their endpoint retry settings.

## Verification

### Resolved dependencies

Two isolated copies of the package used the existing CI dependency selection with security blocking enabled. `composer update --with="orchestra/testbench:^10.0"` selected Laravel 12 and `composer update --with="orchestra/testbench:^11.0"` selected Laravel 13. Composer selected Guzzle from the installed framework's constraints. Laravel 12.77.0 requires `^7.8.2`, and Laravel 13.46.0 allows `^7.8.2 || ^8.0`.

| Runtime or package | Laravel 12 environment | Laravel 13 environment |
| --- | --- | --- |
| PHP | 8.3.30 | 8.3.30 |
| Composer | 2.11.1 | 2.11.1 |
| Laravel Framework | 12.77.0 | 13.46.0 |
| Orchestra Testbench | 10.14.0 | 11.4.0 |
| Guzzle | 7.18.0 | 8.7.0 |
| Guzzle PSR-7 | 2.13.7 | 3.6.1 |
| Guzzle Promises | 2.6.2 | 3.2.0 |
| Laravel Pint | 1.32.3 | 1.32.3 |
| PHPStan | 2.4.0 | 2.4.0 |
| Larastan | 3.16.0 | 3.16.0 |
| PHPUnit | 12.5.48 | 12.5.48 |

### Package quality gates

Both `composer ci` runs exited successfully. HTTP fixtures use synthetic credentials, and the Laravel test harness blocks unfaked outbound requests.

| Gate | Laravel 12 with Guzzle 7 | Laravel 13 with Guzzle 8 |
| --- | --- | --- |
| `composer validate:strict` | Passed | Passed |
| `composer format:test` | Passed | Passed |
| `composer analyse` | PHPStan level 8, 122 files, zero errors | PHPStan level 8, 122 files, zero errors |
| `composer audit:api` | 11 tests, 1,675 assertions | 11 tests, 1,675 assertions |
| `composer test` | 699 tests, 3,982 assertions | 699 tests, 3,982 assertions |
| `composer audit:release` | Passed | Passed |

### Composer security audit

`composer audit --locked --format=json` exited successfully for both resolved locks and reported zero advisories and zero abandoned packages. Both audits queried the advisory service successfully.

Verification covers both supported Laravel and Guzzle majors on PHP 8.3.30. The hosted matrix and other PHP versions were outside this local run.

## Remaining limitations

- The shared lock is a lease. Writers must share the same lock namespace and size the lease above the longest write or manual callback. Ownership and snapshot checks reduce stale writes. A custom store without atomic writes or a writer that skips the lock can still introduce a race.
- Provider rotation and local persistence do not share a transaction. A crash, timeout, malformed success, or server error can leave the local store holding a credential the provider has already consumed. The package depends on the provider contract for any way to verify or recover that result.
- Recognizing a commit after a save exception requires a store-provided snapshot with the actual absolute expiry. For legacy stores that only expose the two credential getters, a commit after a thrown save remains unverified.
- Some transports supply only a generic connection exception or diagnostic. In those cases the remote outcome remains unknown. Evidence in a cause nested below a transport failure or HTTP response can refer to another operation, so the classifier stops at that boundary.
- Cache failure markers are best-effort, expiring metadata keyed to a fingerprint of the refresh credential. They can disappear on cache eviction or outage, and a crash can occur before a marker is written. Durable cooldown and recovery status belong to the application.
- Concurrency checks use deterministic overlap and cache lock fakes. The consuming application's encrypted database, shared cache deployment, and administrator workflow require integration verification in that application.

## Consuming application changes

1. Use a shared atomic-lock cache with the same backend, prefix, and lock key across the scheduler, workers, and admin paths. Enable strict locking and set the lease above the longest expected credential write.
2. Keep the existing encrypted custom store. Return the latest committed data, persist the two credentials and expiry atomically, and throw if a write fails. A custom `tokens(): ?TokenSet` method can supply the pair and its actual expiry together under the existing contract.
3. Wrap the secured admin write in `TokenManager::withRefreshLock()`. Open and commit the write transaction inside the callback, and call the store directly there.
4. If scheduling is needed, schedule conditional refresh in the application and alert on classified failures. Apply a durable cooldown for `429` using `retry_after_seconds` when available. Stop scheduled refresh for rejected or possibly consumed credentials until the app establishes a usable replacement.
5. If the provider outcome remains uncertain and no valid pair is present, obtain fresh credentials through the authorized provider workflow and install them using the shared lock.

See the production guides for [English](docs/en/token-refresh.md) and [Persian](docs/fa/token-refresh.md) setup and recovery details.
