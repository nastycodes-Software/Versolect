<?php

declare(strict_types=1);

namespace Versolect\Domains\Jobs\Handlers;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Exchange\Entities\Document;
use Versolect\Domains\Exchange\Services\Importer;
use Versolect\Domains\Exchange\Xliff\XliffReader;
use Versolect\Domains\Exchange\Xliff\XliffWriter;
use Versolect\Domains\Jobs\Contracts\JobHandlerInterface;

/**
 * Imports a part of a large translation file.
 */
final class ImportHandler implements JobHandlerInterface
{
    private const CHUNK = 10;

    public function __construct(private XliffReader $reader, private Importer $importer)
    {
    }

    public static function type(): string
    {
        return 'import';
    }

    /**
     * @return list<array{xliff: string, status: string|null}>
     */
    public static function payloads(Document $document, ?string $status, XliffWriter $writer): array
    {
        return array_map(static fn (array $items): array => [
            'xliff' => $writer->write(
                new Document($document->sourceLang, $document->targetLang, $items),
                XliffWriter::VERSIONS[0]
            ),
            'status' => $status,
        ], array_chunk($document->items, self::CHUNK));
    }

    public function handle(array $payload): void
    {
        $results = $this->importer->import($this->reader->read((string) $payload['xliff']), $payload['status'] ?? null);
        $failed = array_filter($results, static fn (array $result): bool => $result['result'] === 'failed');

        if ($failed !== []) {
            DomainException::raise(implode("\n", array_map(
                static fn (array $result): string => "{$result['title']} (#{$result['id']}): {$result['message']}",
                $failed
            )));
        }
    }
}
