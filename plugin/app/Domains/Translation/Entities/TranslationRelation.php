<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Entities;

/**
 * A single language binding inside a translation group: it connects a concrete
 * object (post, term, ...) in a specific language to the group.
 */
final class TranslationRelation
{
    public function __construct(
        public readonly int $id,
        public readonly int $groupId,
        public readonly string $languageCode,
        public readonly string $objectType,
        public readonly int $objectId,
        public readonly bool $isOriginal = false,
        public readonly string $updatedAt = '',
        /** The content is kept identical to the original's. */
        public readonly bool $isMirror = false
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) ($data['id'] ?? 0),
            groupId: (int) ($data['groupId'] ?? $data['group_id'] ?? 0),
            languageCode: strtolower((string) ($data['languageCode'] ?? $data['language_code'] ?? '')),
            objectType: (string) ($data['objectType'] ?? $data['object_type'] ?? ''),
            objectId: (int) ($data['objectId'] ?? $data['object_id'] ?? 0),
            isOriginal: (bool) ($data['isOriginal'] ?? $data['is_original'] ?? false),
            updatedAt: (string) ($data['updatedAt'] ?? $data['updated_at'] ?? ''),
            isMirror: (bool) ($data['isMirror'] ?? $data['is_mirror'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'groupId' => $this->groupId,
            'languageCode' => $this->languageCode,
            'objectType' => $this->objectType,
            'objectId' => $this->objectId,
            'isOriginal' => $this->isOriginal,
            'updatedAt' => $this->updatedAt,
            'isMirror' => $this->isMirror,
        ];
    }

    public function withId(int $id): self
    {
        return $this->with(id: $id);
    }

    public function with(
        ?int $id = null,
        ?string $languageCode = null,
        ?bool $isOriginal = null,
        ?bool $isMirror = null
    ): self {
        return new self(
            id: $id ?? $this->id,
            groupId: $this->groupId,
            languageCode: $languageCode ?? $this->languageCode,
            objectType: $this->objectType,
            objectId: $this->objectId,
            isOriginal: $isOriginal ?? $this->isOriginal,
            updatedAt: $this->updatedAt,
            isMirror: $isMirror ?? $this->isMirror,
        );
    }
}
