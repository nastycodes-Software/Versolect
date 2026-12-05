<?php

declare(strict_types=1);

namespace Versolect\Domains\MachineTranslation\Repositories;

use Versolect\Domains\MachineTranslation\Entities\Guidance;

final class WpGuidanceRepository implements GuidanceRepositoryInterface
{
    private const OPTION = 'versolect_ai_guidance';

    public function load(): Guidance
    {
        $stored = get_option(self::OPTION);

        return Guidance::fromArray(is_array($stored) ? $stored : []);
    }

    public function save(Guidance $guidance): void
    {
        // A glossary can be long, and only translating needs it.
        update_option(self::OPTION, $guidance->toArray(), false);
    }
}
