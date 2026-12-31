# Changelog

All notable changes to `jardiscore/kernel` are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [2.11.0] — unreleased — the process environment as the whole configuration

### Fixed

- `BuildDomainKernelFromEnv` without a `.env` in the project root, or with
  `$envContent === ''`, now takes its configuration from the process
  environment, as the README promised. Before, nothing was configured
  (`env()` and `dbConnection()` returned `null`), because dotenv only looks up
  keys that a file or string names. Every `UPPER_SNAKE_CASE` key with a
  non-empty value is taken over, with the same casts, raw keys and
  `secret(...)` decryption as file values.
- `APP_SECRET_KEY` is left out of `env()` in this mode; HTTP request headers
  (`HTTP_*` in php-fpm's `getenv()`) add no keys. `.env.local` and
  `.env.{APP_ENV}` still load without a base `.env`; the environment wins.

### Behaviour change

- A process that runs without a `.env` but has `DB_*`, `REDIS_*`, `MAIL_*` or
  other known keys in its environment now gets those services. With a `.env` or
  a non-empty string nothing changes.
- `NAME_FILE` is not resolved from the bare process environment.

### Changed

- Requires `jardissupport/dotenv` `^1.6.4`: under php-fpm a request header no
  longer overrides a configuration value whose key starts with `HTTP_`
  (`Base-Url: x` replaced `HTTP_BASE_URL`). Consequence: values set with
  `fastcgi_param` or Apache `SetEnv` no longer count as process environment.

## [2.10.0] — 2026-12-03 — database transport: handler and marking in one transaction

### Changed

- `MESSAGING_TRANSPORT=database` builds `DatabaseTransportOptions` with
  `handlerInTransaction: true` (fixed, no ENV key). On PostgreSQL and
  MySQL/MariaDB the handler's writes and the marking of the event commit in
  one worker transaction; one worker per event via `FOR UPDATE SKIP LOCKED`.
  A handler bracket (`RunInTransaction`) finds the transaction open and takes
  a savepoint. A handler that calls `beginTransaction()` itself now fails
  (failed attempt). SQLite: no effect. MariaDB ≥ 10.6 / MySQL ≥ 8.0.1.
- `jardisadapter/messaging` `conflict` raised to `<1.3.0` (the option needs
  messaging 1.3.0); `require-dev` and `suggest` `^1.3.0`.

### Behaviour change — event handlers (read before upgrading)

With `MESSAGING_TRANSPORT=database` a transaction is already open when an
event handler runs (PostgreSQL, MySQL/MariaDB).

- **Affected:** a handler that calls `beginTransaction()` on the PDO itself.
  PDO throws "There is already an active transaction"; the event counts as a
  failed attempt (`attempts` + 1, `last_error`) and never succeeds.
- **Not affected:** doors and handlers that bracket their writes with
  `RunInTransaction` (`jardissupport/repository`) — it finds the open
  transaction and takes a savepoint. Generated doors work this way.
- **What a handler does instead:** drop its own `beginTransaction()` /
  `commit()` and let its writes join the worker transaction, or bracket them
  with `RunInTransaction`. The writes commit together with the marking of the
  event; a thrown exception rolls them back and counts a failed attempt.
- SQLite and the other transports (`kafka`, `rabbitmq`, `redis`): unchanged.

## [2.9.0] — 2026-11-13 — http() and mail() for domain code

Rückbau P0.3: domain code reaches HTTP and mail through the kernel contract,
without a `JardisAdapter\*` import. Additive — no existing signature changes.

### Added

- `DomainKernel::http(): ?HttpServiceInterface` and
  `DomainKernel::mail(): ?MailServiceInterface` (`jardissupport/contracts`
  `^2.19`, `DomainKernelInterface` carries both). Two new nullable constructor
  parameters `http` and `mail` at the END of the parameter list (named
  arguments, as for every other service).
- `BuildDomainKernelFromEnv` hands the instance it already built for
  `httpClient()` / `mailer()` over as `http` / `mail` too when it implements
  `HttpServiceInterface` / `MailServiceInterface` (`jardisadapter/http` /
  `jardisadapter/mailer` `^1.1`): same object, no second build, `null`
  otherwise. Still lazy — nothing opens at bootstrap.

### Changed

- composer: `jardissupport/contracts` `^2.19` (was `^2.11`); `conflict` adds
  `jardisadapter/http: <1.1` and `jardisadapter/mailer: <1.1` — an older adapter
  would otherwise leave `http()`/`mail()` silently `null` although the service is
  configured; `suggest` texts name the `^1.1` requirement; `require-dev`
  `jardisadapter/http` / `jardisadapter/mailer` `^1.1`.
- composer: `conflict` adds `jardissupport/auth: <1.7` — contracts carries
  `SessionInterface::getExpiresAt()` (since contracts 2.12, so present in the `^2.19`
  this release requires), which `jardissupport/auth` < 1.7 does not implement (fatal at
  class load); `require-dev` `jardissupport/auth` `^1.7`.

### Breaks for implementers

- Anyone who implements `DomainKernelInterface` themselves (test fakes, builder
  `FakeDomainKernel`) must add `http()` and `mail()` — contracts 2.19 added them
  to the interface. `DomainKernel` itself is unaffected for callers.

## [2.8.1] — 2026-11-03 — skill core-kernel auf Stand kernel v2

Documentation-only patch; no code changed.

### Changed

- The `core-kernel` skill now describes the generated `{Domain}Context`
  (`handle()` / `context()` / `resource()` / `payload()` / `version()` /
  `result()`) and answers from `jardissupport/response` instead of the removed
  generated trio `ContextResponse` / `DomainResponse` /
  `DomainResponseTransformer`; `next` points to `support-response`.

## [2.8.0] — 2026-10-16 — no adapter, no fallback (Entscheid O23 2026-10-16)

Completes the lazy bootstrap (Bescheid Rolf 2026-10-15): the last eager path —
the plain-PDO fallback of `BuildConnectionFromEnv` — is removed.

### Changed

- A configured database (`DB_DRIVER=sqlite` or a set `DB_HOST`) without
  `jardisadapter/dbconnection` (^1.4) now throws
  `InvalidEnvConfigurationException` while building the kernel — decided from
  the ENV and `class_exists()` alone, no connection, no SQLite file. Without a
  database configuration `dbConnection()` stays `null`. composer keeps the
  adapter in `suggest` (text sharpened: required as soon as `DB_*` is
  configured). **Behaviour change** for installations that relied on the
  eager `new PDO` without the adapter: require `jardisadapter/dbconnection`.
  Minor, not major (Entscheid O23): the behaviour changes only for installations
  configuring `DB_*` without `jardisadapter/dbconnection`, which was always
  `suggest`; no known consumer is affected.
- `BuildConnectionFromEnv` returns `?ConnectionPoolInterface` internally;
  `DomainKernel::dbConnection()` keeps `ConnectionPoolInterface|PDO|null`
  (a hand-built kernel may still be given a `PDO`).
- Errors while assembling the pool are passed on to the caller instead of being
  logged and swallowed; an invalid `DB_POOL_*` value still surfaces as
  `InvalidEnvConfigurationException`.

### Removed

- The no-adapter plain-PDO path of `BuildConnectionFromEnv` (`buildPdo`, the raw
  PDO branch for sqlite, the `catch (\Throwable)` fallback in `buildPool`, the
  `PDO_OPTIONS` constant) and its `error_log` line.

## [2.7.0] — 2026-10-16 — all services lazy (Bescheid Rolf 2026-10-15)

Building the kernel wires; it no longer opens a database connection, a SQLite
file or a Redis socket. The first access opens, an error appears there.

### Changed

- **sqlite is a lazy `ConnectionPool`** (`ConnectionFactory::sqlite`, requires
  `jardisadapter/dbconnection` `^1.4`) instead of an eager `new PDO`;
  `dbConnection()` keeps its union type, but `instanceof PDO` is now only true in
  the no-adapter fallback. An unopenable SQLite path no longer throws
  `InvalidEnvConfigurationException` at bootstrap — the adapter's
  `RuntimeException` surfaces at the first access.
- The writer PDO and the Redis client reach cache, messaging and logger as
  memoizing provider closures (`ProvideWriterPdo`, `MemoizeProvider`;
  `BuildRedisFromEnv` now returns `?Closure(): Redis` itself — host and
  `ext-redis` are checked eagerly without I/O, `connect`/`auth`/`select` run in
  the provider and a failure is an `InvalidEnvConfigurationException` at the
  first access). The adapters take the provider directly: `CacheRedis` /
  `CacheDatabase` (`jardisadapter/cache` `^1.1`), `LoggerBuilder::addRedis()`
  (`jardisadapter/logger` `^1.1`) and `ConnectionFactory::fromDbConnection()`
  for the `database` messaging transport (`jardisadapter/messaging` `^1.1`).
  `BuildCacheFromEnv`, `BuildMessagingFromEnv` accept `PDO|Closure`,
  `BuildCacheFromEnv`/`BuildLoggerFromEnv` accept `Redis|Closure` (a ready
  object still works). An unreachable configured Redis that nothing uses no
  longer fails the boot; a `redis` cache layer throws
  `InvalidEnvConfigurationException` at its first call, a `redis` log handler
  reports the failure through the logger's error handler at its first write
  (logging never throws into the caller).
- The `database` messaging transport builds ONE `fromDbConnection()` connection
  object at wiring time (no I/O); the PDO is resolved at the first
  publish/consume. A failing provider (e.g. an unopenable SQLite path) surfaces
  there: `jardisadapter/messaging` `^1.1.1` raises a `ConnectionException` with
  the adapter error as `previous` at the connection layer, and
  `messaging()->publish()` / `consume()` report it as
  `PublishException('All publisher layers failed. Errors: ...')` /
  `ConsumerException('All consumer layers failed. Errors: ...')` carrying the
  adapter's message.
- `BuildRedisFromEnv` returns `?Closure(): Redis` instead of `?Redis` (handler
  internals, not part of the `DomainKernel` surface). The provider memoizes a
  successful client AND a failed first attempt: the same
  `InvalidEnvConfigurationException` is thrown again on every later access
  without a new `connect` — an unreachable host costs one connect attempt per
  kernel, not one per cache access or log line.
- `BuildLoggerFromEnv` sets a logger error handler that reports one failure
  class: an `InvalidEnvConfigurationException` from a `redis` log handler goes
  to `error_log()` (`[BuildLoggerFromEnv] log handler "<id>" failed: ...`), so a
  misconfigured log destination is not invisible. Every other handler failure
  stays silent (Logger semantics); logging never throws into the caller.

### Removed

- `Handler\IsWriterPdoRequired` — obsolete: providing the PDO opens nothing.

### Dependencies

- `require-dev` and `suggest`: `jardisadapter/cache` `^1.1`,
  `jardisadapter/logger` `^1.1`, `jardisadapter/messaging` `^1.1.1`,
  `jardisadapter/dbconnection` `^1.4.1`.
- `conflict`: `jardisadapter/cache` `<1.1`, `jardisadapter/logger` `<1.1`,
  `jardisadapter/messaging` `<1.1.1`, `jardisadapter/dbconnection` `<1.4`. The
  adapters stay optional (`suggest`), but an installed older minor would
  receive a provider `Closure` it cannot take; the resulting `TypeError` was
  swallowed by the handlers' `catch (\Throwable)` and the service silently
  dropped.

## [2.6.0] — 2026-10-15 — `auth()` accessor, built from `AUTH_TOKEN_KEY`

`jardissupport/contracts` 2.11 adds `DomainKernelInterface::auth()`; kernel 2.5.x
does not implement it, so this release closes that gap.

### Added

- `DomainKernel::auth(): ?AuthServicesInterface` (13th interface method) and the
  trailing constructor parameter `?AuthServicesInterface $auth = null` — additive,
  existing parameters keep their order.
- `Bootstrap\Handler\BuildAuthServicesFromEnv`: `AUTH_TOKEN_KEY` (base64, 32 bytes)
  -> `AuthServices::fromStore(DbTokenStore, key)` on the SAME connection as
  `dbConnection()` (pool writer, or bare PDO via `ConnectionFactory::fromPdo`).
  `null` without the key or without `jardissupport/auth`; an invalid key, or a
  key without a database, throws `InvalidEnvConfigurationException`.
- `Bootstrap\LazyAuthServices`: the store is built on first service use, so holding
  `auth()` opens no database connection.

### Changed

- Requires `jardissupport/contracts` `^2.11`. `jardissupport/auth` `^1.6` is a
  `require-dev` dependency and a `suggest`, not a hard requirement.

## [2.4.1] — 2026-08-30 — `_FILE` values are read only for absolute paths

### Changed
- Requires `jardissupport/dotenv` `^1.6`: a `KEY_FILE=` value is read from disk
  only when the path is absolute; a relative value stays a plain string. README
  and the `core-kernel` skill promised project-root-relative resolution — true
  with dotenv 1.5 only, corrected here (test K9q).

## [2.4.0] — 2026-08-30 — One `.env` in the project root (env-kollisionen, Phase K)

Every configuration value of a Jardis project now lives exactly once, in ONE
plaintext `.env` in the project root. The process environment always wins over
it (12-factor III), and a container without any file is a first-class case.

### Changed

- **`config/env` is gone.** `BuildDomainKernelFromEnv` reads
  `<projectRoot>/.env` plus DotEnv's cascade (`.env` → `.env.local` →
  `.env.{APP_ENV}`) instead of `<projectRoot>/config/env`. The packer no
  longer creates any directory: the `mkdir` branch and its
  `RuntimeException` are removed. A project root without a `.env` is
  "nothing configured" — every service degrades to `null`, nothing throws.
- **The process environment wins over the file** — inherited from
  `jardissupport/dotenv` >= 1.4.0, now a required floor (`^1.5`). A key set in
  the process environment beats the parsed value, including `APP_ENV`, which
  therefore selects the cascade overlay.
- **Secret key chain (O9).** The encryption key is looked up in
  `APP_SECRET_KEY` (process environment) first, then in
  `<projectRoot>/support/secret.key`. Previously only the key file was
  consulted. The master key belongs in the process environment and never in a
  `.env` file — `docs/.env.example` carries it as a comment only.
- **`docs/env-examples/` (eight files + README) replaced by one
  `docs/.env.example`** in eight `# === <block> ===` blocks (`app`,
  `database`, `redis`, `cache`, `logger`, `http`, `mail`, `messaging`). The
  block syntax is a contract the surrounding tooling reads; a Unit test pins
  it and the key inventory of the eight predecessors.
- `jardissupport/dotenv` requirement raised `^1.3` → `^1.5`;
  `jardissupport/secret` (require-dev/suggest) `^1.0` → `^1.1` for
  `Secret::matches()`.

### Added

- **String input.**
  `BuildDomainKernelFromEnv::__invoke(string $projectRoot, ?string $envContent = null)`
  — pass `.env`-formatted content (e.g. a secrets-manager payload) and the
  file is not read at all, not even per key. **`''` is a valid input**: the
  dateless container, where every value arrives through the process
  environment. The project root still resolves relative `KEY_FILE=` paths and
  the `support/secret.key` fallback.
- `Bootstrap\Handler\LoadEnvForKernel` (owns the string-vs-file decision and
  wires raw keys + secret handler once for both modes),
  `Bootstrap\Handler\NormalizeEnvKeys`, `Bootstrap\Handler\ReadEnvValue`,
  `Bootstrap\Handler\ReadProcessEnv`,
  `Bootstrap\Handler\ResolveSecretKeyProvider`,
  `Bootstrap\Handler\BuildSecretHandler`,
  `Bootstrap\Handler\AssertNoUnresolvedSecret`.

### Removed

- `Bootstrap\Handler\LoadEnvFromConfigPath` — replaced by `LoadEnvForKernel`.
- `Bootstrap\Handler\BuildSecretHandlerFromKeyFile` — replaced by
  `ResolveSecretKeyProvider` + `BuildSecretHandler`.
- `docs/env-examples/` — replaced by `docs/.env.example`.

### Fixed (behaviour change)

- **An unresolvable `secret(...)` value no longer reaches the handlers
  verbatim.** With no key at all, the packer aborted nothing before and passed
  the cipher on as if it were a password, a host or a token — a failure that
  surfaced later, elsewhere and unintelligibly. It now throws
  `Exception\InvalidEnvConfigurationException` naming the ENV key, and the two
  key sources, **never the value**, before any adapter is built.

## [2.0.1] — 2026-08-22

Documentation-only release (env-konfiguration, P6): "Koffer" renamed to
"DomainKernel" across README/CLAUDE.md/docs, `core-kernel` skill rewritten
for v2, stale `.backup` skill directories dropped.

## [2.0.0] — 2026-08-22 — R2–R4 Project-Root Convention + Messaging (env-konfiguration, P3/P4)

### Changed (BREAKING)

- **Project-root convention (R2).** `DomainKernel`'s first constructor
  parameter is renamed `domainRoot` → `projectRoot` and now carries the
  project root (the git-clone target), not a config path.
  `BuildDomainKernelFromEnv::__invoke(string $projectRoot)` takes the project
  root as well and reads `<projectRoot>/config/env` (created via race-safe
  `mkdir` if missing) instead of being handed the config directory directly.
  `DomainKernel::projectRoot()` (renamed from `domainRoot()`, contracts
  v2.0.0) returns exactly the path passed in, never the internal `config/env`
  path.
- **No `$_ENV`/process-environment fallback in `env()` (R3, G16).** The
  kernel is file-pure: the removed fallback looked up a lowercase key against
  the process environment, which never matched Docker's UPPERCASE
  `environment:` entries (BEFUNDE §1b). An explicitly empty value counts as
  "missing" (uniform with the packer's `$envGet`, R1.3 rule 1).
- Consumes released `jardissupport/contracts ^2.0` (path-repo dropped).

### Added

- `DomainKernel::messaging(): ?MessagingServiceInterface` — a new, twelfth
  accessor, and `Bootstrap\Handler\BuildMessagingFromEnv`, wired into
  `BuildDomainKernelFromEnv` as a new constructor parameter appended after
  `array $env` (BC-safe position). Requires `jardisadapter/messaging`
  (composer `suggest` + `require-dev`, degrades to `null` via the
  established `class_exists()` guard when not installed).
- `MESSAGING_TRANSPORT=kafka|rabbitmq|redis` selects the transport;
  unset/empty ⇒ `null`; any other value throws
  `InvalidEnvConfigurationException`. `KAFKA_BROKERS` carries the full
  comma-separated broker list straight into the adapter's `ConnectionFactory`
  — no separate `KAFKA_PORT` key, closing the "Kafka-Falle" documented in
  BEFUNDE.md §5 (`ConnectionFactory::kafka()` ignores a standalone port).
  `RABBITMQ_HOST/PORT/USER/PASSWORD` for RabbitMQ — `RABBITMQ_HOST` (like
  `KAFKA_BROKERS`) has no implicit default and is required once the
  transport is chosen; missing/empty throws `InvalidEnvConfigurationException`
  at boot. Redis reuses the same
  `REDIS_*` keys as the cache accessor (one stack, one Redis) but opens its
  own connection — never the cache/logger's shared client, since `consume()`
  blocks the connection for as long as it waits. Uses Redis **Streams**, not
  Pub/Sub — measured directly against a real broker: Pub/Sub only delivers
  to a subscriber already listening at publish time (no queue behind it),
  and repeated publish-then-consume roundtrips against phpredis' own
  subscribe-loop proved unreliable in this environment (sometimes delivered
  within seconds, sometimes hung indefinitely, identical code). Streams give
  at-least-once delivery independent of subscriber timing.
- NEW `docs/env-examples/.env.messaging.example`; `.env.example`'s cascade
  gained `load?(.env.messaging)`.
- `support/docker-compose.yml`: `kernel-test-redis` / `kernel-test-rabbitmq`
  / `kernel-test-kafka` broker services (own container names/host ports,
  distinct from `adapter/messaging`'s own compose) for the messaging
  Integration suite; `make start`/`make stop` bring them up/down.
- `tests/Integration/Bootstrap/BuildMessagingFromEnvTest.php` — publish +
  consume/read roundtrips against real Docker brokers for all three
  transports, plus the error-rule and G14 boundary cases.

### Fixed

- **A configured-but-incomplete transport now fails at boot, not on first
  `publish()`.** The connection object for the chosen transport
  (`ConnectionFactory::kafka()`/`rabbitMq()`/`redis()`) used to be built only
  inside a lazy closure — an empty `KAFKA_BROKERS` reached
  `ConnectionConfig`'s constructor validation ("Host cannot be empty") only
  once something actually called `publish()`, as a raw, unwrapped
  `InvalidArgumentException` straight from the adapter, and the `try`/`catch`
  around the dispatch in `BuildMessagingFromEnv::__invoke()` was dead code —
  it wrapped a `match()` call whose branches never threw synchronously.
  Connection construction now happens eagerly in `buildKafka()`/
  `buildRabbitMq()`/`buildRedis()`, so that `try`/`catch` is live, and
  `RABBITMQ_HOST`/`REDIS_HOST` lost their `localhost` default for the same
  reason `KAFKA_BROKERS` never had one — each is explicitly required once
  its transport is chosen, checked via `IsEnvValueUnset` before the
  connection is even built. Reachability failures stay lazy (deferred to
  the adapter's own `connect()` inside `publish()`/`consume()`), only the
  config *shape* became eager (G5 rule 2 vs. rule 3).

### Known limitations (documented, not fixed here)

- **Kafka consuming is not available through `DomainKernel::messaging()`.**
  A Kafka consumer needs a consumer group ID; there is no `MESSAGING_*` key
  for one (deliberately out of scope, G14) — `messaging()->consume()` throws
  a `RuntimeException` explaining this; `publish()` is unaffected. Build a
  `ConnectionFactory::kafkaConsumer($brokers, $groupId)` directly instead.
- **RabbitMQ has no canonical queue-name key.** `messaging()->consume($topic,
  ...)` uses `$topic` itself as the RabbitMQ queue name, bound under that
  name to the default topic exchange — the same "topic names the
  destination" contract Kafka and Redis already give the caller.
- **Redis consuming uses Streams (`XREAD ... BLOCK`), not Pub/Sub.** phpredis
  reuses its connection "timeout" as the blocking-command read timeout too;
  this Handler sets it to `0` (phpredis' "use the ini default" convention,
  effectively `default_socket_timeout`, ~60s) for the consumer connection so
  a `block` option shorter than that doesn't spuriously throw a client-side
  read error before the server's own `BLOCK` window elapses.

## [1.2.0] — 2026-08-22 — R1 Kernel Bugfixes (env-konfiguration, P2)

Family-grep across all 11 `src/Bootstrap/Handler/*.php` files against the
pattern "Roh-String comparison against an already-cast value" (the class of
bug behind `BuildHttpClientFromEnv`'s SSL-verification flip).

### Fixed

- **`HTTP_VERIFY_SSL` no longer inverts SSL verification.** DotEnv casts a
  literal `true`/`false` to `bool`, and a bare `1`/`0` to `int` — never the
  raw string. The prior `($env('http_verify_ssl') ?? 'true') === 'true'`
  comparison silently read `bool(true)` as `false`, switching SSL
  verification **off** for the common `HTTP_VERIFY_SSL=true` case. Fixed via
  a shared `NormalizeEnvBool` unit, also applied to `DB_POOL_VALIDATE_CONNECTIONS`
  and `DB_POOL_STICKY_WRITER` (`BuildConnectionPoolConfigFromEnv`), which had
  the identical bug.
- **Credential values survive DotEnv's cast chain as strings.** `DB_PASSWORD=false`
  used to reach the connection as `bool(false)` (then `(string)`-cast to
  `''`); `DB_PASSWORD=123456` became an `int`. The packer now registers
  `*_PASSWORD`/`*_USER`/`*_SECRET`/`*_TOKEN` as DotEnv raw keys
  (`DotEnv::addRawKeys()`, jardissupport/dotenv ^1.2) before loading — those
  keys are exempt from casting everywhere in the cascade.

### Changed (behaviour)

Two intentional, documented behaviour changes — both close a silent failure
mode the pre-R1 code had:

1. **A configured but invalid or unreachable service now throws
   `InvalidEnvConfigurationException` instead of degrading to `null` behind a
   bare `error_log`.** Applies to: an invalid `DB_POOL_LOAD_BALANCING_STRATEGY`
   (previously swallowed into the plain-PDO fallback — the exact
   "Verschluck-Szenario" this closes), an unreachable configured DB host
   (mysql/pgsql/sqlite), and an unreachable configured Redis host. A
   genuinely **missing** configuration (no `DB_HOST` at all, or an
   unconfigured optional adapter) is unaffected and still degrades to `null`.
2. **An explicitly empty ENV value (`KEY=`) is now uniformly treated as
   "missing"**, not as "set to the empty string" — centralized in
   `BuildDomainKernelFromEnv`'s `$envGet` and `DomainKernel::env()`. Note:
   DotEnv's own cast chain already collapses an empty value to the literal
   `bool(false)` (`filter_var('', FILTER_VALIDATE_BOOLEAN)` treats `""` as
   false) for every key, not just boolean-shaped ones — a new
   `IsEnvValueUnset` unit treats `null`, `''` and this cast `false`
   equivalently at every string-shaped presence check (`db_host`,
   `db_reader{n}_host`, `mail_host`, `redis_host`, `log_handlers`); a
   genuinely boolean key keeps `false` as a real, valid value via
   `NormalizeEnvBool`'s `is_bool()` passthrough.

### Added

- `Bootstrap\Handler\NormalizeEnvBool` — the single ENV-to-bool unit every
  handler with a boolean key now uses.
- `Bootstrap\Handler\IsEnvValueUnset` — the single "is this ENV value
  configured" check for string-shaped presence checks.
- `Bootstrap\Data\CredentialEnvKeySuffixes` — the four credential-shaped
  suffixes the packer registers as DotEnv raw keys.
- `Exception\InvalidEnvConfigurationException` — thrown for both an invalid
  ENV value and a configured-but-unreachable service (see above).
- `tests/Integration/Bootstrap/` — a new PHPUnit test suite that exercises
  Handlers through a REAL DotEnv cascade (fixture `.env` files), not the
  Roh-String closures the old Unit tests fed directly (BEFUNDE.md §1c: those
  tests structurally could not have caught the bugs above).

### Dependencies

- `jardissupport/dotenv` bumped to `^1.2` (raw-key support, `addRawKeys()`).
