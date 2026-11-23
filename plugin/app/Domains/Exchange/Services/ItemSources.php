<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Services;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Contracts\ItemSourceInterface;

/**
 * All kinds of content that can be exported.
 */
final class ItemSources
{
    /** @var array<string, ItemSourceInterface> */
    private array $sources = [];

    /**
     * @param iterable<ItemSourceInterface> $sources
     */
    public function __construct(iterable $sources)
    {
        foreach ($sources as $source) {
            foreach ($source->types() as $type) {
                $this->sources[$type] = $source;
            }
        }
    }

    public function get(string $type): ItemSourceInterface
    {
        return $this->sources[$type] ?? DomainException::raise(
            /* translators: %s: type of content */
            __('Unknown content type "%s".', 'versolect'),
            $type
        );
    }
}
