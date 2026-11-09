<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Media\Contracts\MediaManagerInterface;
use Versolect\Domains\Routing\Strategies\QueryStrategy;
use Versolect\Domains\Translation\Contracts\ContentReferencesInterface;
use Versolect\Frontend\PathResolver;

/**
 * Prepares copied text for another language: internal links, blocks and the
 * texts of images change to their translation if there is one.
 */
final class ContentReferences implements ContentReferencesInterface
{
    public function __construct(
        private BlockReferences $blocks,
        private PathResolver $paths,
        private MediaManagerInterface $media
    ) {
    }

    public function translate(string $content, string $languageCode): string
    {
        $content = $this->images($this->links($content, $languageCode), $languageCode);

        if (!has_blocks($content)) {
            return $content;
        }

        $blocks = parse_blocks($content);
        $translated = $this->captions($this->blocks->translate($blocks, $languageCode), $languageCode);

        // Leave the exact text alone when nothing changed.
        return $translated === $blocks ? $content : serialize_blocks($translated);
    }

    /**
     * A single link outside of any text.
     */
    public function link(string $url, string $languageCode): string
    {
        $tags = new \WP_HTML_Tag_Processor($this->links('<a href="' . esc_attr($url) . '"></a>', $languageCode));

        return $tags->next_tag('a') ? (string) $tags->get_attribute('href') : $url;
    }

    private function links(string $content, string $language): string
    {
        $targets = [];
        $ids = ['post' => [], 'term' => []];
        $tags = new \WP_HTML_Tag_Processor($content);

        for ($i = 0; $tags->next_tag('a'); $i++) {
            $target = $this->target($tags);

            if ($target !== null) {
                $targets[$i] = $target;
                $ids[$target['type']][] = $target['id'];
            }
        }

        $translations = $targets === [] ? $ids : $this->blocks->find($ids, $language);
        $tags = new \WP_HTML_Tag_Processor($content);

        for ($i = 0; $targets !== [] && $tags->next_tag('a'); $i++) {
            $target = $targets[$i] ?? null;
            $id = $target === null ? null : ($translations[$target['type']][$target['id']] ?? null);

            if ($target === null || $id === null) {
                continue;
            }

            $tags->set_attribute('href', self::withSuffix(
                BlockReferences::describe($target['type'], $id)['url'],
                (string) $tags->get_attribute('href')
            ));

            if ($tags->get_attribute('data-id') !== null) {
                $tags->set_attribute('data-id', (string) $id);
            }
        }

        return $tags->get_updated_html();
    }

    /**
     * What a link leads to on this site.
     *
     * @return array{type: 'post'|'term', id: int}|null
     */
    private function target(\WP_HTML_Tag_Processor $tag): ?array
    {
        $href = $tag->get_attribute('href');

        if (!is_string($href) || $href === '' || $href[0] === '#') {
            return null;
        }

        // The block editor notes what a link was made for.
        $id = (int) $tag->get_attribute('data-id');
        $type = (string) $tag->get_attribute('data-type');

        if ($id > 0 && ($isTerm = taxonomy_exists($type)) !== post_type_exists($type)) {
            return ['type' => $isTerm ? 'term' : 'post', 'id' => $id];
        }

        if (str_starts_with($href, '/') && !str_starts_with($href, '//')) {
            $href = (string) preg_replace('~(?<=[^/:])/.*$~', '', home_url()) . $href;
        }

        // Files are no pages.
        if (preg_match('~\.[a-z0-9]{2,5}$~i', (string) wp_parse_url($href, PHP_URL_PATH)) === 1) {
            return null;
        }

        $id = $this->paths->postId($href);

        return $id > 0 ? ['type' => 'post', 'id' => $id] : null;
    }

    private function images(string $content, string $language): string
    {
        $tags = new \WP_HTML_Tag_Processor($content);

        while ($tags->next_tag('img')) {
            if (preg_match('~\bwp-image-(\d+)\b~', (string) $tags->get_attribute('class'), $match) !== 1) {
                continue;
            }

            $id = (int) $match[1];
            $alt = $this->media->getAltText($id, $language);
            $original = get_post_meta($id, '_wp_attachment_image_alt', true);

            // A text written for this page stays.
            if ($alt !== '' && is_string($original) && $original !== '' && $tags->get_attribute('alt') === $original) {
                $tags->set_attribute('alt', $alt);
            }
        }

        return $tags->get_updated_html();
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @return array<int, array<string, mixed>>
     */
    private function captions(array $blocks, string $language): array
    {
        foreach ($blocks as $i => $block) {
            $id = (int) ($block['attrs']['id'] ?? 0);

            if ($id > 0 && in_array($block['blockName'], ['core/image', 'core/video', 'core/audio'], true)) {
                $original = (string) get_post_field('post_excerpt', $id, 'raw');
                $caption = $this->media->getCaption($id, $language);

                if ($original !== '' && $caption !== '') {
                    $blocks[$i]['innerContent'] = array_map(
                        static fn (?string $html): ?string => $html === null ? null : str_replace(
                            ">{$original}</figcaption>",
                            ">{$caption}</figcaption>",
                            $html
                        ),
                        $block['innerContent']
                    );
                }
            }

            if (!empty($block['innerBlocks'])) {
                $blocks[$i]['innerBlocks'] = $this->captions($block['innerBlocks'], $language);
            }
        }

        return $blocks;
    }

    /**
     * Keep the query string and the fragment of the original link.
     */
    private static function withSuffix(string $url, string $original): string
    {
        parse_str((string) wp_parse_url($original, PHP_URL_QUERY), $args);
        // Arguments that named the page itself.
        $args = get_option('permalink_structure') === ''
            ? []
            : array_diff_key($args, array_flip([QueryStrategy::PARAM, 'p', 'page_id']));
        $fragment = (string) wp_parse_url($original, PHP_URL_FRAGMENT);

        return ($args === [] ? $url : add_query_arg(urlencode_deep($args), $url))
            . ($fragment === '' ? '' : '#' . $fragment);
    }
}
