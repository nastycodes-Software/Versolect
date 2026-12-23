<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Content\Exchange\Selection;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Services\Exporter;
use Versolect\Domains\Exchange\Xliff\XliffWriter;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;

/**
 * Writes texts into XLIFF files for translators.
 */
final class ExportCommand
{
    /** Objects per file. */
    private const CHUNK = 500;

    public function __construct(
        private Exporter $exporter,
        private Selection $selection,
        private SettingsManager $settings,
        private LanguageManager $languages
    ) {
    }

    /**
     * Export texts for translation.
     *
     * Without a selection it exports all posts, terms, media texts and strings.
     *
     * ## OPTIONS
     *
     * [<id>...]
     * : Only these posts.
     *
     * [--lang=<codes>]
     * : Languages to translate into, separated by commas. Default: all.
     *
     * [--post_type=<names>]
     * : Post types, separated by commas.
     *
     * [--taxonomy=<names>]
     * : Taxonomies, separated by commas.
     *
     * [--media]
     * : Texts of the media library.
     *
     * [--strings]
     * : Texts outside of posts and terms.
     *
     * [--missing]
     * : Leave out what is already translated.
     *
     * [--xliff=<version>]
     * : Version of the format.
     * ---
     * default: "1.2"
     * options:
     *   - "1.2"
     *   - "2.1"
     * ---
     *
     * [--dir=<path>]
     * : Where to write the files. Default: the current directory.
     *
     * ## EXAMPLES
     *
     *     wp versolect export --lang=de --post_type=page --missing
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $assoc
     */
    public function __invoke(array $args, array $assoc): void
    {
        $directory = rtrim((string) ($assoc['dir'] ?? getcwd()), '/');

        if (!is_dir($directory) || !wp_is_writable($directory)) {
            \WP_CLI::error(sprintf('Cannot write to "%s".', $directory));
        }

        $names = static fn (string $key): array => array_values(array_filter(
            array_map('trim', explode(',', (string) ($assoc[$key] ?? '')))
        ));
        $languages = $names('lang') ?: array_map(
            static fn (Language $language): string => $language->code,
            $this->languages->all()
        );
        $isAll = $args === [] && array_intersect_key($assoc, array_flip(['post_type', 'taxonomy', 'media', 'strings'])) === [];
        $settings = $this->settings->get();
        $total = 0;

        try {
            $items = [
                ...array_map(static fn (string $id): array => ['type' => 'post', 'id' => (int) $id], $args),
                ...$this->selection->find(
                    $isAll ? $settings->enabledPostTypes : $names('post_type'),
                    $isAll ? $settings->enabledTaxonomies : $names('taxonomy'),
                    $isAll || !empty($assoc['media']),
                    $isAll || !empty($assoc['strings'])
                ),
            ];

            foreach (array_chunk($items, self::CHUNK) as $i => $chunk) {
                $files = $this->exporter->export(
                    $chunk,
                    $languages,
                    (string) ($assoc['xliff'] ?? XliffWriter::VERSIONS[0]),
                    !empty($assoc['missing'])
                );

                foreach ($files as $file) {
                    $name = $i === 0 ? $file['name'] : str_replace('.xlf', '-' . ($i + 1) . '.xlf', $file['name']);

                    // WP_Filesystem would need credentials for a path outside of WordPress.
                    if (file_put_contents("{$directory}/{$name}", $file['content']) === false) {
                        \WP_CLI::error(sprintf('Cannot write "%s".', $name));
                    }

                    \WP_CLI::line(sprintf(
                        '%s: %d objects, %d texts, %d words to translate',
                        "{$directory}/{$name}",
                        $file['items'],
                        $file['units'],
                        $file['words']
                    ));
                    $total++;
                }
            }
        } catch (DomainException $e) {
            \WP_CLI::error($e->getMessage());
        }

        $total === 0 ? \WP_CLI::warning('There is nothing to translate.') : \WP_CLI::success("{$total} file(s) written.");
    }
}
