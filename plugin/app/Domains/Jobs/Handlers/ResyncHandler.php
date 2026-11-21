<?php

declare(strict_types=1);

namespace Versolect\Domains\Jobs\Handlers;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Jobs\Contracts\JobHandlerInterface;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;

/**
 * Applies the synchronization settings to existing translations. Only
 * administrators can order this, so it does not check single objects.
 */
final class ResyncHandler implements JobHandlerInterface
{
    private const CHUNK = 20;

    public function __construct(private ContentTranslationService $content)
    {
    }

    public static function type(): string
    {
        return 'resync';
    }

    /**
     * Order it for everything that has translations.
     *
     * @return int Number of groups.
     */
    public static function all(TranslationRepositoryInterface $repository, Scheduler $scheduler): int
    {
        $groups = $repository->translatedGroups();
        $scheduler->push(self::type(), array_map(
            static fn (array $ids): array => ['groupIds' => $ids],
            array_chunk($groups, self::CHUNK)
        ));

        return count($groups);
    }

    public function handle(array $payload): void
    {
        foreach ((array) ($payload['groupIds'] ?? []) as $id) {
            try {
                $this->content->resyncGroup((int) $id);
            } catch (DomainException) {
                // Deleted since then.
                continue;
            }
        }
    }
}
