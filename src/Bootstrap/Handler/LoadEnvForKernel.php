<?php

declare(strict_types=1);

namespace JardisCore\Kernel\Bootstrap\Handler;

use Closure;
use JardisCore\Kernel\Bootstrap\Data\CredentialEnvKeySuffixes;
use JardisSupport\DotEnv\DotEnv;
use JardisSupport\DotEnv\Handler\SourceRegistry;
use JardisSupport\Secret\Handler\SecretHandler;

/**
 * Loads the packer's ENV — from the project root's `.env` cascade or from an
 * in-memory `.env`-formatted string — on a fresh DotEnv instance.
 *
 * This unit owns the source decision so the orchestrator stays branch-free:
 *  - `$envContent === null` reads `<projectRoot>/.env` and its cascade
 *    (`.env` -> `.env.local` -> `.env.{APP_ENV}`).
 *  - A non-empty string IS the configuration; the file is not consulted, not
 *    even per key.
 *  - Without either — `''`, or `null` on a root that has no `.env` — the
 *    process environment is the whole configuration (the dateless container
 *    case). In file mode, overlays that exist without a base `.env` still
 *    load on top.
 *
 * The process environment wins over file and string alike (dotenv >= 1.4.0),
 * but dotenv only looks up keys the input names. Without an input the names
 * therefore come from the process itself ({@see ReadProcessEnvNames}), each
 * handed to dotenv as an empty placeholder line, so process values run through
 * the same raw-key, secret and cast chain as file values. Only keys dotenv
 * really resolved from the environment are kept: an empty placeholder would be
 * cast to `false`, and `HTTP_VERIFY_SSL=false` switches TLS verification off.
 * The master key (`APP_SECRET_KEY`) never enters the result of this mode.
 * With a `.env` or a non-empty string, a process key the input does not name
 * stays invisible.
 *
 * Raw keys and the secret handler are wired ONCE, for all modes:
 * credential-shaped keys ({@see CredentialEnvKeySuffixes}) skip the cast chain
 * so `DB_PASSWORD=123456` stays a string, and the secret handler is prepended
 * so `secret(...)` values decrypt BEFORE any cast runs. Raw keys only skip the
 * casts — since dotenv 1.3 registered value handlers still reach them, so one
 * pass decrypts every value.
 *
 * DotEnv is built per call because `addHandler()` mutates the instance — a
 * shared one would accumulate secret handlers across packer invocations with
 * different project roots.
 */
final class LoadEnvForKernel
{
    private readonly Closure $readProcessEnvNames;

    public function __construct(?ReadProcessEnvNames $readProcessEnvNames = null)
    {
        $this->readProcessEnvNames = ($readProcessEnvNames ?? new ReadProcessEnvNames())->__invoke(...);
    }

    /**
     * @return array<string, mixed>
     */
    public function __invoke(string $projectRoot, ?string $envContent, ?SecretHandler $secretHandler): array
    {
        $dotEnv = new DotEnv();
        $dotEnv->addRawKeys(CredentialEnvKeySuffixes::SUFFIXES);

        if ($secretHandler !== null) {
            $dotEnv->addHandler($secretHandler, prepend: true);
        }

        if ($envContent === '' || ($envContent === null && !is_file($projectRoot . '/.env'))) {
            $env = $this->loadFromProcessEnv($dotEnv);

            if ($envContent === null) {
                $env = array_merge($env, $dotEnv->loadPrivate($projectRoot));
            }

            unset($env[ResolveSecretKeyProvider::KEY_ENV_NAME]);

            return $env;
        }

        if ($envContent === null) {
            return $dotEnv->loadPrivate($projectRoot);
        }

        return $dotEnv->loadPrivateFromString($envContent, baseDir: $projectRoot);
    }

    /**
     * @return array<string, mixed>
     */
    private function loadFromProcessEnv(DotEnv $dotEnv): array
    {
        $placeholders = array_map(
            static fn (string $name): string => $name . "=\n",
            ($this->readProcessEnvNames)(),
        );
        $env = $dotEnv->loadPrivateFromString(implode('', $placeholders));

        return array_intersect_key(
            $env,
            array_filter(
                $dotEnv->sources(),
                static fn (string $origin): bool => $origin === SourceRegistry::SOURCE_ENV,
            ),
        );
    }
}
