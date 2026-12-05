<?php

declare(strict_types=1);

namespace Versolect\Domains\MachineTranslation\Repositories;

use Versolect\Domains\MachineTranslation\Entities\Guidance;

interface GuidanceRepositoryInterface
{
    public function load(): Guidance;

    public function save(Guidance $guidance): void;
}
