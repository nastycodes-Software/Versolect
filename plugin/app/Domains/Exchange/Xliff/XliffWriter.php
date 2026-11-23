<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Xliff;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Entities\Document;
use Versolect\Domains\Exchange\Entities\Unit;
use Versolect\Domains\Exchange\Text\Fragment;

/**
 * Writes XLIFF 1.2, which every translation program reads, or 2.1.
 */
final class XliffWriter
{
    public const VERSIONS = ['1.2', '2.1'];
    private const NAMESPACES = [
        '1.2' => 'urn:oasis:names:tc:xliff:document:1.2',
        '2.1' => 'urn:oasis:names:tc:xliff:document:2.0',
    ];
    /** Kinds of tags the formats have a name for. */
    private const TYPES = [
        'strong' => ['bold', 'fmt', 'xlf:b'],
        'b' => ['bold', 'fmt', 'xlf:b'],
        'em' => ['italic', 'fmt', 'xlf:i'],
        'i' => ['italic', 'fmt', 'xlf:i'],
        'u' => ['underlined', 'fmt', 'xlf:u'],
        'a' => ['link', 'link', null],
        'img' => ['image', 'image', null],
        'br' => ['lb', 'fmt', 'xlf:lb'],
    ];
    private const STATES = [
        Unit::INITIAL => 'needs-translation',
        Unit::REVIEW => 'needs-review-translation',
        Unit::TRANSLATED => 'translated',
    ];

    public function write(Document $document, string $version): string
    {
        if (!in_array($version, self::VERSIONS, true)) {
            DomainException::raise(/* translators: %s: version number */ __('XLIFF %s is not supported.', 'versolect'), $version);
        }

        if (!class_exists(\DOMDocument::class)) {
            DomainException::raise(__('PHP needs the extension "dom" for XLIFF files.', 'versolect'));
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = false;
        $root = $this->add($dom, 'xliff', ['version' => $version], $version);

        if ($version !== '1.2') {
            $root->setAttribute('srcLang', $document->sourceLang);
            $root->setAttribute('trgLang', $document->targetLang);
        }

        foreach ($document->items as $i => $item) {
            $root->appendChild($dom->createTextNode("\n  "));

            if ($version === '1.2') {
                $file = $this->add($root, 'file', [
                    'original' => $item['key'],
                    'source-language' => $document->sourceLang,
                    'target-language' => $document->targetLang,
                    'datatype' => 'html',
                    'product-name' => self::text($item['title']),
                ]);
                $file = $this->add($file, 'body');
            } else {
                $file = $this->add($root, 'file', ['id' => 'f' . ($i + 1), 'original' => $item['key']]);
                $this->add($this->add($file, 'notes'), 'note', ['category' => 'title'])
                    ->appendChild($dom->createTextNode(self::text($item['title']) ?: '-'));
            }

            foreach ($item['units'] as $unit) {
                $file->appendChild($dom->createTextNode("\n    "));
                $version === '1.2' ? $this->unit12($file, $unit) : $this->unit21($file, $unit);
            }

            $file->appendChild($dom->createTextNode("\n  "));
        }

        $root->appendChild($dom->createTextNode("\n"));

        return (string) $dom->saveXML();
    }

    private function unit12(\DOMElement $body, Unit $unit): void
    {
        $element = $this->add($body, 'trans-unit', ['id' => $unit->id, 'xml:space' => 'preserve']);
        $this->fill($this->add($element, 'source'), $unit->source, $unit, '1.2');
        $target = $this->add($element, 'target', ['state' => self::STATES[$unit->state]]);
        $this->fill($target, (string) $unit->target, $unit, '1.2');

        if ($unit->note !== '') {
            $this->add($element, 'note')->appendChild(new \DOMText(self::text($unit->note)));
        }
    }

    private function unit21(\DOMElement $file, Unit $unit): void
    {
        $element = $this->add($file, 'unit', ['id' => $unit->id, 'xml:space' => 'preserve']);

        if ($unit->note !== '') {
            $this->add($this->add($element, 'notes'), 'note')->appendChild(new \DOMText(self::text($unit->note)));
        }

        $segment = $this->add($element, 'segment', [
            'state' => $unit->state === Unit::TRANSLATED ? 'translated' : 'initial',
        ]);
        $this->fill($this->add($segment, 'source'), $unit->source, $unit, '2.1');

        if ($unit->target !== null) {
            $this->fill($this->add($segment, 'target'), $unit->target, $unit, '2.1');
        }
    }

    private function fill(\DOMElement $parent, string $fragment, Unit $unit, string $version): void
    {
        foreach (Fragment::tokens($fragment) as $token) {
            if (is_string($token)) {
                $parent->appendChild(new \DOMText($token));
                continue;
            }

            [$kind, $id] = $token;

            if ($kind === 'close') {
                $parent = $parent->parentNode instanceof \DOMElement ? $parent->parentNode : $parent;
                continue;
            }

            $element = $this->code($parent, $kind === 'open', $id, $unit->codes[$id] ?? null, $version);
            $parent = $kind === 'open' ? $element : $parent;
        }
    }

    /**
     * @param array{name: string, html: string}|null $code
     */
    private function code(\DOMElement $parent, bool $isPair, int $id, ?array $code, string $version): \DOMElement
    {
        [$old, $new, $subType] = self::TYPES[$code['name'] ?? ''] ?? [null, 'other', null];
        $html = self::text($code['html'] ?? '');

        if ($version === '1.2') {
            $name = (string) preg_replace('/[^a-z0-9-]/', '', strtolower($code['name'] ?? ''));

            return $this->add($parent, $isPair ? 'g' : 'x', [
                'id' => (string) $id,
                'ctype' => $old ?? ($name === '' ? null : "x-{$name}"),
                'equiv-text' => $isPair ? null : $html,
            ]);
        }

        return $this->add($parent, $isPair ? 'pc' : 'ph', [
            'id' => (string) $id,
            'type' => $new,
            'subType' => $subType,
            $isPair ? 'dispStart' : 'disp' => $html,
        ]);
    }

    /**
     * @param array<string, string|null> $attributes
     */
    private function add(\DOMNode $parent, string $name, array $attributes = [], ?string $version = null): \DOMElement
    {
        $namespace = $version === null ? (string) $parent->namespaceURI : self::NAMESPACES[$version];
        $element = new \DOMElement($name, '', $namespace);
        $parent->appendChild($element);

        foreach ($attributes as $key => $value) {
            if ($value !== null && $value !== '') {
                $element->setAttribute($key, $value);
            }
        }

        return $element;
    }

    /**
     * Without characters that XML does not allow.
     */
    private static function text(string $text): string
    {
        return Fragment::plain(Fragment::escape($text));
    }
}
