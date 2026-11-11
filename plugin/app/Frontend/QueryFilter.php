<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\Database\Database;
use Versolect\Infrastructure\WordPress\LanguageSql;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Limits posts, terms, comments and archives to one language.
 *
 * On the front end this is the language of the page. The query argument `lang`
 * chooses another language or, when empty, all of them; it works everywhere.
 * Content without a language counts as the default language.
 *
 * Look-ups by slug prefer the language of the page, because several languages
 * can share a slug. They still find content that exists in another one only.
 */
final class QueryFilter
{
    private const SCOPE = 'versolect_scope';
    private const PREFER = 'versolect_prefer';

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
        // Late, so themes and plugins have finished changing the query.
        $wp->addAction('pre_get_posts', [$this, 'preparePosts'], 1000);
        $wp->addFilter('posts_clauses', [$this, 'posts'], 10, 2);
        $wp->addFilter('terms_clauses', [$this, 'terms'], 10, 3);
        $wp->addAction('pre_get_comments', [$this, 'prepareComments'], 1000);
        $wp->addFilter('comments_clauses', [$this, 'comments'], 10, 2);
        $wp->addFilter('comment_feed_join', [$this, 'commentFeedJoin']);
        $wp->addFilter('comment_feed_where', [$this, 'feedWhere']);
        $wp->addFilter('getarchives_join', [$this, 'archivesJoin']);
        $wp->addFilter('getarchives_where', [$this, 'archivesWhere']);
        $wp->addFilter('option_sticky_posts', [$this, 'sticky']);

        foreach (['previous', 'next'] as $direction) {
            $wp->addFilter("get_{$direction}_post_join", [$this, 'adjacentJoin'], 10, 5);
            $wp->addFilter("get_{$direction}_post_where", [$this, 'adjacentWhere'], 10, 5);
        }
    }

    public function preparePosts(\WP_Query $query): void
    {
        $language = $query->query_vars['lang'] ?? null;

        if ($language === null) {
            // Queries for specific posts mean exactly those posts.
            if (!$this->router->isFrontend() || !empty($query->get('post__in'))) {
                return;
            }

            if ($query->is_singular()) {
                if ((string) $query->get('name') !== '' && (int) $query->get('p') === 0) {
                    $query->set(self::PREFER, $this->router->current());
                    $query->set('suppress_filters', false);
                }

                return;
            }

            $language = $this->router->current();
        }

        $types = array_filter((array) $query->get('post_type'));
        $enabled = $this->settings->get()->enabledPostTypes;

        if (
            !is_string($language)
            || $language === ''
            || ($types !== [] && !in_array('any', $types, true) && array_intersect($types, $enabled) === [])
        ) {
            return;
        }

        if ($types === ['wp_navigation'] && !isset($query->query_vars['lang'])) {
            // A menu in another language is better than none.
            $query->set(self::PREFER, $language);

            return;
        }

        $query->set(self::SCOPE, $language);
        // get_posts() would skip posts_clauses.
        $query->set('suppress_filters', false);
    }

    /**
     * @param array<string, string> $clauses
     * @return array<string, string>
     */
    public function posts(array $clauses, \WP_Query $query): array
    {
        $posts = $this->db->table('posts');
        $preferred = $query->get(self::PREFER);

        if (is_string($preferred) && $preferred !== '') {
            $clauses['join'] .= $this->sql->join('post', "{$posts}.ID");
            $clauses['orderby'] = $this->sql->matches($preferred) . ' DESC'
                . ($clauses['orderby'] === '' ? '' : ", {$clauses['orderby']}");

            if ($query->is_singular()) {
                $clauses['limits'] = 'LIMIT 1';
            }

            return $clauses;
        }

        $language = $query->get(self::SCOPE);

        if (is_string($language) && $language !== '') {
            $clauses['join'] .= $this->sql->join('post', "{$posts}.ID");
            $clauses['where'] .= ' AND ' . $this->sql->matchesOrUntranslated(
                $language,
                "{$posts}.post_type",
                $this->settings->get()->enabledPostTypes
            );
        }

        return $clauses;
    }

    /**
     * @param array<string, string> $clauses
     * @param array<int, string>    $taxonomies
     * @param array<string, mixed>  $args
     * @return array<string, string>
     */
    public function terms(array $clauses, array $taxonomies, array $args): array
    {
        $language = $args['lang'] ?? null;
        $enabled = $this->settings->get()->enabledTaxonomies;

        if ($language === null && !empty($args['slug'])) {
            return array_intersect($taxonomies, $enabled) !== [] && $this->router->isFrontend()
                ? $this->preferTerms($clauses)
                : $clauses;
        }

        if ($language === null) {
            // Look-ups of specific terms, e.g. those of a post.
            foreach (['include', 'object_ids', 'name', 'term_taxonomy_id'] as $key) {
                if (!empty($args[$key])) {
                    return $clauses;
                }
            }

            $language = $this->router->isFrontend() && ($args['get'] ?? '') !== 'all' ? $this->router->current() : '';
        }

        if (
            is_string($language)
            && $language !== ''
            && ($taxonomies === [] || array_intersect($taxonomies, $enabled) !== [])
        ) {
            $clauses['join'] .= $this->sql->join('term', 't.term_id');
            $clauses['where'] .= ' AND ' . $this->sql->matchesOrUntranslated($language, 'tt.taxonomy', $enabled);
        }

        return $clauses;
    }

    /**
     * @param array<string, string> $clauses
     * @return array<string, string>
     */
    private function preferTerms(array $clauses): array
    {
        $clauses['join'] .= $this->sql->join('term', 't.term_id');
        $first = 'ORDER BY ' . $this->sql->matches($this->router->current()) . ' DESC';

        if ($clauses['orderby'] === '') {
            $clauses['orderby'] = $first;
            // WordPress appends it even though it did not sort.
            $clauses['order'] = '';
        } else {
            $clauses['orderby'] = (string) preg_replace('~^ORDER BY~', $first . ',', $clauses['orderby']);
        }

        return $clauses;
    }

    public function prepareComments(\WP_Comment_Query $query): void
    {
        $vars = &$query->query_vars;

        foreach (['post_id', 'post__in', 'post_name', 'comment__in', 'parent', 'parent__in', 'post_author'] as $key) {
            if (!empty($vars[$key])) {
                return;
            }
        }

        if ($this->router->isFrontend()) {
            $vars[self::SCOPE] = $this->router->current();
            // The cache key of comment queries ignores the SQL.
            $vars['cache_domain'] = ($vars['cache_domain'] ?? 'core') . '-' . $vars[self::SCOPE];
        }
    }

    /**
     * @param array<string, string> $clauses
     * @return array<string, string>
     */
    public function comments(array $clauses, \WP_Comment_Query $query): array
    {
        $language = $query->query_vars[self::SCOPE] ?? '';

        if ($language !== '') {
            $clauses['join'] .= $this->sql->join('post', $this->db->table('comments') . '.comment_post_ID');
            $clauses['where'] .= ' AND ' . $this->sql->matches($language);
        }

        return $clauses;
    }

    public function commentFeedJoin(string $join): string
    {
        return $this->scopesFeed() ? $join . $this->sql->join('post', 'comment_post_ID') : $join;
    }

    public function feedWhere(string $where): string
    {
        return $this->scopesFeed()
            ? $where . ' AND ' . $this->sql->matches($this->router->current())
            : $where;
    }

    public function archivesJoin(string $join): string
    {
        return $this->router->isFrontend()
            ? $join . $this->sql->join('post', $this->db->table('posts') . '.ID')
            : $join;
    }

    public function archivesWhere(string $where): string
    {
        return $this->router->isFrontend()
            ? $where . ' AND ' . $this->sql->matchesOrUntranslated(
                $this->router->current(),
                $this->db->table('posts') . '.post_type',
                $this->settings->get()->enabledPostTypes
            )
            : $where;
    }

    /**
     * Previous and next post in the language of the given post.
     */
    public function adjacentJoin(string $join, mixed $same, mixed $excluded, mixed $taxonomy, \WP_Post $post): string
    {
        return $this->isTranslated($post) ? $join . $this->sql->join('post', 'p.ID') : $join;
    }

    public function adjacentWhere(string $where, mixed $same, mixed $excluded, mixed $taxonomy, \WP_Post $post): string
    {
        return $this->isTranslated($post)
            ? $where . ' AND ' . $this->sql->matches($this->language->of('post', $post->ID))
            : $where;
    }

    /**
     * WordPress loads sticky posts by id, so the list itself must be scoped.
     */
    public function sticky(mixed $ids): mixed
    {
        if (!is_array($ids) || $ids === [] || !$this->router->isFrontend()) {
            return $ids;
        }

        update_meta_cache('post', $ids);

        return array_values(array_filter(
            $ids,
            fn (mixed $id): bool => $this->language->of('post', (int) $id) === $this->router->current()
        ));
    }

    /**
     * Comment feeds of a single post name the post themselves.
     */
    private function scopesFeed(): bool
    {
        return $this->router->isFrontend() && !is_singular();
    }

    private function isTranslated(\WP_Post $post): bool
    {
        return $this->router->isFrontend()
            && in_array($post->post_type, $this->settings->get()->enabledPostTypes, true);
    }
}
