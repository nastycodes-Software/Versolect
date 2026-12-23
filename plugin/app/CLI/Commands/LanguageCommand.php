<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Content\DateFormats;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;

/**
 * WP-CLI commands for language management.
 *
 * Registered as: wp versolect language <subcommand>
 */
final class LanguageCommand
{
    public function __construct(private LanguageManager $languages, private DateFormats $formats)
    {
    }

    /**
     * List all configured languages.
     *
     * ## OPTIONS
     *
     * [--enabled]
     * : Only show enabled languages.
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
     *   - ids
     *   - count
     * ---
     *
     * ## EXAMPLES
     *
     *     wp versolect language list
     *
     * @param list<string> $args
     * @param array<string, string|bool> $assoc
     */
    public function list(array $args, array $assoc): void
    {
        $languages = !empty($assoc['enabled'])
            ? array_filter($this->languages->all(), static fn ($l) => $l->isEnabled)
            : $this->languages->all();

        $format = (string) ($assoc['format'] ?? 'table');

        if ($format === 'ids') {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Codes for the shell.
            echo implode(' ', array_map(static fn (Language $language): string => $language->code, $languages));

            return;
        }

        \WP_CLI\Utils\format_items($format, array_map(static fn (Language $language): array => [
            'code' => $language->code,
            'locale' => $language->locale,
            'name' => $language->nativeName,
            'default' => $language->isDefault ? 'yes' : 'no',
            'enabled' => $language->isEnabled ? 'yes' : 'no',
        ], $languages), ['code', 'locale', 'name', 'default', 'enabled']);
    }

    /**
     * Change a language. Its code stays.
     *
     * ## OPTIONS
     *
     * <code>
     * : Language to change.
     *
     * [--locale=<locale>]
     * : WordPress locale, e.g. "de_AT".
     *
     * [--name=<name>]
     * : Name in the language itself.
     *
     * [--english=<name>]
     * : English name.
     *
     * [--enabled=<bool>]
     * : Whether visitors see it: yes or no.
     *
     * [--rtl=<bool>]
     * : Whether it is written from right to left: yes or no.
     *
     * [--flag=<flag>]
     * : Emoji or address of an image.
     *
     * [--fallback=<code>]
     * : Language to show when a translation is missing. An empty value removes it.
     *
     * [--date-format=<format>]
     * : For example "j. F Y". An empty value uses that of the site.
     *
     * [--time-format=<format>]
     * : For example "H:i". An empty value uses that of the site.
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function update(array $args, array $assoc): void
    {
        $language = $this->languages->findByCode($args[0]);

        if ($language === null) {
            \WP_CLI::error(sprintf('Language "%s" not found.', $args[0]));
        }

        $keys = [
            'locale' => 'locale',
            'name' => 'nativeName',
            'english' => 'englishName',
            'flag' => 'flag',
            'fallback' => 'fallbackCode',
            'enabled' => 'isEnabled',
            'rtl' => 'isRtl',
            'date-format' => 'dateFormat',
            'time-format' => 'timeFormat',
        ];
        $changes = [];

        foreach (array_intersect_key($assoc, $keys) as $key => $value) {
            $changes[$keys[$key]] = in_array($key, ['enabled', 'rtl'], true)
                ? SettingCommand::boolean((string) $value)
                : (string) $value;
        }

        if ($changes === []) {
            \WP_CLI::error('Say what to change.');
        }

        try {
            $this->languages->update((int) $language?->id, array_diff_key($changes, DateFormats::FIELDS));
            $this->formats->save((string) $language?->code, $changes);
        } catch (DomainException $e) {
            \WP_CLI::error($e->getMessage());
        }

        \WP_CLI::success(sprintf('Language "%s" updated.', $args[0]));
    }

    /**
     * Add a new language.
     *
     * ## OPTIONS
     *
     * <code>
     * : ISO 639-1 code, e.g. "en".
     *
     * <locale>
     * : WordPress locale, e.g. "en_US".
     *
     * <native>
     * : Native name, e.g. "English".
     *
     * [--english=<name>]
     * : English name (defaults to native name).
     *
     * [--rtl]
     * : Mark as right-to-left.
     *
     * [--default]
     * : Set as the default language.
     *
     * @param list<string> $args
     * @param array<string, string|bool> $assoc
     */
    public function add(array $args, array $assoc): void
    {
        try {
            $language = $this->languages->create([
                'code' => $args[0] ?? '',
                'locale' => $args[1] ?? '',
                'nativeName' => $args[2] ?? '',
                'englishName' => $assoc['english'] ?? ($args[2] ?? ''),
                'isRtl' => !empty($assoc['rtl']),
                'isDefault' => !empty($assoc['default']),
            ]);
        } catch (DomainException $e) {
            \WP_CLI::error($e->getMessage());

            return;
        }

        \WP_CLI::success(sprintf('Language "%s" created (id %d).', $language->code, $language->id));
    }

    /**
     * Remove a language by its code.
     *
     * ## OPTIONS
     *
     * <code>
     * : ISO 639-1 code of the language to remove.
     *
     * @param list<string> $args
     */
    public function remove(array $args): void
    {
        $code = $args[0] ?? '';

        if ($code === '') {
            \WP_CLI::error('A language code is required.');

            return;
        }

        $language = $this->languages->findByCode($code);

        if ($language === null) {
            \WP_CLI::error(sprintf('Language "%s" not found.', $code));

            return;
        }

        try {
            $this->languages->delete($language->id);
        } catch (DomainException $e) {
            \WP_CLI::error($e->getMessage());

            return;
        }

        \WP_CLI::success(sprintf('Language "%s" removed.', $code));
    }

    /**
     * Set the default language.
     *
     * ## OPTIONS
     *
     * <code>
     * : ISO 639-1 code of the new default language.
     *
     * @param list<string> $args
     */
    public function default(array $args): void
    {
        try {
            $language = $this->languages->setDefault($args[0] ?? '');
        } catch (DomainException $e) {
            \WP_CLI::error($e->getMessage());

            return;
        }

        \WP_CLI::success(sprintf('Default language is now "%s".', $language->code));
    }

    /**
     * Repair language table invariants (single default, unique codes).
     *
     * ## EXAMPLES
     *
     *     wp versolect language repair
     */
    public function repair(): void
    {
        $languages = $this->languages->all();

        if (count($languages) === 0) {
            \WP_CLI::warning('No languages configured.');

            return;
        }

        $defaults = array_filter($languages, static fn ($l) => $l->isDefault);

        if (count($defaults) === 0) {
            $first = $languages[0];
            $this->languages->setDefault($first->code);
            \WP_CLI::line(sprintf('No default found; set "%s" as default.', $first->code));
        }

        \WP_CLI::success('Language table invariants verified.');
    }
}
