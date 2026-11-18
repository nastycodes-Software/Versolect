<?php

declare(strict_types=1);

namespace Versolect\Domains\Exchange\Text;

/**
 * What to write into the slots of a {@see Template}.
 */
final class Translations
{
    /** @var \SplObjectStorage<Slot, array{string, Slot}> */
    private \SplObjectStorage $texts;

    public function __construct()
    {
        $this->texts = new \SplObjectStorage();
    }

    /**
     * @param Slot|null $markup Take the tags from this slot instead.
     */
    public function set(Slot $slot, string $fragment, ?Slot $markup = null): void
    {
        $this->texts[$slot] = [$fragment, $markup ?? $slot];
    }

    /**
     * @return array{string, Slot}|null Fragment, and the slot its tags belong to.
     */
    public function get(Slot $slot): ?array
    {
        return isset($this->texts[$slot]) ? $this->texts[$slot] : null;
    }

    public function count(): int
    {
        return count($this->texts);
    }
}
