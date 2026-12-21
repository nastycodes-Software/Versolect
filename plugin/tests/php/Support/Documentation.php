<?php

declare(strict_types=1);

namespace Versolect\Tests\Support;

/**
 * The files in docs/ and the examples in them.
 */
final class Documentation
{
    /**
     * @return array<string, string> File name => text.
     */
    public static function all(): array
    {
        $root = dirname(__DIR__, 4);
        $files = [$root . '/README.md', $root . '/CONTRIBUTING.md', ...glob($root . '/docs/*.md') ?: []];

        return array_combine(
            array_map(static fn (string $file): string => substr($file, strlen($root) + 1), $files),
            array_map(static fn (string $file): string => (string) file_get_contents($file), $files)
        );
    }

    /**
     * @return list<string> The PHP examples of a file, without an opening tag.
     */
    public static function examples(string $text): array
    {
        preg_match_all('/^```php\n(.*?)^```$/ms', $text, $matches);

        return array_map(static fn (string $code): string => (string) preg_replace('/^<\?php\s*/', '', $code), $matches[1]);
    }
}
