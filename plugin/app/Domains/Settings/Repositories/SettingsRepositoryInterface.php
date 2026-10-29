<?php

declare(strict_types=1);

namespace Versolect\Domains\Settings\Repositories;

use Versolect\Domains\Settings\Entities\Settings;

interface SettingsRepositoryInterface
{
    public function load(): Settings;

    public function save(Settings $settings): void;
}
