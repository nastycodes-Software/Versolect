<?php

declare(strict_types=1);

namespace Versolect\Domains\Language\Events;

use Versolect\Core\Events\AbstractEvent;

final class DefaultLanguageChanged extends AbstractEvent
{
    public function __construct(
        public readonly string $newCode,
        public readonly ?string $oldCode
    ) {
        parent::__construct();
    }

    public function name(): string
    {
        return 'language.default.changed';
    }
}
