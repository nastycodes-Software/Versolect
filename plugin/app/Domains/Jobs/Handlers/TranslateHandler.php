<?php

declare(strict_types=1);

namespace Versolect\Domains\Jobs\Handlers;

use Versolect\Content\Access;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Jobs\Contracts\JobHandlerInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;

/**
 * Creates the missing translations of one post or term.
 */
final class TranslateHandler implements JobHandlerInterface
{
    public function __construct(private ContentTranslationService $content, private Access $access)
    {
    }

    public static function type(): string
    {
        return 'translate';
    }

    public function handle(array $payload): void
    {
        $type = (string) ($payload['objectType'] ?? '');
        $id = (int) ($payload['objectId'] ?? 0);

        // Without a user it was ordered by WP-CLI, which has no limits.
        if (get_current_user_id() !== 0 && !$this->access->canTranslate($type, $id)) {
            DomainException::raise(__('The user may not translate this.', 'versolect'));
        }

        $this->content->createMissing($type, $id, (array) ($payload['languages'] ?? []), $payload['copyContent'] ?? null);
    }
}
