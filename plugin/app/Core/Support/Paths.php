<?php

declare(strict_types=1);

namespace Versolect\Core\Support;

/**
 * Changes texts deep inside nested arrays. A path names them, for example
 * "footer.text", "slides.*.title" or "pt_*_title"; the empty path is the value
 * itself.
 */
final class Paths
{
    /**
     * @param list<string>                     $paths
     * @param callable(string, string): string $map   Receives a text and its exact path.
     */
    public static function map(mixed $value, array $paths, callable $map): mixed
    {
        foreach ($paths as $path) {
            $value = self::walk($value, $path === '' ? [] : explode('.', $path), $map, '');
        }

        return $value;
    }

    /**
     * @param list<string>                     $steps
     * @param callable(string, string): string $map
     */
    private static function walk(mixed $value, array $steps, callable $map, string $at): mixed
    {
        if ($steps === []) {
            return is_string($value) && trim($value) !== '' ? $map($value, $at) : $value;
        }

        if (!is_array($value)) {
            return $value;
        }

        $step = array_shift($steps);

        foreach (array_keys($value) as $key) {
            if (self::matches((string) $step, (string) $key)) {
                $value[$key] = self::walk($value[$key], $steps, $map, $at === '' ? (string) $key : "{$at}.{$key}");
            }
        }

        return $value;
    }

    private static function matches(string $step, string $key): bool
    {
        return $step === $key || $step === '*' || (
            str_contains($step, '*')
            && preg_match('~^' . str_replace('\*', '.*', preg_quote($step, '~')) . '$~Ds', $key) === 1
        );
    }
}
