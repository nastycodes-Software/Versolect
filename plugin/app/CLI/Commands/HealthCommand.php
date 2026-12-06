<?php

declare(strict_types=1);

namespace Versolect\CLI\Commands;

use Versolect\Content\Health;
use Versolect\Core\Exceptions\DomainException;

/**
 * Finds and repairs problems with translations.
 */
final class HealthCommand
{
    public function __construct(private Health $health)
    {
    }

    /**
     * List problems. Ends with an error if there are any, for use in scripts.
     *
     * ## OPTIONS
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
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function check(array $args, array $assoc): void
    {
        $format = $assoc['format'] ?? 'table';
        $report = $this->health->report();

        if ($report === [] && $format === 'table') {
            \WP_CLI::success('No problems found.');

            return;
        }

        \WP_CLI\Utils\format_items($format, array_map(static fn (array $problem): array => [
            'id' => $problem['id'],
            'count' => $problem['count'],
            'repairable' => $problem['isRepairable'] ? 'yes' : 'no',
            'examples' => implode(', ', array_map(
                static fn (array $item): string => "{$item['objectType']}:{$item['objectId']} ({$item['detail']})",
                array_slice($problem['items'], 0, 3)
            )),
        ], $report), ['id', 'count', 'repairable', 'examples']);

        if ($report !== []) {
            \WP_CLI::halt(1);
        }
    }

    /**
     * Repair problems of one kind, or everything that can be repaired.
     *
     * ## OPTIONS
     *
     * [<id>]
     * : Kind of problem, see "wp versolect health check".
     *
     * @param list<string> $args
     */
    public function repair(array $args): void
    {
        $ids = $args !== []
            ? $args
            : array_column(array_filter(
                $this->health->report(),
                static fn (array $problem): bool => $problem['isRepairable']
            ), 'id');
        $count = 0;

        foreach ($ids as $id) {
            try {
                $repaired = $this->health->repair($id);
                \WP_CLI::line("{$id}: {$repaired}");
                $count += $repaired;
            } catch (DomainException $e) {
                \WP_CLI::error("{$id}: {$e->getMessage()}");
            }
        }

        \WP_CLI::success("{$count} problem(s) repaired.");
    }
}
