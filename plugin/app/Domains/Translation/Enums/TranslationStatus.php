<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Enums;

enum TranslationStatus: string
{
    case Draft = 'draft';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Outdated = 'outdated';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InProgress => 'In Progress',
            self::Completed => 'Completed',
            self::Outdated => 'Outdated',
        };
    }

    public function isTranslated(): bool
    {
        return $this === self::Completed;
    }
}
