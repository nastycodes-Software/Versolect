<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Entities;

use Versolect\Domains\Translation\Enums\TranslationStatus;

/**
 * A Translation Group links every translated variant of a single logical
 * piece of content (a post, term, media item, ...) together.
 *
 * The "original" relation points to the source object in the source language.
 */
final class TranslationGroup
{
    /**
     * @param string      $uuid          Stable external identifier.
     * @param string      $sourceLang    ISO code of the source language.
     * @param TranslationStatus $status  Aggregated synchronization status.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $uuid,
        public readonly string $sourceLang,
        public readonly TranslationStatus $status,
        public readonly string $createdAt
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) ($data['id'] ?? 0),
            uuid: (string) ($data['uuid'] ?? ''),
            sourceLang: strtolower((string) ($data['sourceLang'] ?? $data['source_lang'] ?? '')),
            status: TranslationStatus::from((string) ($data['status'] ?? TranslationStatus::Draft->value)),
            createdAt: (string) ($data['createdAt'] ?? $data['created_at'] ?? ''),
        );
    }

    public function withSourceLang(string $sourceLang): self
    {
        return new self($this->id, $this->uuid, $sourceLang, $this->status, $this->createdAt);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'sourceLang' => $this->sourceLang,
            'status' => $this->status->value,
            'createdAt' => $this->createdAt,
        ];
    }
}
