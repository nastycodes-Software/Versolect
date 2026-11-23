<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Xliff;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Entities\Document;
use Versolect\Domains\Exchange\Entities\Unit;
use Versolect\Domains\Exchange\Text\Fragment;

/**
 * Reads XLIFF 1.2 and 2.x, also after a translation program changed the way
 * formatting is written or split texts into sentences.
 */
final class XliffReader
{
    public function read(string $xml): Document
    {
        $root = $this->load($xml)->documentElement;

        if ($root === null || $root->localName !== 'xliff') {
            DomainException::raise(__('This is not an XLIFF file.', 'versolect'));
        }

        $version = $root->getAttribute('version');

        return match (true) {
            str_starts_with($version, '1.') => $this->read1($root),
            str_starts_with($version, '2.') => $this->read2($root),
            default => DomainException::raise(
                /* translators: %s: version number */
                __('XLIFF %s is not supported.', 'versolect'),
                $version
            ),
        };
    }

    private function load(string $xml): \DOMDocument
    {
        if (!class_exists(\DOMDocument::class)) {
            DomainException::raise(__('PHP needs the extension "dom" for XLIFF files.', 'versolect'));
        }

        $xml = ltrim($xml);

        if (preg_match('//u', $xml) === 1) {
            // The browser has already converted the file, whatever it says.
            $xml = (string) preg_replace('/^(\x{FEFF}?<\?xml[^>]*?\sencoding\s*=\s*)(["\'])[^"\']*\2/u', '$1"UTF-8"', $xml);
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new \DOMDocument();
            // Nothing is loaded from elsewhere, and entities are not replaced.
            $isLoaded = $xml !== '' && $dom->loadXML($xml, LIBXML_NONET);
            $error = libxml_get_last_error();
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($previous);
        }

        if (!$isLoaded) {
            $error === false
                ? DomainException::raise(__('The file is empty.', 'versolect'))
                : DomainException::raise(
                    /* translators: 1: message of the XML parser, 2: line number */
                    __('The file is damaged: %1$s (line %2$d).', 'versolect'),
                    trim($error->message),
                    $error->line
                );
        }

        if ($dom->doctype !== null) {
            DomainException::raise(__('Files with a document type declaration are not accepted.', 'versolect'));
        }

        return $dom;
    }

    private function read1(\DOMElement $root): Document
    {
        $items = [];
        $languages = [];

        foreach ($this->descendants($root, 'file') as $file) {
            $languages[$file->getAttribute('source-language') . "\0" . $file->getAttribute('target-language')] = true;
            $units = [];

            foreach ($this->descendants($file, 'trans-unit') as $element) {
                $target = $this->child($element, 'target');
                $state = $target?->getAttribute('state') ?? '';
                $isOpen = $element->getAttribute('approved') !== 'yes'
                    && ($state === 'new' || str_starts_with($state, 'needs-'));
                $units[] = new Unit(
                    $element->getAttribute('id'),
                    $this->fragment($this->child($element, 'source')),
                    $target === null ? null : $this->fragment($target),
                    $isOpen ? Unit::INITIAL : Unit::TRANSLATED
                );
            }

            $items[] = [
                'key' => $file->getAttribute('original'),
                'title' => $file->getAttribute('product-name'),
                'units' => $units,
            ];
        }

        if (count($languages) !== 1) {
            DomainException::raise(
                $languages === [] ? __('The file contains no texts.', 'versolect') : __('The file mixes several languages.', 'versolect')
            );
        }

        [$source, $target] = explode("\0", (string) array_key_first($languages));

        return new Document($source, $target, $items);
    }

    private function read2(\DOMElement $root): Document
    {
        $items = [];

        foreach ($this->descendants($root, 'file') as $file) {
            $units = [];

            foreach ($this->descendants($file, 'unit') as $element) {
                $source = '';
                $target = '';
                $isOpen = false;
                $isTranslated = false;

                foreach ($this->children($element) as $part) {
                    if (!in_array($part->localName, ['segment', 'ignorable'], true)) {
                        continue;
                    }

                    $text = $this->fragment($this->child($part, 'source'));
                    $translation = $this->child($part, 'target');
                    $source .= $text;
                    // Without a translation, spaces between sentences stay.
                    $target .= $translation === null
                        ? ($part->localName === 'ignorable' ? $text : '')
                        : $this->fragment($translation);

                    if ($part->localName === 'segment') {
                        $isTranslated = $isTranslated || $translation !== null;
                        $isOpen = $isOpen || $translation === null || $part->getAttribute('state') === 'initial';
                    }
                }

                $units[] = new Unit(
                    $element->getAttribute('id'),
                    $source,
                    $isTranslated ? $target : null,
                    $isOpen ? Unit::INITIAL : Unit::TRANSLATED
                );
            }

            $notes = $this->child($file, 'notes');
            $title = $notes === null ? null : $this->child($notes, 'note');
            $items[] = [
                'key' => $file->getAttribute('original'),
                'title' => $title === null ? '' : $title->textContent,
                'units' => $units,
            ];
        }

        if ($items === []) {
            DomainException::raise(__('The file contains no texts.', 'versolect'));
        }

        return new Document($root->getAttribute('srcLang'), $root->getAttribute('trgLang'), $items);
    }

    /**
     * Content of a source or target in the notation of {@see Fragment}.
     */
    private function fragment(?\DOMNode $parent): string
    {
        $result = '';

        foreach ($parent === null ? [] : $parent->childNodes as $node) {
            if ($node instanceof \DOMText) {
                $result .= Fragment::escape($node->data);
                continue;
            }

            if (!$node instanceof \DOMElement) {
                continue;
            }

            $id = $node->getAttribute('id');
            $hasId = ctype_digit($id);
            $result .= match ($node->localName) {
                'g', 'pc' => $hasId ? "<g id=\"{$id}\">{$this->fragment($node)}</g>" : $this->fragment($node),
                'x', 'ph' => $hasId ? "<x id=\"{$id}\"/>" : '',
                // Pairs that a program has torn apart.
                'bx', 'bpt', 'sc' => $hasId ? "<g id=\"{$id}\">" : '',
                'ex', 'ept', 'ec' => '</g>',
                'it', 'cp' => '',
                default => $this->fragment($node),
            };
        }

        return $result;
    }

    /**
     * @return list<\DOMElement>
     */
    private function descendants(\DOMElement $parent, string $name): array
    {
        return iterator_to_array($parent->getElementsByTagNameNS('*', $name), false);
    }

    /**
     * @return list<\DOMElement>
     */
    private function children(\DOMElement $parent): array
    {
        return array_values(array_filter(
            iterator_to_array($parent->childNodes, false),
            static fn (\DOMNode $node): bool => $node instanceof \DOMElement
        ));
    }

    private function child(\DOMElement $parent, string $name): ?\DOMElement
    {
        foreach ($this->children($parent) as $child) {
            if ($child->localName === $name) {
                return $child;
            }
        }

        return null;
    }
}
