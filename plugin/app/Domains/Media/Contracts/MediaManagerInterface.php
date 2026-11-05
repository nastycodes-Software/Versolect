<?php

declare(strict_types=1);

namespace Versolect\Domains\Media\Contracts;

/**
 * Manages per-language metadata for shared media attachments
 * (alt text, title, caption, description).
 */
interface MediaManagerInterface
{
    public function getAltText(int $attachmentId, string $languageCode): string;

    public function setAltText(int $attachmentId, string $languageCode, string $value): void;

    public function getTitle(int $attachmentId, string $languageCode): string;

    public function setTitle(int $attachmentId, string $languageCode, string $value): void;

    public function getCaption(int $attachmentId, string $languageCode): string;

    public function setCaption(int $attachmentId, string $languageCode, string $value): void;

    public function getDescription(int $attachmentId, string $languageCode): string;

    public function setDescription(int $attachmentId, string $languageCode, string $value): void;

    /**
     * Read all translatable metadata for one language.
     *
     * @return array{alt: string, title: string, caption: string, description: string}
     */
    public function all(int $attachmentId, string $languageCode): array;

    /**
     * Persist a subset of translatable metadata for one language.
     *
     * @param array<string, string> $values Keyed by field (alt, title, caption, description).
     */
    public function save(int $attachmentId, string $languageCode, array $values): void;
}
