<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Settings\Entities\Settings;
use Versolect\Domains\Settings\Services\SettingsManager;

/**
 * Reads and changes the settings.
 */
final class SettingCommand
{
    public function __construct(private SettingsManager $settings)
    {
    }

    /**
     * Show all settings.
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
     * ---
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function list(array $args, array $assoc): void
    {
        $rows = [];

        foreach ($this->settings->get()->toArray() as $key => $value) {
            $rows[] = ['key' => $key, 'value' => self::text($value)];
        }

        \WP_CLI\Utils\format_items($assoc['format'] ?? 'table', $rows, ['key', 'value']);
    }

    /**
     * Show one setting.
     *
     * ## OPTIONS
     *
     * <key>
     * : Name of the setting.
     *
     * @param list<string> $args
     */
    public function get(array $args): void
    {
        self::assertKey($args[0]);
        \WP_CLI::line(self::text($this->settings->get()->toArray()[$args[0]] ?? null));
    }

    /**
     * Change a setting.
     *
     * ## OPTIONS
     *
     * <key>
     * : Name of the setting.
     *
     * <value>
     * : New value. Separate the entries of a list by commas; write objects as JSON.
     *
     * ## EXAMPLES
     *
     *     wp versolect setting set sync taxonomies,thumbnail,meta
     *     wp versolect setting set slugs '{"post:product": {"de": "produkt"}}'
     *
     * @param list<string> $args
     */
    public function set(array $args): void
    {
        [$key, $text] = $args;
        self::assertKey($key);
        $schema = Settings::schema()[$key];
        $value = match ($schema['type']) {
            'boolean' => self::boolean($text),
            'array' => str_starts_with(trim($text), '[')
                ? json_decode($text, true)
                : array_values(array_filter(array_map('trim', explode(',', $text)))),
            'object' => json_decode($text, true),
            default => $text,
        };
        $isValid = rest_validate_value_from_schema($value, $schema, $key);

        if (is_wp_error($isValid)) {
            \WP_CLI::error($isValid->get_error_message());
        }

        try {
            $new = $this->settings->update([$key => $value])->toArray()[$key];
        } catch (DomainException $e) {
            \WP_CLI::error($e->getMessage());
        }

        \WP_CLI::success(sprintf('%s: %s', $key, self::text($new ?? null)));
    }

    public static function boolean(string $text): bool
    {
        $value = filter_var($text, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($value === null) {
            \WP_CLI::error(sprintf('"%s" is neither yes nor no.', $text));
        }

        return (bool) $value;
    }

    private static function assertKey(string $key): void
    {
        if (!isset(Settings::schema()[$key])) {
            \WP_CLI::error(sprintf('Unknown setting. There are: %s.', implode(', ', array_keys(Settings::schema()))));
        }
    }

    private static function text(mixed $value): string
    {
        return is_string($value)
            ? $value
            : (string) wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
