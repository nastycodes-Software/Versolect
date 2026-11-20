<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Core\Support\Paths;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Strings\Services\StringRegistry;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Translates options: the site title, the tagline, date formats and those
 * that plugins and themes name.
 */
final class OptionStrings
{
    public const CONTEXT = 'WordPress';
    private const CORE = ['blogname', 'blogdescription', 'date_format', 'time_format'];

    /** @var array<string, array{context: string, paths: list<string>}> */
    private array $options = [];
    private bool $isRaw = false;

    public function __construct(
        private StringManager $strings,
        private StringRegistry $registry,
        private Router $router
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        foreach (self::CORE as $option) {
            $this->add($option, [''], self::CONTEXT);
        }

        $wp->addAction('versolect_register_strings', [$this, 'collect']);
    }

    /**
     * @param list<string> $paths Texts inside of the option, see {@see Paths}.
     */
    public function add(string $option, array $paths, string $context): void
    {
        $isNew = !isset($this->options[$option]);
        $this->options[$option] = [
            'context' => $context,
            'paths' => array_values(array_unique([...$this->options[$option]['paths'] ?? [], ...$paths])),
        ];

        if ($isNew) {
            add_filter("option_{$option}", fn (mixed $value): mixed => $this->translate($option, $value), 20);
            add_filter("pre_update_option_{$option}", fn (mixed $value): mixed => $this->restore($option, $value), 20);
        }
    }

    public function collect(): void
    {
        foreach ($this->options as $option => ['context' => $context, 'paths' => $paths]) {
            $isCore = in_array($option, self::CORE, true);

            Paths::map($this->raw($option), $paths, function (
                string $text,
                string $path
            ) use (
                $option,
                $context,
                $isCore
            ): string {
                $this->registry->add(new TranslatableString(
                    $context,
                    self::name($option, $path),
                    // WordPress stores the site title and the tagline escaped.
                    $isCore ? wp_specialchars_decode($text, ENT_QUOTES) : $text,
                    str_contains($text, "\n"),
                    $isCore ? static fn (string $value): string => (string) sanitize_option($option, $value) : null,
                    // They belong to the settings of a language, see DateFormats.
                    !in_array($option, DateFormats::FIELDS, true)
                ));

                return $text;
            });
        }
    }

    private function translate(string $option, mixed $value): mixed
    {
        if ($this->isRaw || !$this->router->isFrontend()) {
            return $value;
        }

        ['context' => $context, 'paths' => $paths] = $this->options[$option];

        return Paths::map($value, $paths, fn (string $text, string $path): string => $this->strings->translate(
            $text,
            $context,
            self::name($option, $path)
        ));
    }

    /**
     * Code that reads an option on the front end, changes a part of it and
     * stores it again must not replace the original by its translation.
     */
    private function restore(string $option, mixed $value): mixed
    {
        if (!$this->router->isFrontend()) {
            return $value;
        }

        ['context' => $context, 'paths' => $paths] = $this->options[$option];
        $originals = [];
        Paths::map($this->raw($option), $paths, function (
            string $text,
            string $path
        ) use (
            $option,
            $context,
            &$originals
        ): string {
            $originals[$path] = [$this->strings->translate($text, $context, self::name($option, $path)), $text];

            return $text;
        });

        return Paths::map($value, $paths, static fn (string $text, string $path): string
            => ($originals[$path][0] ?? null) === $text ? $originals[$path][1] : $text);
    }

    /**
     * The option without its translation.
     */
    public function raw(string $option): mixed
    {
        $this->isRaw = true;

        try {
            return get_option($option);
        } finally {
            $this->isRaw = false;
        }
    }

    private static function name(string $option, string $path): string
    {
        return $path === '' ? $option : "{$option}.{$path}";
    }
}
