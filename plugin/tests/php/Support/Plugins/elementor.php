<?php

/**
 * Stand-in for the parts of Elementor that Versolect calls, for tests and for
 * PHPStan. Signatures follow Elementor 4.4.
 */

declare(strict_types=1);

namespace Elementor;

class Widget_Base
{
    /** @param array<string, array<string, mixed>> $controls */
    public function __construct(private array $controls = [])
    {
    }

    /** @return array<string, array<string, mixed>> */
    public function get_controls(): array
    {
        return $this->controls;
    }
}

class Widgets_Manager
{
    /** @var array<string, Widget_Base> */
    public array $types = [];

    /** @return Widget_Base|Widget_Base[]|null */
    public function get_widget_types(?string $name = null): Widget_Base|array|null
    {
        return $name === null ? $this->types : $this->types[$name] ?? null;
    }
}

class DB
{
    /** @var list<int> */
    public array $saved = [];

    public function save_plain_text(int $id): void
    {
        $this->saved[] = $id;
    }
}

class Plugin
{
    public static ?Plugin $instance = null;
    /** Null until "init". */
    public ?Widgets_Manager $widgets_manager = null;
    public ?DB $db = null;
}
