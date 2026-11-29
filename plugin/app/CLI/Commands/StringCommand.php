<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;

/**
 * Translates texts outside of posts and terms, such as the site title.
 */
final class StringCommand
{
    public function __construct(private StringManager $strings)
    {
    }

    /**
     * List strings and their translations.
     *
     * ## OPTIONS
     *
     * [--search=<text>]
     * : Only strings that contain this text.
     *
     * [--context=<context>]
     * : Only strings of this context.
     *
     * [--lang=<code>]
     * : Show the translations into this language.
     *
     * [--status=<status>]
     * : State of the translation into --lang.
     * ---
     * options:
     *   - missing
     *   - outdated
     *   - translated
     * ---
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - csv
     *   - json
     *   - yaml
     *   - count
     * ---
     *
     * ## EXAMPLES
     *
     *     wp versolect string list --lang=de --status=missing
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function list(array $args, array $assoc): void
    {
        $lang = strtolower((string) ($assoc['lang'] ?? ''));

        if (isset($assoc['status']) && $lang === '') {
            \WP_CLI::error('--status needs --lang.');
        }

        $rows = array_map(static fn (array $string): array => [
            'context' => $string['context'],
            'name' => $string['name'],
            'value' => $string['value'],
            'translations' => $lang === ''
                ? implode(',', array_keys($string['translations']))
                : $string['translations'][$lang]['value'] ?? '',
        ], $this->strings->find($assoc));

        \WP_CLI\Utils\format_items(
            $assoc['format'] ?? 'table',
            $rows,
            ['context', 'name', 'value', 'translations']
        );
    }

    /**
     * Store the translation of a string. An empty value removes it.
     *
     * ## OPTIONS
     *
     * <context>
     * : Context of the string, see `wp versolect string list`.
     *
     * <name>
     * : Name of the string within its context.
     *
     * <lang>
     * : Code of the language.
     *
     * <value>
     * : The translation.
     *
     * ## EXAMPLES
     *
     *     wp versolect string set WordPress blogdescription de "Noch eine Website"
     *
     * @param array{0: string, 1: string, 2: string, 3: string} $args
     */
    public function set(array $args): void
    {
        [$context, $name, $lang, $value] = $args;

        try {
            $this->strings->save(TranslatableString::key($context, $name), $lang, $value);
        } catch (DomainException $e) {
            \WP_CLI::error($e->getMessage());
        }

        \WP_CLI::success(trim($value) === '' ? 'Translation removed.' : 'Translation stored.');
    }
}
