<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Translation\Services\ContentSync;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Passes changes of posts and terms on to their translations. WordPress reports
 * each kind of change separately, so only what really changed is copied, no
 * matter whether the editor, a plugin or WP-CLI changed it.
 */
final class LiveSync
{
    /** @var array<string, true> Objects being deleted, as "type:id". */
    private array $deleting = [];
    private bool $isDeletingTerm = false;

    public function __construct(private ContentSync $sync)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        foreach (['post', 'term'] as $type) {
            foreach (['added', 'updated', 'deleted'] as $event) {
                $wp->addAction(
                    "{$event}_{$type}_meta",
                    function (mixed $metaId, mixed $id, string $key) use ($type): void {
                        // Deleting a key everywhere reports the id 0.
                        if ((int) $id > 0 && !isset($this->deleting["{$type}:{$id}"])) {
                            $this->sync->metaChanged($type, (int) $id, $key);
                        }
                    },
                    10,
                    3
                );
            }
        }

        // The editor saves the meta and terms of a post after the post itself.
        $wp->addAction('wp_after_insert_post', function (int $id): void {
            $this->sync->columnsChanged('post', $id);
        });
        $wp->addAction('edited_term', function (int $id): void {
            $this->sync->columnsChanged('term', $id);
        });
        $wp->addAction('set_object_terms', [$this, 'terms'], 10, 4);

        foreach (['post_stuck', 'post_unstuck'] as $hook) {
            $wp->addAction($hook, function (int $id): void {
                $this->sync->stickyChanged($id);
            });
        }

        // Deleting an object also deletes its meta and takes it from its posts.
        // The translations keep theirs.
        $wp->addAction('before_delete_post', function (int $id): void {
            $this->deleting["post:{$id}"] = true;
        });
        $wp->addAction('after_delete_post', function (int $id): void {
            unset($this->deleting["post:{$id}"]);
        });
        $wp->addAction('pre_delete_term', function (int $id): void {
            $this->deleting["term:{$id}"] = true;
            $this->isDeletingTerm = true;
        });
        $wp->addAction('delete_term', function (int $id): void {
            unset($this->deleting["term:{$id}"]);
            $this->isDeletingTerm = false;
        });
    }

    public function terms(mixed $objectId, mixed $terms, mixed $termTaxonomyIds, string $taxonomy): void
    {
        // Taxonomies can also belong to users or links, whose ids mean nothing here.
        if (!$this->isDeletingTerm && is_object_in_taxonomy((string) get_post_type((int) $objectId), $taxonomy)) {
            $this->sync->termsChanged((int) $objectId, $taxonomy);
        }
    }
}
