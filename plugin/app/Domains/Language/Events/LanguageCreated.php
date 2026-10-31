<?php

declare(strict_types=1);

namespace Versolect\Domains\Language\Events;

use Versolect\Core\Events\AbstractEvent;
use Versolect\Domains\Language\Entities\Language;

final class LanguageCreated extends AbstractEvent
{
    public function __construct(public readonly Language $language)
    {
        parent::__construct();
    }

    public function name(): string
    {
        return 'language.created';
    }
}
