<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Content\ContentList;
use Versolect\Content\Coverage;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Jobs\Handlers\ResyncHandler;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;

/**
 * Languages and translations of posts and terms.
 */
final class ContentCommand
{
    public function __construct(
        private ContentTranslationService $content,
        private ContentList $list,
        private Coverage $coverage,
        private TranslationRepositoryInterface $repository,
        private Scheduler $scheduler
    ) {
    }

    /**
     * List posts or terms with their translations.
     *
     * ## OPTIONS
     *
     * [--type=<type>]
     * : What to list.
     * ---
     * default: post
     * options:
     *   - post
     *   - term
     * ---
     *
     * [--subtype=<name>]
     * : Only this post type or taxonomy.
     *
     * [--lang=<code>]
     * : Only content in this language.
     *
     * [--missing=<code>]
     * : Only content without a translation into this language.
     *
     * [--drafts=<code>]
     * : Only originals whose translation into this language is a draft.
     *
     * [--outdated=<code>]
     * : Only originals that were changed after their translation into this language.
     *
     * [--originals]
     * : Leave out translations.
     *
     * [--search=<text>]
     * : Only titles that contain this text.
     *
     * [--page=<number>]
     * : Page of the list, with 100 entries each.
     * ---
     * default: 1
     * ---
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - csv
     *   - json
     *   - yaml
     *   - ids
     *   - count
     * ---
     *
     * ## EXAMPLES
     *
     *     wp versolect content translate $(wp versolect content list --missing=de --format=ids) --lang=de
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function list(array $args, array $assoc): void
    {
        $this->attempt(function () use ($assoc): void {
            $result = $this->list->find($assoc['type'] ?? 'post', [
                'subtype' => $assoc['subtype'] ?? null,
                'lang' => $assoc['lang'] ?? null,
                'missing' => $assoc['missing'] ?? null,
                'drafts' => $assoc['drafts'] ?? null,
                'outdated' => $assoc['outdated'] ?? null,
                'originals' => !empty($assoc['originals']),
                'search' => $assoc['search'] ?? null,
            ], (int) ($assoc['page'] ?? 1), 100);
            $format = $assoc['format'] ?? 'table';

            if ($format === 'ids') {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- IDs for the shell.
                echo implode(' ', array_column($result['items'], 'objectId'));

                return;
            }

            if ($format === 'count') {
                \WP_CLI::line((string) $result['total']);

                return;
            }

            \WP_CLI\Utils\format_items($format, array_map(static fn (array $item): array => [
                'id' => $item['objectId'],
                'subtype' => $item['subtype'],
                'title' => $item['title'],
                'status' => $item['status'],
                'lang' => $item['language'],
                'translations' => implode(' ', array_map(
                    static fn (string $code, int $id): string => "{$code}:{$id}",
                    array_keys($item['translations']),
                    $item['translations']
                )),
            ], $result['items']), ['id', 'subtype', 'title', 'status', 'lang', 'translations']);
        });
    }

    /**
     * Create missing translations as drafts.
     *
     * ## OPTIONS
     *
     * <id>...
     * : Posts or terms.
     *
     * [--type=<type>]
     * : What the ids are.
     * ---
     * default: post
     * options:
     *   - post
     *   - term
     * ---
     *
     * [--lang=<codes>]
     * : Languages, separated by commas. Default: all.
     *
     * [--empty]
     * : Do not copy the text of the original.
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $assoc
     */
    public function translate(array $args, array $assoc): void
    {
        $this->attempt(function () use ($args, $assoc): void {
            $created = 0;

            foreach ($args as $id) {
                $new = $this->content->createMissing(
                    (string) ($assoc['type'] ?? 'post'),
                    (int) $id,
                    self::names($assoc['lang'] ?? ''),
                    empty($assoc['empty']) ? null : false
                );
                $created += count($new);

                foreach ($new as $code => $newId) {
                    \WP_CLI::line("{$id} -> {$code}: {$newId}");
                }
            }

            \WP_CLI::success("{$created} translation(s) created.");
        });
    }

    /**
     * Set the language of a post or term.
     *
     * ## OPTIONS
     *
     * <code>
     * : Language.
     *
     * <id>...
     * : Posts or terms.
     *
     * [--type=<type>]
     * : What the ids are.
     * ---
     * default: post
     * options:
     *   - post
     *   - term
     * ---
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function language(array $args, array $assoc): void
    {
        $this->attempt(function () use ($args, $assoc): void {
            $code = (string) array_shift($args);

            foreach ($args as $id) {
                $this->content->setLanguage($assoc['type'] ?? 'post', (int) $id, $code);
            }

            \WP_CLI::success(sprintf('%d item(s) are in "%s" now.', count($args), strtolower($code)));
        });
    }

    /**
     * Make existing content a translation of another one.
     *
     * ## OPTIONS
     *
     * <original>
     * : Id of the original.
     *
     * <translation>
     * : Id of the translation.
     *
     * <code>
     * : Language of the translation.
     *
     * [--type=<type>]
     * : What the ids are.
     * ---
     * default: post
     * options:
     *   - post
     *   - term
     * ---
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function link(array $args, array $assoc): void
    {
        $this->attempt(function () use ($args, $assoc): void {
            $this->content->link($assoc['type'] ?? 'post', (int) $args[0], (int) $args[1], $args[2]);
            \WP_CLI::success("#{$args[1]} is a translation of #{$args[0]} now.");
        });
    }

    /**
     * Take content out of its group of translations. It keeps its language.
     *
     * ## OPTIONS
     *
     * <id>...
     * : Posts or terms.
     *
     * [--type=<type>]
     * : What the ids are.
     * ---
     * default: post
     * options:
     *   - post
     *   - term
     * ---
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function unlink(array $args, array $assoc): void
    {
        $this->attempt(function () use ($args, $assoc): void {
            foreach ($args as $id) {
                $this->content->unlink($assoc['type'] ?? 'post', (int) $id);
            }

            \WP_CLI::success(sprintf('%d item(s) unlinked.', count($args)));
        });
    }

    /**
     * Keep translations identical to their original.
     *
     * ## OPTIONS
     *
     * <id>...
     * : Translated posts.
     *
     * [--off]
     * : Stop doing so.
     *
     * @param list<string>             $args
     * @param array<string, bool|null> $assoc
     */
    public function mirror(array $args, array $assoc): void
    {
        $this->attempt(function () use ($args, $assoc): void {
            foreach ($args as $id) {
                $this->content->setMirror((int) $id, empty($assoc['off']));
            }

            \WP_CLI::success(sprintf('%d translation(s) changed.', count($args)));
        });
    }

    /**
     * Apply the synchronization settings to existing translations.
     *
     * ## OPTIONS
     *
     * [<id>...]
     * : Posts or terms.
     *
     * [--type=<type>]
     * : What the ids are.
     * ---
     * default: post
     * options:
     *   - post
     *   - term
     * ---
     *
     * [--all]
     * : Everything, in the background. See "wp versolect job run".
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $assoc
     */
    public function resync(array $args, array $assoc): void
    {
        if ($args === [] && empty($assoc['all'])) {
            \WP_CLI::error('Name posts or terms, or use --all.');
        }

        $this->attempt(function () use ($args, $assoc): void {
            if (!empty($assoc['all'])) {
                $count = ResyncHandler::all($this->repository, $this->scheduler);
                \WP_CLI::success("{$count} group(s) of translations queued.");

                return;
            }

            $count = 0;

            foreach ($args as $id) {
                $count += $this->content->resyncForObject((string) ($assoc['type'] ?? 'post'), (int) $id);
            }

            \WP_CLI::success("{$count} translation(s) synchronized.");
        });
    }

    /**
     * Show how much is translated into each language.
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - csv
     *   - json
     *   - yaml
     * ---
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function stats(array $args, array $assoc): void
    {
        \WP_CLI\Utils\format_items(
            $assoc['format'] ?? 'table',
            $this->coverage->report()['coverage'],
            ['code', 'name', 'translated', 'drafts', 'outdated', 'total', 'percent']
        );
    }

    /**
     * @return list<string>
     */
    private static function names(string|bool $list): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $list))));
    }

    private function attempt(callable $operation): void
    {
        try {
            $operation();
        } catch (DomainException $e) {
            \WP_CLI::error($e->getMessage());
        }
    }
}
