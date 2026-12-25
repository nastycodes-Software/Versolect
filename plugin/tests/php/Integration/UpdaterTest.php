<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Infrastructure\WordPress\Updater;

final class UpdaterTest extends IntegrationTestCase
{
    public function test_newest_release(): void
    {
        $file = plugin_basename(Plugin::file());
        $this->github('<link href="https://github.com/nastycodes-Software/Versolect/releases/tag/v9.1.0"/><link href="https://github.com/nastycodes-Software/Versolect/releases/tag/v9.0.0"/>', " * Requires at least: 6.9\n * Requires PHP:      8.4\n");
        $update = apply_filters('update_plugins_github.com', false, [], $file, []);

        $this->assertSame(['9.1.0', '6.9', '8.4'], [$update['version'], $update['requires'], $update['requires_php']]);
        $this->assertSame(
            is_link(WP_PLUGIN_DIR . '/' . dirname($file))
                ? ''
                : 'https://github.com/nastycodes-Software/Versolect/releases/download/v9.1.0/versolect-9.1.0.zip',
            $update['package'],
            'never replaces source code'
        );
        $this->assertFalse(apply_filters('update_plugins_github.com', false, [], 'other/other.php', []));
    }

    public function test_unusable_answers(): void
    {
        foreach (['', '<feed></feed>', '<link href="https://github.com/nastycodes-Software/Versolect/releases/tag/v1/../../x"/>', '<link href="https://github.com/nastycodes-Software/Versolect/releases/tag/v9.1.0"/>'] as $answer) {
            $this->github($answer, 'no header');
            $this->assertFalse(apply_filters('update_plugins_github.com', false, [], plugin_basename(Plugin::file()), []), $answer);
        }
    }

    public function test_only_for_those_who_may_update(): void
    {
        $this->actAs('editor');
        $this->assertNull(Updater::config());
    }

    private function github(string $releases, string $header): void
    {
        remove_all_filters('pre_http_request');
        add_filter('pre_http_request', static fn ($response, $arguments, string $url): array => [
            'response' => ['code' => 200],
            'body' => str_starts_with($url, 'https://github.com/') ? $releases : $header,
        ], 10, 3);
    }
}
