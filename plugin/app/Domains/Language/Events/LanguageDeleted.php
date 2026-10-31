<?php

declare(strict_types=1);

namespace Versolect\Domains\Language\Events;

use Versolect\Core\Events\AbstractEvent;

final class LanguageDeleted extends AbstractEvent
{
    public function __construct(public readonly int $languageId, public readonly string $code)
    {
        parent::__construct();
    }

    public function name(): string
    {
        return 'language.deleted';
    }
}
