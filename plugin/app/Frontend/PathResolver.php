<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\WordPress\LanguageSql;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Finds the content a path means when several languages use the same slug.
 *
 * WordPress resolves paths of pages without any filter, so they are turned into
 * ids here. Slugs of posts and terms are left to {@see QueryFilter}.
 */
final class PathResolver
{
    public function __construct(
        private Router $router,
        private SettingsManager $settings,
        private ContentLanguage $language,
        private LanguageSql $sql,
        private Database $db
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('request', [$this, 'resolve']);
        $wp->addFilter('url_to_postid', [$this->router, 'internal']);
        $wp->addFilter('oembed_request_post_id', [$this, 'forUrl'], 10, 2);
    }

    /**
     * @param array<string, mixed> $vars Query variables of the request.
     * @return array<string, mixed>
     */
    public function resolve(array $vars): array
    {
        if (!$this->router->isFrontend()) {
            return $vars;
        }

        $isPage = isset($vars['pagename']);
        $type = $isPage ? 'page' : ($vars['post_type'] ?? null);
        $path = $isPage ? $vars['pagename'] : ($vars['name'] ?? null);

        if (
            !is_string($path)
            || !is_string($type)
            || !is_post_type_hierarchical($type)
            || !in_array($type, $this->settings->get()->enabledPostTypes, true)
        ) {
            return $vars;
        }

        $language = $this->router->current();
        // WordPress has just looked this up itself, so it is cached.
        $found = get_page_by_path($path, OBJECT, $type);

        if ($found instanceof \WP_Post && $this->language->of('post', $found->ID) === $language) {
            return $vars;
        }

        $id = $this->find($path, $type, $language);

        if ($id !== null) {
            unset($vars['pagename'], $vars['name'], $vars[(string) get_post_type_object($type)?->query_var]);

            return $vars + ($isPage ? ['page_id' => $id] : ['p' => $id]);
        }

        // A page in another language must not hide a post in this one.
        if (
            $isPage
            && trim((string) get_option('permalink_structure'), '/') === '%postname%'
            && $this->find($path, 'post', $language) !== null
        ) {
            unset($vars['pagename']);
            $vars['name'] = $path;
        }

        return $vars;
    }

    /**
     * The post a URL of this site leads to, or 0.
     */
    public function postId(string $url): int
    {
        return $this->router->isOwnUrl($url) ? $this->forUrl(url_to_postid($url), $url) : 0;
    }

    /**
     * Correct a post WordPress found for a URL without knowing the language.
     */
    public function forUrl(int $postId, string $url): int
    {
        $post = $postId > 0 ? get_post($postId) : null;
        $language = $this->router->languageOf($url);

        if (!($post instanceof \WP_Post) || $this->language->of('post', $postId) === $language) {
            return $postId;
        }

        $path = is_post_type_hierarchical($post->post_type) ? (string) get_page_uri($post) : $post->post_name;

        return $this->find($path, $post->post_type, $language) ?? $postId;
    }

    /**
     * Content with exactly this path in one language.
     */
    private function find(string $path, string $postType, string $language): ?int
    {
        $slugs = array_map(
            'sanitize_title_for_query',
            explode('/', trim(str_replace('%2F', '/', rawurlencode(rawurldecode($path))), '/'))
        );
        $rows = $this->db->select(
            "SELECT p.ID FROM {$this->db->table('posts')} p {$this->sql->join('post', 'p.ID')}
             WHERE p.post_name = %s AND p.post_type = %s AND {$this->sql->matches($language)}
             ORDER BY p.post_status = 'publish' DESC, p.ID",
            [array_pop($slugs), $postType]
        );

        foreach ($rows as $row) {
            if ($this->hasAncestors((int) $row['ID'], $slugs)) {
                return (int) $row['ID'];
            }
        }

        return null;
    }

    /**
     * @param list<string> $slugs From the top level down.
     */
    private function hasAncestors(int $id, array $slugs): bool
    {
        $ancestors = array_map(
            static fn (int $ancestor): string => (string) get_post_field('post_name', $ancestor),
            get_post_ancestors($id)
        );

        return array_reverse($ancestors) === $slugs;
    }
}
