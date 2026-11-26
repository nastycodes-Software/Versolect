<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Content\Exchange\Selection;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Services\Exporter;
use Versolect\Domains\Exchange\Services\Importer;
use Versolect\Domains\Exchange\Services\ItemSources;
use Versolect\Domains\Exchange\Xliff\XliffReader;
use Versolect\Domains\Exchange\Xliff\XliffWriter;
use Versolect\Domains\Jobs\Handlers\ImportHandler;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Translation files (XLIFF). The rights are checked for every single object.
 */
final class ExchangeController extends Controller
{
    /** More objects than this take too long for one request. */
    private const MAX_EXPORT = 2000;
    /** Larger files are imported in the background. */
    private const DIRECT = 20;

    public function __construct(
        WordPressContextInterface $wp,
        private Exporter $exporter,
        private Importer $importer,
        private XliffReader $reader,
        private XliffWriter $writer,
        private ItemSources $sources,
        private Selection $selection,
        private Scheduler $scheduler
    ) {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $names = ['type' => 'array', 'items' => ['type' => 'string']];
        $optional = $names + ['default' => []];
        $flag = ['type' => 'boolean', 'default' => false];

        $this->route('/exchange/export', 'POST', [$this, 'export'], [$this, 'canEdit'], [
            'targetLangs' => ['required' => true, 'minItems' => 1] + $names,
            'items' => [
                'type' => 'array',
                'default' => [],
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'type' => ['type' => 'string', 'enum' => ['post', 'term', 'media', 'strings'], 'required' => true],
                        'id' => ['type' => 'integer', 'default' => 0, 'required' => true],
                    ],
                ],
            ],
            'postTypes' => $optional,
            'taxonomies' => $optional,
            'media' => $flag,
            'strings' => $flag,
            'onlyMissing' => $flag,
            'version' => ['type' => 'string', 'enum' => XliffWriter::VERSIONS, 'default' => XliffWriter::VERSIONS[0]],
        ]);
        $this->route('/exchange/import', 'POST', [$this, 'import'], [$this, 'canEdit'], [
            'content' => ['type' => 'string', 'required' => true],
            'status' => ['type' => 'string', 'enum' => Importer::STATUSES],
            'dryRun' => $flag,
        ]);
    }

    public function export(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $items = [
                ...array_map(
                    static fn (array $item): array => ['type' => (string) $item['type'], 'id' => (int) $item['id']],
                    array_values((array) $request['items'])
                ),
                ...$this->selection->find(
                    array_values((array) $request['postTypes']),
                    array_values((array) $request['taxonomies']),
                    (bool) $request['media'],
                    (bool) $request['strings']
                ),
            ];
            $items = array_values(array_filter(
                $items,
                fn (array $item): bool => $this->sources->get($item['type'])->canExport($item['type'], $item['id'])
            ));

            if (count($items) > self::MAX_EXPORT) {
                DomainException::raise(__('That is too much for one request. Choose less, or use "wp versolect export".', 'versolect'));
            }

            wp_raise_memory_limit('admin');

            return ['files' => $this->exporter->export(
                $items,
                array_values((array) $request['targetLangs']),
                (string) $request['version'],
                (bool) $request['onlyMissing']
            )];
        });
    }

    public function import(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            wp_raise_memory_limit('admin');
            $document = $this->reader->read((string) $request['content']);
            $languages = ['sourceLang' => $document->sourceLang, 'targetLang' => $document->targetLang];

            if (!$request['dryRun'] && count($document->items) > self::DIRECT) {
                $this->scheduler->push(
                    ImportHandler::type(),
                    ImportHandler::payloads($document, $request['status'], $this->writer)
                );

                return $languages + ['queued' => count($document->items), 'results' => []];
            }

            return $languages + ['queued' => 0, 'results' => array_map(
                static fn (array $result): array => $result + ['editUrl' => (string) match ($result['type']) {
                    'term' => get_edit_term_link((int) $result['targetId']),
                    'post', 'media' => get_edit_post_link((int) $result['targetId'], 'raw'),
                    default => '',
                }],
                $this->importer->import($document, $request['status'], (bool) $request['dryRun'])
            )];
        });
    }
}
