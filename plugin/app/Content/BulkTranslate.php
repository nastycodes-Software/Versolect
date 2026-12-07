<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Jobs\Handlers\TranslateHandler;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Bulk actions in the lists of posts and terms that create missing
 * translations. WordPress checks the nonce of the list before it calls them.
 */
final class BulkTranslate
{
    private const ACTION = 'versolect_translate_';
    private const AI = 'versolect_ai_';
    private const EXPORT = 'versolect_export';
    private const RESULT = 'versolect_translated';
    private const QUEUED = 'versolect_queued';
    /** More new translations than this are created in the background. */
    private const DIRECT = 20;

    public function __construct(
        private LanguageManager $languages,
        private SettingsManager $settings,
        private ContentTranslationService $content,
        private Access $access,
        private Scheduler $scheduler,
        private AiDrafts $ai
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $settings = $this->settings->get();

        foreach (['post' => $settings->enabledPostTypes, 'term' => $settings->enabledTaxonomies] as $type => $names) {
            foreach ($names as $name) {
                $wp->addFilter(
                    "bulk_actions-edit-{$name}",
                    fn (array $actions): array => $this->offer($actions, $type)
                );
                $wp->addFilter(
                    "handle_bulk_actions-edit-{$name}",
                    fn (string $url, string $action, array $ids): string => $this->handle($type, $url, $action, $ids),
                    10,
                    3
                );
            }
        }

        $wp->addAction('admin_notices', [$this, 'report']);
        $wp->addFilter('removable_query_args', static fn (array $args): array => [...$args, self::RESULT, self::QUEUED]);
    }

    /**
     * @param array<string, mixed> $actions
     * @return array<string, mixed>
     */
    private function offer(array $actions, string $objectType): array
    {
        $languages = $this->languages->all();

        if (count($languages) < 2) {
            return $actions;
        }

        $group = [self::ACTION . 'all' => __('All missing languages', 'versolect')];

        foreach ($languages as $language) {
            $group[self::ACTION . $language->code] = $language->nativeName;
        }

        $actions += [__('Translate into', 'versolect') => $group];

        // Terms have no drafts, so nobody could check the result first.
        if ($objectType === 'post' && $this->ai->isEnabled()) {
            $actions[__('Draft with AI', 'versolect')] = array_combine(
                array_map(
                    static fn (string $key): string => self::AI . substr($key, strlen(self::ACTION)),
                    array_keys($group)
                ),
                $group
            );
        }

        // The files are made on a page for administrators.
        return current_user_can('manage_options')
            ? $actions + [self::EXPORT => __('Export for translators', 'versolect')]
            : $actions;
    }

    /**
     * @param array<mixed> $ids
     */
    public function handle(string $objectType, string $url, string $action, array $ids): string
    {
        if ($action === self::EXPORT && $ids !== []) {
            return admin_url("admin.php?page=versolect&export={$objectType}:" . implode(',', array_map('intval', $ids)));
        }

        if ($objectType === 'post' && str_starts_with($action, self::AI)) {
            $code = substr($action, strlen(self::AI));

            return add_query_arg(
                self::QUEUED,
                $this->ai->order(array_values(array_map('intval', $ids)), $code === 'all' ? [] : [$code]),
                $url
            );
        }

        if (!str_starts_with($action, self::ACTION)) {
            return $url;
        }

        $code = substr($action, strlen(self::ACTION));
        $codes = $code === 'all' ? [] : [$code];
        $ids = array_filter(
            array_map('intval', $ids),
            fn (int $id): bool => $this->access->canTranslate($objectType, $id)
        );

        if (count($ids) * ($codes === [] ? count($this->languages->all()) - 1 : 1) > self::DIRECT) {
            $this->scheduler->push(TranslateHandler::type(), array_values(array_map(
                static fn (int $id): array => ['objectType' => $objectType, 'objectId' => $id, 'languages' => $codes],
                $ids
            )));

            return add_query_arg(self::QUEUED, count($ids), $url);
        }

        $created = 0;

        foreach ($ids as $id) {
            try {
                $created += count($this->content->createMissing($objectType, $id, $codes));
            } catch (DomainException) {
                continue;
            }
        }

        return add_query_arg(self::RESULT, $created, $url);
    }

    public function report(): void
    {
        // Only shows numbers.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $created = $_GET[self::RESULT] ?? null;
        $queued = $_GET[self::QUEUED] ?? null;
        // phpcs:enable
        $message = match (true) {
            is_numeric($created) => sprintf(
                /* translators: %d: number of translations */
                _n('%d translation created as a draft.', '%d translations created as drafts.', (int) $created, 'versolect'),
                (int) $created
            ),
            is_numeric($queued) => sprintf(
                /* translators: %d: number of posts or terms */
                _n(
                    'The translations of %d item are being created in the background.',
                    'The translations of %d items are being created in the background.',
                    (int) $queued,
                    'versolect'
                ),
                (int) $queued
            ),
            default => null,
        };

        if ($message !== null) {
            printf('<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html($message));
        }
    }
}
