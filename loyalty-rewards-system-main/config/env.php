<?php
declare(strict_types=1);

if (!function_exists('load_env')) {
    function load_env(?string $path = null): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }

        $envFile = $path ?? dirname(__DIR__) . '/.env';
        if (!is_file($envFile) || !is_readable($envFile)) {
            $loaded = true;
            return;
        }

        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            $loaded = true;
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            if (!str_contains($trimmed, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $trimmed, 2);
            $key = trim($key);
            $value = trim($value);

            // Strip matching single or double quotes
            if (
                strlen($value) >= 2 &&
                (($value[0] === '"' && $value[-1] === '"') ||
                 ($value[0] === "'" && $value[-1] === "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            if ($key !== '') {
                $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
        }

        $loaded = true;
    }

    function env(string $key, mixed $default = null): mixed
    {
        load_env();
        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }
        $val = getenv($key);
        return $val === false ? $default : $val;
    }
}