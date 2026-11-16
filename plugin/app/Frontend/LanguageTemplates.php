<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Headers, footers and templates for one language. They have the name of the
 * original and the code of the language: "footer-de" replaces "footer" on
 * German pages. Without such a version the original is used.
 */
final class LanguageTemplates
{
    /**
     * WordPress adds names to these, so "page-it" can be the template of the
     * page "it" and must not become that of all Italian pages.
     */
    private const AMBIGUOUS = '/^(page|category|tag|author|taxonomy(-.+)?)$/D';

    /** @var array<string, bool> */
    private array $exists = [];

    public function __construct(private Router $router)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('render_block_data', [$this, 'replacePart']);

        $types = [
            'index', '404', 'archive', 'author', 'category', 'tag', 'taxonomy', 'date', 'home', 'frontpage', 'page',
            'paged', 'search', 'single', 'singular', 'attachment', 'embed', 'privacypolicy',
        ];

        foreach ($types as $type) {
            $wp->addFilter("{$type}_template_hierarchy", [$this, 'addTemplates']);
        }
    }

    /**
     * @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    public function replacePart(array $block): array
    {
        $slug = ($block['blockName'] ?? '') === 'core/template-part' ? $block['attrs']['slug'] ?? '' : '';

        if (!is_string($slug) || $slug === '' || !$this->router->isFrontend()) {
            return $block;
        }

        $name = $slug . '-' . $this->router->current();
        $id = ($block['attrs']['theme'] ?? get_stylesheet()) . '//' . $name;
        $this->exists[$id] ??= get_block_template($id, 'wp_template_part') !== null;

        if ($this->exists[$id]) {
            $block['attrs']['slug'] = $name;
        }

        return $block;
    }

    /**
     * @param array<mixed> $templates File names, the best one first.
     * @return array<mixed>
     */
    public function addTemplates(array $templates): array
    {
        if (!$this->router->isFrontend()) {
            return $templates;
        }

        $result = [];

        foreach ($templates as $template) {
            if (is_string($template) && preg_match('/^(.+?)(\.php)?$/Ds', $template, $match) === 1) {
                if (preg_match(self::AMBIGUOUS, $match[1]) !== 1) {
                    $result[] = $match[1] . '-' . $this->router->current() . ($match[2] ?? '');
                }
            }

            $result[] = $template;
        }

        return $result;
    }
}
