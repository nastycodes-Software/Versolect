<?php

declare(strict_types=1);

namespace Versolect\Domains\Settings\Repositories;

use Versolect\Domains\Settings\Entities\Settings;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

final class WpSettingsRepository implements SettingsRepositoryInterface
{
    private const OPTION = 'versolect_settings';

    public function __construct(private WordPressContextInterface $wp)
    {
    }

    public function load(): Settings
    {
        /** @var array<string, mixed>|false $stored */
        $stored = $this->wp->getOption(self::OPTION);

        return Settings::fromArray(is_array($stored) ? $stored : []);
    }

    public function save(Settings $settings): void
    {
        $this->wp->updateOption(self::OPTION, $settings->toArray());
    }
}
