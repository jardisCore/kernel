<?php

declare(strict_types=1);

namespace JardisCore\Kernel\Bootstrap\Handler;

/**
 * Lists the names of the process environment that look like configuration keys
 * (`UPPER_SNAKE_CASE`), including those set to an empty value.
 *
 * Under php-fpm a plain `getenv()` also returns the variables of the current
 * request, HTTP headers as `HTTP_*` among them: a client sending
 * `Verify-Ssl: false` would otherwise introduce `HTTP_VERIFY_SSL`. Only names
 * the process itself carries (`local_only`) are returned.
 */
final class ReadProcessEnvNames
{
    /**
     * @return list<string>
     */
    public function __invoke(): array
    {
        $names = [];

        foreach (array_keys(getenv()) as $name) {
            $name = (string) $name;

            if (preg_match('/^[A-Z][A-Z0-9_]*$/D', $name) === 1 && is_string(getenv($name, true))) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
