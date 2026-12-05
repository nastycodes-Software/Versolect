<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Content\AiDrafts;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\MachineTranslation\Contracts\LanguageModelInterface;
use Versolect\Domains\MachineTranslation\Exceptions\ModelException;
use Versolect\Domains\MachineTranslation\Services\Assistant;
use Versolect\Domains\Settings\Services\SettingsManager;

/**
 * Translates with a language model that is connected to WordPress.
 */
final class AiCommand
{
    public function __construct(
        private LanguageModelInterface $model,
        private Assistant $assistant,
        private AiDrafts $drafts,
        private SettingsManager $settings
    ) {
    }

    /**
     * Show whether a language model can be used.
     */
    public function status(): void
    {
        \WP_CLI::line('setting: ' . ($this->settings->get()->aiTranslation ? 'on' : 'off'));
        \WP_CLI::line('language model: ' . $this->model->state());

        foreach ($this->model->providers() as $provider) {
            \WP_CLI::line(sprintf('- %s: %s', $provider['id'], $provider['isConnected'] ? 'connected' : 'not connected'));
        }
    }

    /**
     * Translate posts, and save the result as drafts. Published translations
     * and texts that are already translated do not change.
     *
     * ## OPTIONS
     *
     * <id>...
     * : Posts.
     *
     * --lang=<codes>
     * : Languages, separated by commas.
     *
     * [--background]
     * : Only order it. See "wp versolect job run".
     *
     * ## EXAMPLES
     *
     *     wp versolect ai translate $(wp versolect content list --missing=de --originals --format=ids) --lang=de
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $assoc
     */
    public function translate(array $args, array $assoc): void
    {
        $languages = array_values(array_filter(array_map('trim', explode(',', (string) ($assoc['lang'] ?? '')))));

        if (!$this->drafts->isEnabled()) {
            \WP_CLI::error('Translation with AI is turned off. Turn it on with: wp versolect setting set aiTranslation yes');
        }

        if (!empty($assoc['background'])) {
            \WP_CLI::success(sprintf(
                '%d translation(s) queued.',
                $this->drafts->order(array_map('intval', $args), $languages)
            ));

            return;
        }

        $failed = 0;

        foreach ($args as $id) {
            foreach ($languages as $code) {
                try {
                    $result = $this->assistant->draft((int) $id, $code);
                    \WP_CLI::line("{$id} -> {$code}: {$result['texts']} text(s)"
                        . ($result['failed'] > 0 ? ", {$result['failed']} left for a person" : ''));
                } catch (DomainException | ModelException $e) {
                    $failed++;
                    \WP_CLI::warning("{$id} -> {$code}: {$e->getMessage()}");
                }
            }
        }

        if ($failed > 0) {
            \WP_CLI::error("{$failed} translation(s) failed.");
        }

        \WP_CLI::success('Done.');
    }
}
