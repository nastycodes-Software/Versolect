<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Uses the translations of the static front page and of the posts page.
 */
final class StaticPages
{
    private bool $raw = false;

    public function __construct(private Router $router, private ContentTranslationService $content)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        foreach (['page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy'] as $option) {
            $wp->addFilter("option_{$option}", [$this, 'translate']);
        }
    }

    public function translate(mixed $id): mixed
    {
        if ($this->raw || (int) $id === 0 || !$this->router->isFrontend()) {
            return $id;
        }

        $translation = $this->content->getTranslations('post', (int) $id)[$this->router->current()]['objectId'] ?? 0;

        return $translation > 0 && get_post_status($translation) === 'publish' ? $translation : $id;
    }

    /**
     * Whether a page is the front page in its own language.
     */
    public function isFrontPage(int $pageId): bool
    {
        if (get_option('show_on_front') !== 'page') {
            return false;
        }

        $this->raw = true;
        $front = (int) get_option('page_on_front');
        $this->raw = false;

        return $front > 0 && (
            $pageId === $front
            || in_array($pageId, array_column($this->content->getTranslations('post', $front), 'objectId'), true)
        );
    }
}
