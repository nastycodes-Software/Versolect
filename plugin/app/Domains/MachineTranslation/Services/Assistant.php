<?php

declare(strict_types=1);

namespace Versolect\Domains\MachineTranslation\Services;

use Versolect\Content\Access;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Entities\Item;
use Versolect\Domains\Exchange\Entities\Unit;
use Versolect\Domains\Exchange\Services\Exporter;
use Versolect\Domains\Exchange\Services\ItemSources;
use Versolect\Domains\Exchange\Services\Workbench;
use Versolect\Domains\Exchange\Text\Segmenter;
use Versolect\Domains\Exchange\Text\Translations;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\MachineTranslation\Exceptions\ModelException;
use Versolect\Domains\Settings\Services\SettingsManager;

/**
 * Uses the language model for the content of the site. A person always looks
 * at the result first: it is a suggestion that nobody has saved yet, or a draft.
 */
final class Assistant
{
    /** Translations nobody can see yet. */
    public const UNPUBLISHED = ['draft', 'pending'];

    public function __construct(
        private MachineTranslator $translator,
        private Workbench $workbench,
        private ItemSources $sources,
        private Exporter $exporter,
        private Segmenter $segmenter,
        private LanguageManager $languages,
        private SettingsManager $settings,
        private Access $access
    ) {
    }

    /**
     * Suggest translations for texts of a post or term. Nothing is saved.
     *
     * @param list<string> $unitIds
     * @return array{texts: array<string, string>, failed: list<string>, incomplete: list<string>}
     *         Incomplete are the texts that lack a tag of the original, such as a link.
     * @throws ModelException
     */
    public function suggest(string $type, int $id, string $lang, array $unitIds): array
    {
        $this->assertEnabled();
        ['item' => $item, 'units' => $units] = $this->workbench->open($type, $id, $lang);

        $result = $this->translate($item, array_values(array_filter(
            $units,
            static fn (Unit $unit): bool => in_array($unit->id, $unitIds, true)
        )));
        $incomplete = array_map('strval', array_keys($result['incomplete']));

        return [
            'texts' => $result['texts'] + $result['incomplete'],
            'failed' => array_values(array_diff($result['failed'], $incomplete)),
            'incomplete' => $incomplete,
        ];
    }

    /**
     * Suggest the translation of a string. Nothing is saved.
     *
     * @throws ModelException
     */
    public function suggestString(string $key, string $lang): string
    {
        $this->assertEnabled();
        $item = $this->sources->get('strings')->read('strings', 0, $this->language($lang)->code);
        $fields = array_values(array_filter($item->fields, static fn ($field): bool => $field->name === $key));

        if ($fields === []) {
            DomainException::raise(__('This string does not exist.', 'versolect'));
        }

        $item = new Item(
            $item->type,
            $item->id,
            $item->key,
            '',
            $item->sourceLang,
            $item->targetLang,
            $item->targetId,
            $fields
        );
        $result = $this->translate($item, $this->exporter->units($item));

        if ($result['failed'] !== []) {
            DomainException::raise(__('The language model gave no usable translation.', 'versolect'));
        }

        $template = $this->segmenter->split($fields[0]->text, $fields[0]->kind);
        $translations = new Translations();

        foreach ($template->slots() as $slot) {
            $text = $result['texts'][$fields[0]->unitId($slot->source)] ?? null;

            if ($text !== null) {
                $translations->set($slot, $text);
            }
        }

        return $template->render($translations);
    }

    /**
     * Translate what is still missing in the translation of a post, and save
     * it as a draft. Texts that somebody has translated stay as they are.
     *
     * @return array{texts: int, failed: int}
     * @throws ModelException What was translated until then is saved.
     */
    public function draft(int $postId, string $lang): array
    {
        $this->assertEnabled();
        ['item' => $item, 'units' => $units] = $this->workbench->open('post', $postId, $lang);
        $this->assertCanDraft($item);
        $units = array_values(array_filter($units, static fn (Unit $unit): bool => $unit->state === Unit::INITIAL));

        if ($units === []) {
            return ['texts' => 0, 'failed' => 0];
        }

        $result = $this->translator->translate(
            $units,
            $this->language($item->sourceLang),
            $this->language($item->targetLang),
            $item->title
        );
        $saved = 0;

        if ($result['texts'] !== []) {
            // It can take minutes, and somebody may have published it by now.
            $this->assertCanDraft($this->workbench->open('post', $postId, $lang)['item']);
            $saved = $this->workbench->save('post', $postId, $lang, $result['texts'], null)['texts'];
        }

        if ($result['error'] !== null) {
            throw $result['error'];
        }

        if ($saved === 0) {
            DomainException::raise(__('The language model gave no usable translation.', 'versolect'));
        }

        return ['texts' => $saved, 'failed' => count($result['failed'])];
    }

    private function assertCanDraft(Item $item): void
    {
        if ($item->targetId === null) {
            return;
        }

        if (!in_array(get_post_status($item->targetId), self::UNPUBLISHED, true)) {
            DomainException::raise(
                __('This translation is no draft. Translate it in the editor, where you see every text before it is saved.', 'versolect')
            );
        }

        // Before it costs anything. Without a user it was ordered by WP-CLI.
        if (get_current_user_id() !== 0 && !$this->access->canEdit('post', $item->targetId)) {
            DomainException::raise(__('You are not allowed to change this translation.', 'versolect'));
        }
    }

    /**
     * @param list<Unit> $units
     * @return array{texts: array<string, string>, failed: list<string>, incomplete: array<string, string>}
     */
    private function translate(Item $item, array $units): array
    {
        $result = $this->translator->translate(
            $units,
            $this->language($item->sourceLang),
            $this->language($item->targetLang),
            $item->title
        );

        if ($result['texts'] === [] && $result['incomplete'] === [] && $result['error'] !== null) {
            throw $result['error'];
        }

        return ['texts' => $result['texts'], 'failed' => $result['failed'], 'incomplete' => $result['incomplete']];
    }

    private function language(string $code): Language
    {
        return $this->languages->get($code);
    }

    private function assertEnabled(): void
    {
        if (!$this->settings->get()->aiTranslation) {
            DomainException::raise(__('Translation with AI is turned off in the settings.', 'versolect'));
        }
    }
}
