<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Media\Contracts\MediaManagerInterface;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Shows the alternative text, title, caption and description of media in the
 * language of the page. Without a translation the original text appears.
 */
final class MediaTexts
{
    private const ALT = '_wp_attachment_image_alt';

    private bool $isRaw = false;

    public function __construct(private Router $router, private MediaManagerInterface $media)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('get_post_metadata', [$this, 'alt'], 10, 3);
        $wp->addFilter('wp_content_img_tag', [$this, 'imageInText'], 10, 3);
        $wp->addFilter('wp_get_attachment_caption', [$this, 'caption'], 10, 2);
        $wp->addFilter('the_title', [$this, 'title'], 10, 2);
        $wp->addAction('pre_get_posts', [$this, 'prepare']);
        $wp->addFilter('the_posts', [$this, 'posts']);
    }

    public function alt(mixed $value, mixed $id, mixed $key): mixed
    {
        if ($key !== self::ALT || $value !== null || $this->isRaw || !$this->router->isFrontend()) {
            return $value;
        }

        $alt = $this->media->getAltText((int) $id, $this->router->current());

        return $alt === '' ? $value : [$alt];
    }

    /**
     * Text contains a copy of the alternative text. Replace it only if it still
     * is the general one, not a text written for this page.
     */
    public function imageInText(string $image, mixed $context, mixed $id): string
    {
        $alt = (int) $id > 0 && $this->router->isFrontend()
            ? $this->media->getAltText((int) $id, $this->router->current())
            : '';

        if ($alt === '') {
            return $image;
        }

        $this->isRaw = true;
        $original = get_post_meta((int) $id, self::ALT, true);
        $this->isRaw = false;
        $tag = new \WP_HTML_Tag_Processor($image);

        if (is_string($original) && $original !== '' && $tag->next_tag('img') && $tag->get_attribute('alt') === $original) {
            $tag->set_attribute('alt', $alt);
        }

        return $tag->get_updated_html();
    }

    public function caption(string $caption, int $id): string
    {
        $translation = $this->router->isFrontend() ? $this->media->getCaption($id, $this->router->current()) : '';

        return $translation === '' ? $caption : $translation;
    }

    public function title(string $title, mixed $id = 0): string
    {
        $translation = get_post_type((int) $id) === 'attachment' && $this->router->isFrontend()
            ? $this->media->getTitle((int) $id, $this->router->current())
            : '';

        return $translation === '' ? $title : esc_html($translation);
    }

    /**
     * Galleries read their images with get_posts(), which skips the_posts.
     */
    public function prepare(\WP_Query $query): void
    {
        if ((array) $query->get('post_type') === ['attachment'] && $this->router->isFrontend()) {
            $query->set('suppress_filters', false);
        }
    }

    /**
     * @param array<int, mixed>|null $posts
     * @return array<int, mixed>|null
     */
    public function posts(?array $posts): ?array
    {
        if ($posts === null || !$this->router->isFrontend()) {
            return $posts;
        }

        foreach ($posts as $i => $post) {
            if ($post instanceof \WP_Post && $post->post_type === 'attachment') {
                $texts = $this->media->all($post->ID, $this->router->current());
                $posts[$i] = new \WP_Post((object) array_merge((array) $post, array_filter([
                    'post_title' => $texts['title'],
                    'post_excerpt' => $texts['caption'],
                    'post_content' => $texts['description'],
                ], static fn (string $text): bool => $text !== '')));
            }
        }

        return $posts;
    }
}
