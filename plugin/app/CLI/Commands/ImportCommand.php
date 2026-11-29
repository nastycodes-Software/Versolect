<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Services\Importer;
use Versolect\Domains\Exchange\Xliff\XliffReader;

/**
 * Takes over translated XLIFF files.
 */
final class ImportCommand
{
    public function __construct(private XliffReader $reader, private Importer $importer)
    {
    }

    /**
     * Import translated files.
     *
     * Missing translations are created as drafts. Texts whose original has
     * changed since the export are left out.
     *
     * ## OPTIONS
     *
     * <file>...
     * : XLIFF 1.2 or 2.x.
     *
     * [--status=<status>]
     * : Give the translated posts this status.
     * ---
     * options:
     *   - draft
     *   - pending
     *   - publish
     * ---
     *
     * [--dry-run]
     * : Only show what would happen.
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - csv
     *   - json
     *   - yaml
     * ---
     *
     * @param list<string>               $args
     * @param array<string, string|bool> $assoc
     */
    public function __invoke(array $args, array $assoc): void
    {
        $results = [];
        $isDryRun = !empty($assoc['dry-run']);
        $status = isset($assoc['status']) ? (string) $assoc['status'] : null;

        foreach ($args as $file) {
            $content = is_readable($file) && is_file($file) ? file_get_contents($file) : false;

            if ($content === false) {
                \WP_CLI::error(sprintf('Cannot read "%s".', $file));
            }

            try {
                $results = [...$results, ...$this->importer->import(
                    $this->reader->read((string) $content),
                    $status,
                    $isDryRun
                )];
            } catch (DomainException $e) {
                \WP_CLI::error("{$file}: {$e->getMessage()}");
            }
        }

        \WP_CLI\Utils\format_items(
            (string) ($assoc['format'] ?? 'table'),
            $results,
            ['type', 'id', 'title', 'result', 'texts', 'outdated', 'message']
        );
        $counts = array_count_values(array_column($results, 'result'));
        $message = sprintf(
            '%d created, %d updated, %d unchanged, %d failed%s.',
            $counts['created'] ?? 0,
            $counts['updated'] ?? 0,
            $counts['unchanged'] ?? 0,
            $counts['failed'] ?? 0,
            $isDryRun ? ' (nothing was saved)' : ''
        );

        isset($counts['failed']) ? \WP_CLI::warning($message) : \WP_CLI::success($message);
    }
}
