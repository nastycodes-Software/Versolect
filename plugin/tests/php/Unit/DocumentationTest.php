<?php

declare(strict_types=1);

namespace Versolect\Tests\Unit;

use Versolect\Tests\Support\Documentation;
use PHPUnit\Framework\TestCase;

/**
 * The documentation names what exists, and leaves nothing out.
 */
final class DocumentationTest extends TestCase
{
    public function test_examples_are_valid_php(): void
    {
        foreach (Documentation::all() as $file => $text) {
            foreach (Documentation::examples($text) as $code) {
                try {
                    token_get_all("<?php\n" . $code, TOKEN_PARSE);
                    $this->addToAssertionCount(1);
                } catch (\ParseError $e) {
                    self::fail("{$file}: {$e->getMessage()} in\n{$code}");
                }
            }
        }
    }

    public function test_links_lead_somewhere(): void
    {
        $files = Documentation::all();

        foreach ($files as $file => $text) {
            preg_match_all('/\]\((?!https?:)([^)#\s]*)(?:#([^)\s]+))?\)/', $text, $links, PREG_SET_ORDER);

            foreach ($links as $link) {
                $folder = dirname($file) === '.' ? '' : dirname($file) . '/';
                $target = $link[1] === '' ? $file : $folder . $link[1];
                self::assertFileExists(dirname(__DIR__, 4) . '/' . $target, "{$file} links to {$link[1]}");

                if (isset($link[2])) {
                    self::assertArrayHasKey($target, $files, "{$file} links to {$link[0]}");
                    self::assertContains($link[2], self::anchors($files[$target]), "{$file} links to {$link[0]}");
                }
            }
        }
    }

    public function test_functions_and_hooks_are_documented(): void
    {
        $code = '';

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/app')) as $file) {
            $code .= $file->getExtension() === 'php' ? file_get_contents($file->getPathname()) : '';
        }

        $names = self::found('/^    function (versolect_\w+)/m', (string) file_get_contents(dirname(__DIR__, 3) . '/app/functions.php'));
        $names = [...$names, ...self::found('/(?:apply_filters|applyFilters|do_action|doAction)\(\s*\'(versolect_\w+)\'/', $code)];
        $documented = self::found('/\b(versolect_\w+)[`(]/', Documentation::all()['docs/PHP-API.md']);
        sort($names);

        self::assertGreaterThan(30, count($names));
        self::assertSame([], array_values(array_diff($names, $documented)), 'not documented');
        self::assertSame([], array_values(array_diff($documented, $names)), 'documented, but does not exist');
    }

    /** @return list<string> */
    private static function anchors(string $text): array
    {
        // A "#" in an example is a comment, not a heading.
        $text = (string) preg_replace('/^```.*?^```$/ms', '', $text);

        return array_map(
            static fn (string $title): string
                => str_replace(' ', '-', (string) preg_replace('/[^\w\- ]/', '', strtolower($title))),
            self::found('/^#+ (.+)$/m', $text)
        );
    }

    /** @return list<string> */
    private static function found(string $pattern, string $text): array
    {
        preg_match_all($pattern, $text, $matches);

        return array_values(array_unique($matches[1]));
    }
}
