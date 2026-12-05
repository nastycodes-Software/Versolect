<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Jobs\Handlers\AiTranslateHandler;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\MachineTranslation\Services\Assistant;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Services\ContentTranslationService;

/**
 * Orders translations of many posts by AI, in the background.
 */
final class AiDrafts
{
    public function __construct(
        private LanguageManager $languages,
        private SettingsManager $settings,
        private ContentTranslationService $content,
        private Access $access,
        private Scheduler $scheduler
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->settings->get()->aiTranslation;
    }

    /**
     * Leaves out what is already published, or what the user may not translate.
     *
     * @param list<int>    $postIds
     * @param list<string> $languages Default: all.
     * @return int Number of translations.
     */
    public function order(array $postIds, array $languages = []): int
    {
        $jobs = [];

        foreach ($this->isEnabled() ? array_unique($postIds) : [] as $id) {
            if (get_current_user_id() !== 0 && !$this->access->canTranslate('post', $id)) {
                continue;
            }

            $original = $this->content->originalId('post', $id) ?? $id;
            $translations = $this->content->getTranslations('post', $id);
            $own = $this->content->getLanguage('post', $original) ?? $this->languages->default()?->code;

            foreach ($this->languages->all() as $language) {
                $target = $translations[$language->code]['objectId'] ?? null;

                if (
                    $language->code !== $own
                    && ($languages === [] || in_array($language->code, $languages, true))
                    && ($target === null || in_array(get_post_status($target), Assistant::UNPUBLISHED, true))
                ) {
                    $jobs["{$original}:{$language->code}"] = ['objectId' => $original, 'language' => $language->code];
                }
            }
        }

        $this->scheduler->push(AiTranslateHandler::type(), array_values($jobs));

        return count($jobs);
    }
}
