<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Services;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Contracts\ItemSourceInterface;
use Versolect\Domains\Exchange\Entities\Document;
use Versolect\Domains\Exchange\Entities\Field;
use Versolect\Domains\Exchange\Entities\Item;
use Versolect\Domains\Exchange\Entities\Unit;
use Versolect\Domains\Exchange\Text\Fragment;
use Versolect\Domains\Exchange\Text\Segmenter;
use Versolect\Domains\Exchange\Text\Slot;
use Versolect\Domains\Exchange\Text\Template;
use Versolect\Domains\Exchange\Text\Translations;
use Versolect\Domains\Language\Services\LanguageManager;

/**
 * Takes over translated files. Only texts change: links, images and formatting
 * that somebody adapted in a translation stay as they are. Translations of a
 * text that has changed in the meantime are left out and reported.
 */
final class Importer
{
    public const STATUSES = ['draft', 'pending', 'publish'];

    public function __construct(
        private ItemSources $sources,
        private Segmenter $segmenter,
        private LanguageManager $languages
    ) {
    }

    /**
     * @param string|null $status   Status for translated posts. Null keeps it; new ones are drafts.
     * @param bool        $isDryRun Only report what would happen.
     * @param bool        $canReplace Whether a translation that is built differently may be replaced
     *                                if all texts are there.
     * @return list<array{
     *     type: string,
     *     id: int,
     *     title: string,
     *     result: 'created'|'updated'|'unchanged'|'failed',
     *     texts: int,
     *     outdated: int,
     *     message: string,
     *     targetId: int|null
     * }>
     */
    public function import(Document $document, ?string $status = null, bool $isDryRun = false, bool $canReplace = true): array
    {
        $languages = $this->languages->all();
        $target = LanguageTag::find($document->targetLang, $languages)
            ?? DomainException::raise(
                /* translators: %s: language code */
                __('Language "%s" is not configured.', 'versolect'),
                $document->targetLang
            );
        $source = LanguageTag::find($document->sourceLang, $languages);
        $results = [];

        foreach ($document->items as $entry) {
            [$prefix, $type, $id] = explode(':', $entry['key']) + ['', '', '0'];
            $result = ['type' => $type, 'id' => (int) $id, 'title' => $entry['title']];

            try {
                if ($prefix !== 'versolect') {
                    DomainException::raise(__('This was not exported by Versolect.', 'versolect'));
                }

                $origin = $this->sources->get($type);
                $item = $origin->read($type, (int) $id, $target->code);

                if ($item->key !== $entry['key'] || $item->sourceLang !== $source?->code) {
                    DomainException::raise(__('This belongs to another site, or its original is another one now.', 'versolect'));
                }

                $results[] = $this->importItem($origin, $item, $entry['units'], $status, $isDryRun, $canReplace) + $result;
            } catch (DomainException $e) {
                $results[] = $result + [
                    'result' => 'failed',
                    'texts' => 0,
                    'outdated' => 0,
                    'message' => $e->getMessage(),
                    'targetId' => null,
                ];
            }
        }

        return $results;
    }

    /**
     * @param list<Unit> $units
     * @return array{result: 'created'|'updated'|'unchanged', texts: int, outdated: int, message: string, targetId: int|null}
     */
    private function importItem(
        ItemSourceInterface $origin,
        Item $item,
        array $units,
        ?string $status,
        bool $isDryRun,
        bool $canReplace
    ): array {
        if ($item->isMirror) {
            DomainException::raise(__('This translation is a copy of its original. Turn that off first.', 'versolect'));
        }

        if (!$origin->canImport($item, $status)) {
            DomainException::raise(__('You are not allowed to change this translation.', 'versolect'));
        }

        $translated = [];

        foreach ($units as $unit) {
            if ($unit->isTranslated()) {
                $translated[$unit->id] = $unit;
            }
        }

        $isNew = $item->targetId === null;
        $change = $this->changes($origin, $item, $translated, $canReplace);

        if ($isNew && $change['used'] !== [] && !$isDryRun) {
            $origin->create($item);
            $item = $origin->read($item->type, $item->id, $item->targetLang);
            $change = $this->changes($origin, $item, $translated, $canReplace);
        }

        $isChanged = $change['texts'] !== [] || ($isNew && $change['used'] !== []);

        if (!$isDryRun && ($isChanged || ($status !== null && $change['used'] !== []))) {
            $origin->write($item, $change['texts'], $status, $isNew);
        }

        return [
            'result' => match (true) {
                !$isChanged => 'unchanged',
                $isNew => 'created',
                default => 'updated',
            },
            'texts' => count($change['used']),
            'outdated' => count(array_diff_key($translated, $change['used'])),
            'message' => '',
            'targetId' => $item->targetId,
        ];
    }

    /**
     * @param array<string, Unit> $units By id.
     * @return array{texts: array<string, string>, used: array<string, true>}
     */
    private function changes(ItemSourceInterface $origin, Item $item, array $units, bool $canReplace): array
    {
        $texts = [];
        $used = [];

        foreach ($item->fields as $field) {
            $own = [];
            $text = $this->translate($origin, $item, $field, $units, $canReplace, $own);

            if ($text === null || $own === []) {
                continue;
            }

            $used += $own;
            $isConfirmed = array_filter(
                array_intersect_key($units, $own),
                static fn (Unit $unit): bool => $unit->state === Unit::TRANSLATED
            ) !== [];

            if ($text !== $field->translation || ($field->isOutdated && $isConfirmed)) {
                $texts[$field->name] = $text;
            }
        }

        return ['texts' => $texts, 'used' => $used];
    }

    /**
     * @param array<string, Unit> $units By id.
     * @param array<string, true> $used  Receives the ids of the texts that were used.
     */
    private function translate(
        ItemSourceInterface $origin,
        Item $item,
        Field $field,
        array $units,
        bool $canReplace,
        array &$used
    ): ?string {
        $find = static function (Slot $slot) use ($field, $units, &$used): ?string {
            $id = $field->unitId($slot->source);

            if (!isset($units[$id])) {
                return null;
            }

            $used[$id] = true;

            return $units[$id]->target;
        };

        $source = $this->segmenter->split($field->text, $field->kind);
        $translations = new Translations();
        $isComplete = true;

        foreach ($source->slots() as $slot) {
            $target = $find($slot);
            $isComplete = $isComplete && $target !== null;

            if ($target !== null) {
                $translations->set($slot, $target);
            }
        }

        if ((string) $field->translation === '') {
            // A part of it would mix two languages. New posts and terms start
            // with a copy of the original, so they never get here.
            if ($isComplete || $item->targetId === null) {
                return $origin->adapt($source->render($translations), $item->targetLang);
            }

            $used = [];

            return null;
        }

        $current = $this->segmenter->split((string) $field->translation, $field->kind);
        $pairs = $source->pairs($current);

        if ($pairs === null && $isComplete && ($canReplace || $current->slots() === [])) {
            return $origin->adapt($source->render($translations), $item->targetLang);
        }

        // Only what finds a place in the translation counts. Without pairs it
        // may still contain the texts of the file, if it was copied from an
        // older version of the original.
        $used = [];
        $pairs ??= array_map(static fn (Slot $slot): array => [null, $slot], $current->slots());

        foreach ($pairs as [$slot, $other]) {
            if ($other === null) {
                continue;
            }

            $target = $slot === null ? null : $find($slot);

            if ($slot === null || $target === null) {
                $target = $find($other);

                if ($target !== null) {
                    $translations->set($other, $target);
                }

                continue;
            }

            // Nothing new. It may have other formatting, which stays.
            if ($target === $slot->textOf($other)) {
                continue;
            }

            $ids = $slot->match($other);
            $own = $ids === null ? null : Fragment::renumber($target, $ids);

            if ($own !== null) {
                $translations->set($other, $own);
                continue;
            }

            // The translation is formatted differently. Take the formatting of
            // the original, unless it is already around the whole text.
            $translations->set(
                $other,
                Fragment::without($target, array_keys(array_intersect($slot->labels, $other->within))),
                $slot
            );
        }

        $added = $this->missingBlocks($source, $current, $pairs, $find, $used);

        if ($added === []) {
            return $current->render($translations);
        }

        $html = '';

        foreach ([-1 => null] + $current->blocks as $i => $block) {
            $html .= $block?->render($translations) ?? '';

            foreach ($added[$i] ?? [] as $new) {
                $new = $origin->adapt($new->render($translations), $item->targetLang);
                $html .= $i < 0 ? "{$new}\n\n" : "\n\n{$new}";
            }
        }

        return $html;
    }

    /**
     * Blocks of the original that the translation does not have, but whose
     * texts are translated now.
     *
     * @param list<array{Slot|null, Slot|null}> $pairs
     * @param callable(Slot): (string|null)     $find  Marks a text as used.
     * @param array<string, true>               $used
     * @return array<int, list<Template>> By the block of the translation they follow; -1 for the start.
     */
    private function missingBlocks(Template $source, Template $current, array $pairs, callable $find, array &$used): array
    {
        /** @var \SplObjectStorage<Slot, int> $places Texts of the original, and where they are in the translation. */
        $places = new \SplObjectStorage();
        /** @var \SplObjectStorage<Slot, int> $blocks */
        $blocks = new \SplObjectStorage();
        $added = [];
        $last = -1;

        foreach ($current->blocks as $i => $block) {
            foreach ($block->slots() as $slot) {
                $blocks[$slot] = $i;
            }
        }

        foreach ($pairs as [$slot, $other]) {
            if ($slot !== null && $other !== null && isset($blocks[$other])) {
                $places[$slot] = $blocks[$other];
            }
        }

        if (count($places) === 0) {
            return [];
        }

        foreach ($source->blocks as $block) {
            $before = $used;
            $isMissing = $block->slots() !== [];

            foreach ($block->slots() as $slot) {
                if (isset($places[$slot])) {
                    $last = $places[$slot];
                    $isMissing = false;
                }
            }

            foreach ($isMissing ? $block->slots() : [] as $slot) {
                $isMissing = $isMissing && $find($slot) !== null;
            }

            // The same text, such as "Read more", can already be there once.
            if ($isMissing && count($used) > count($before)) {
                $added[$last][] = $block;
            } else {
                $used = $before;
            }
        }

        return $added;
    }
}
