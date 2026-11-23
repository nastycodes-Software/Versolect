<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Services;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Entities\Document;
use Versolect\Domains\Exchange\Entities\Item;
use Versolect\Domains\Exchange\Entities\Unit;
use Versolect\Domains\Exchange\Text\Fragment;
use Versolect\Domains\Language\Services\LanguageManager;

/**
 * Translates one post or term text by text, next to its original. It uses the
 * same texts and rules as translation files.
 */
final class Workbench
{
    public function __construct(
        private ItemSources $sources,
        private Exporter $exporter,
        private Importer $importer,
        private LanguageManager $languages
    ) {
    }

    /**
     * @return array{item: Item, units: list<Unit>}
     */
    public function open(string $type, int $id, string $lang): array
    {
        $language = $this->languages->get($lang);
        $source = $this->sources->get($type);

        if (!$source->canExport($type, $id)) {
            DomainException::raise(__('You are not allowed to read this.', 'versolect'));
        }

        $item = $source->read($type, $id, $language->code);

        // The original may be another object than the one that was asked for.
        if (!$source->canExport($type, $item->id)) {
            DomainException::raise(__('You are not allowed to read the original.', 'versolect'));
        }

        return ['item' => $item, 'units' => $this->exporter->units($item)];
    }

    /**
     * Creates the translation if there is none yet. What somebody has written
     * in an existing one stays, even if it is built differently.
     *
     * @param array<string, string> $texts  Unit id => fragment.
     * @param string|null           $status New status of a translated post.
     * @return array{texts: int, outdated: int} Outdated: texts without a place, because the original
     *                                      has changed or the translation is built differently.
     */
    public function save(string $type, int $id, string $lang, array $texts, ?string $status): array
    {
        ['item' => $item, 'units' => $units] = $this->open($type, $id, $lang);
        $known = array_column($units, null, 'id');
        $changes = [];

        foreach ($texts as $unitId => $text) {
            $unit = $known[$unitId] ?? null;

            if ($unit !== null && !Fragment::isValid($text, array_keys($unit->codes))) {
                DomainException::raise(__('A text has a tag that is not closed or not in the original.', 'versolect'));
            }

            $changes[] = new Unit((string) $unitId, $unit->source ?? '', $text, Unit::TRANSLATED);
        }

        $result = $this->importer->import(new Document(
            LanguageTag::of($this->languages->findByCode($item->sourceLang)),
            LanguageTag::of($this->languages->findByCode($item->targetLang)),
            [['key' => $item->key, 'title' => $item->title, 'units' => $changes]]
        ), $status, canReplace: false)[0];

        if ($result['result'] === 'failed') {
            DomainException::raise($result['message']);
        }

        return ['texts' => $result['texts'], 'outdated' => $result['outdated']];
    }
}
