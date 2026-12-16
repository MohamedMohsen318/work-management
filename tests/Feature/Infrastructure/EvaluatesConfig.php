<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

/** Evaluates a config file under a chosen environment, then puts the process environment back. */
trait EvaluatesConfig
{
    /**
     * @param  array<string, string|null>  $environment  null removes the variable
     * @return array<string, mixed>
     */
    private function configUnder(string $file, array $environment): array
    {
        $saved = [];

        foreach ($environment as $key => $value) {
            $saved[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);

            if ($value !== null) {
                $_ENV[$key] = $_SERVER[$key] = $value;
                putenv($key.'='.$value);
            }
        }

        try {
            return require config_path($file.'.php');
        } finally {
            foreach ($saved as $key => [$env, $server, $process]) {
                unset($_ENV[$key], $_SERVER[$key]);

                if ($env !== null) {
                    $_ENV[$key] = $env;
                }

                if ($server !== null) {
                    $_SERVER[$key] = $server;
                }

                putenv($process === false ? $key : $key.'='.$process);
            }
        }
    }
}
