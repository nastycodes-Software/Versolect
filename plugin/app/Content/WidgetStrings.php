<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Core\Support\Paths;
use Versolect\Domains\Exchange\Text\Segmenter;
use Versolect\Domains\Exchange\Text\Slot;
use Versolect\Domains\Exchange\Text\Translations;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Strings\Services\StringRegistry;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Translates titles and texts of widgets. Of block widgets only the texts
 * between the markup, one by one.
 */
final class WidgetStrings
{
    private const CONTEXT = 'Widgets';

    public function __construct(
        private StringManager $strings,
        private StringRegistry $registry,
        private Router $router,
        private Segmenter $segmenter,
        private LanguageManager $languages
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('widget_display_callback', [$this, 'translate'], 5, 2);
        $wp->addAction('versolect_register_strings', [$this, 'collect']);
    }

    public function translate(mixed $instance, \WP_Widget $widget): mixed
    {
        return $this->router->isFrontend() ? Paths::map(
            $instance,
            self::fields($widget->id_base),
            function (string $text, string $field) use ($widget): string {
                $name = "{$widget->id}.{$field}";
                $translated = $this->strings->translate($text, self::CONTEXT, $name);

                return $translated === $text && $widget->id_base === 'block'
                    ? $this->translateBlocks($text, $name)
                    : $translated;
            }
        ) : $instance;
    }

    public function collect(): void
    {
        foreach ((array) get_option('sidebars_widgets', []) as $sidebar => $ids) {
            // WordPress keeps the widgets of old themes. Without the area that
            // they are in, nobody sees them.
            if (!is_registered_sidebar((string) $sidebar) || !is_array($ids)) {
                continue;
            }

            foreach ($ids as $id) {
                if (!is_string($id) || preg_match('/^(.+)-(\d+)$/', $id, $match) !== 1) {
                    continue;
                }

                $instances = get_option("widget_{$match[1]}");

                Paths::map(
                    is_array($instances) ? $instances[(int) $match[2]] ?? null : null,
                    self::fields($match[1]),
                    function (string $text, string $field) use ($id, $match): string {
                        $name = "{$id}.{$field}";

                        if ($match[1] === 'block' && !$this->isTranslatedAsWhole($name)) {
                            $this->collectBlocks($text, $name);
                        } else {
                            $this->registry->add(new TranslatableString(self::CONTEXT, $name, $text, $field !== 'title'));
                        }

                        return $text;
                    }
                );
            }
        }
    }

    private function collectBlocks(string $content, string $name): void
    {
        foreach ($this->segmenter->text($content)->slots() as $slot) {
            $this->registry->add(new TranslatableString(self::CONTEXT, self::nameOf($slot, $name), self::html($slot)));
        }
    }

    private function translateBlocks(string $content, string $name): string
    {
        // Most languages have no translated texts, so do not even look for them.
        if (!$this->strings->hasTranslations($this->router->current())) {
            return $content;
        }

        $template = $this->segmenter->text($content);
        $translations = new Translations();

        foreach ($template->slots() as $slot) {
            $text = self::html($slot);
            $translated = $this->strings->translate($text, self::CONTEXT, self::nameOf($slot, $name));
            $other = $translated === $text ? null : $this->segmenter->line($translated)->slots()[0] ?? null;

            if ($other !== null) {
                $translations->set($slot, $other->source, $other);
            }
        }

        return $translations->count() === 0 ? $content : $template->render($translations);
    }

    /**
     * At first the markup was translated together with the texts. Who has done
     * so keeps it.
     */
    private function isTranslatedAsWhole(string $name): bool
    {
        foreach ($this->languages->all() as $language) {
            if ($this->strings->translation(self::CONTEXT, $name, $language->code) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * By its text and not by its position: a new paragraph must not get the
     * translation of another one.
     */
    private static function nameOf(Slot $slot, string $name): string
    {
        return $name . '.' . substr(md5($slot->source), 0, 12);
    }

    private static function html(Slot $slot): string
    {
        return $slot->withMode(Slot::HTML)->render(new Translations());
    }

    /**
     * @return list<string>
     */
    private static function fields(string $widget): array
    {
        return array_values((array) apply_filters('versolect_widget_fields', ['title', 'text', 'content'], $widget));
    }
}
