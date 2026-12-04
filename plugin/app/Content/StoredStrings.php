<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringRegistry;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Remembers strings that were made for Polylang or WPML. Plugins register them
 * at any time, often on admin pages only, so they are not there when somebody
 * opens the list of strings. Those that nobody has registered for a long time
 * disappear from the list; their translations stay.
 */
final class StoredStrings
{
    public const OPTION = 'versolect_stored_strings';
    private const REFRESH = WEEK_IN_SECONDS;
    private const EXPIRES = 60 * DAY_IN_SECONDS;

    /** @var array<string, array{context: string, name: string, value: string, multiline: bool}> */
    private array $seen = [];

    public function __construct(private StringRegistry $registry)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addAction('versolect_register_strings', [$this, 'collect']);
        $wp->addAction('shutdown', [$this, 'save']);
    }

    public function add(string $context, string $name, string $value, bool $isMultiline = false): void
    {
        $string = new TranslatableString($context, $name, $value, $isMultiline);
        $this->registry->add($string);

        if (trim($value) !== '') {
            $this->seen[$string->key] = [
                'context' => $context,
                'name' => $name,
                'value' => $value,
                'multiline' => $isMultiline,
            ];
        }
    }

    public function remove(string $context, string $name): void
    {
        $key = TranslatableString::key($context, $name);
        $stored = $this->stored();
        unset($this->seen[$key]);

        if (isset($stored[$key])) {
            unset($stored[$key]);
            update_option(self::OPTION, $stored, false);
        }
    }

    public function collect(): void
    {
        foreach ($this->seen + $this->stored() as $string) {
            $this->registry->add(new TranslatableString(
                $string['context'],
                $string['name'],
                $string['value'],
                $string['multiline']
            ));
        }
    }

    /**
     * Visitors never cause this to write anything.
     */
    public function save(): void
    {
        if ($this->seen === [] || !((defined('WP_CLI') && WP_CLI) || (is_admin() && current_user_can('edit_posts')))) {
            return;
        }

        $now = time();
        $stored = $this->stored();
        $new = [];

        foreach ($this->seen as $key => $string) {
            $old = $stored[$key] ?? null;
            $isFresh = $old !== null && $old['seen'] > $now - self::REFRESH
                && $string === array_diff_key($old, ['seen' => true]);
            $new[$key] = $isFresh ? $old : $string + ['seen' => $now];
        }

        $new += array_filter($stored, static fn (array $string): bool => $string['seen'] > $now - self::EXPIRES);

        // Loose: the order does not matter.
        if ($new != $stored) {
            update_option(self::OPTION, $new, false);
        }
    }

    /**
     * @return array<string, array{context: string, name: string, value: string, multiline: bool, seen: int}>
     */
    private function stored(): array
    {
        $stored = get_option(self::OPTION);

        return is_array($stored) ? $stored : [];
    }
}
