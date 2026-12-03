<?php
declare(strict_types=1);

namespace CMS\Core;

final class EnvLoader
{
    public static function load(string $envFile): void
    {
        if (! file_exists($envFile)) {
            return;
        }

        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);

            if (! getenv($key)) {
                putenv("$key=$value");
            }
        }
    }
}
