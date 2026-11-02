<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Services;

use Versolect\Domains\Translation\Entities\TranslationGroup;
use Versolect\Domains\Translation\Entities\TranslationRelation;
use Versolect\Domains\Translation\Enums\TranslationStatus;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;

/**
 * Links objects across languages into translation groups and tracks their
 * synchronization status.
 */
final class TranslationManager
{
    public function __construct(private TranslationRepositoryInterface $repository)
    {
    }

    /**
     * Create a new translation group from a source object.
     */
    public function createGroup(string $sourceLang, string $objectType, int $objectId): TranslationGroup
    {
        $group = $this->repository->saveGroup(new TranslationGroup(
            0,
            uuid: wp_generate_uuid4(),
            sourceLang: strtolower($sourceLang),
            status: TranslationStatus::Draft,
            createdAt: (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s')
        ));

        $this->repository->saveRelation(new TranslationRelation(
            0,
            groupId: $group->id,
            languageCode: strtolower($sourceLang),
            objectType: $objectType,
            objectId: $objectId,
            isOriginal: true
        ));

        return $group;
    }

    /**
     * Resolve the related object id in a given language for a source object.
     */
    public function relatedObjectId(string $objectType, int $objectId, string $languageCode): ?int
    {
        foreach ($this->repository->relationsOfSameGroup($objectType, $objectId) as $candidate) {
            if ($candidate->languageCode === strtolower($languageCode)) {
                return $candidate->objectId;
            }
        }

        return null;
    }
}
