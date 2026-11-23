<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Services;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Entities\Document;
use Versolect\Domains\Exchange\Entities\Field;
use Versolect\Domains\Exchange\Entities\Item;
use Versolect\Domains\Exchange\Entities\Unit;
use Versolect\Domains\Exchange\Text\Fragment;
use Versolect\Domains\Exchange\Text\Segmenter;
use Versolect\Domains\Exchange\Text\Slot;
use Versolect\Domains\Exchange\Xliff\XliffWriter;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Writes texts into XLIFF files, one for each pair of languages.
 */
final class Exporter
{
    public function __construct(
        private ItemSources $sources,
        private Segmenter $segmenter,
        private XliffWriter $writer,
        private LanguageManager $languages,
        private WordPressContextInterface $wp
    ) {
    }

    /**
     * @param list<array{type: string, id: int}> $items       Translations stand for their original.
     * @param list<string>                       $targetLangs
     * @param bool                               $onlyMissing Leave out what is already translated.
     * @return list<array{name: string, content: string, items: int, units: int, words: int}>
     */
    public function export(
        array $items,
        array $targetLangs,
        string $version = XliffWriter::VERSIONS[0],
        bool $onlyMissing = false
    ): array {
        $contents = [];

        foreach (array_unique($targetLangs) as $code) {
            $language = $this->languages->get($code);
            $seen = [];

            foreach ($items as ['type' => $type, 'id' => $id]) {
                try {
                    $item = $this->sources->get($type)->read($type, $id, $language->code);
                } catch (DomainException) {
                    // Deleted, not translatable, or the original is in this language.
                    continue;
                }

                $units = isset($seen[$item->key]) ? [] : $this->units($item, $onlyMissing);
                $seen[$item->key] = true;

                if ($units !== []) {
                    $contents[$item->sourceLang][$language->code][] = [
                        'key' => $item->key,
                        'title' => $item->title,
                        'units' => $units,
                    ];
                }
            }
        }

        $files = [];
        $site = sanitize_title((string) wp_parse_url((string) $this->wp->getOption('home', ''), PHP_URL_HOST));

        foreach ($contents as $source => $targets) {
            foreach ($targets as $target => $entries) {
                $units = array_merge(...array_column($entries, 'units'));
                $files[] = [
                    'name' => "{$site}-{$source}-{$target}.xlf",
                    'content' => $this->writer->write(new Document(
                        LanguageTag::of($this->languages->findByCode($source)),
                        LanguageTag::of($this->languages->findByCode($target)),
                        $entries
                    ), $version),
                    'items' => count($entries),
                    'units' => count($units),
                    'words' => array_sum(array_map(
                        static fn (Unit $unit): int => $unit->state === Unit::TRANSLATED
                            ? 0
                            : Fragment::words($unit->source),
                        $units
                    )),
                ];
            }
        }

        return $files;
    }

    /**
     * The texts of an item with their translations.
     *
     * @return list<Unit>
     */
    public function units(Item $item, bool $onlyMissing = false): array
    {
        $units = [];

        foreach ($item->isMirror ? [] : $item->fields as $field) {
            foreach ($this->unitsOf($field) as $unit) {
                if (!$onlyMissing || $unit->state !== Unit::TRANSLATED) {
                    $units[$unit->id] ??= $unit;
                }
            }
        }

        return array_values($units);
    }

    /**
     * @return list<Unit>
     */
    private function unitsOf(Field $field): array
    {
        $template = $this->segmenter->split($field->text, $field->kind);
        $pairs = (string) $field->translation === ''
            ? null
            : $template->pairs($this->segmenter->split((string) $field->translation, $field->kind));
        $pairs ??= array_map(static fn (Slot $slot): array => [$slot, null], $template->slots());
        $units = [];

        foreach ($pairs as [$slot, $other]) {
            // Only the translation has this text.
            if ($slot === null) {
                continue;
            }

            $target = $other === null ? null : $slot->textOf($other);

            // The same text usually means that nobody has translated it yet.
            if ($target === $slot->source && !$field->isOutdated) {
                $target = null;
            }

            $codes = [];

            foreach ($slot->labels as $id => $name) {
                $codes[$id] = ['name' => $name, 'html' => $slot->code($id)];
            }

            $units[] = new Unit($field->unitId($slot->source), $slot->source, $target, match (true) {
                $target === null => Unit::INITIAL,
                $field->isOutdated => Unit::REVIEW,
                default => Unit::TRANSLATED,
            }, $codes, $field->note);
        }

        return $units;
    }
}
