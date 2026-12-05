<?php

declare(strict_types=1);

namespace Versolect\Domains\Jobs\Handlers;

use Versolect\Content\Access;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Jobs\Contracts\JobHandlerInterface;
use Versolect\Domains\MachineTranslation\Exceptions\ModelException;
use Versolect\Domains\MachineTranslation\Services\Assistant;

/**
 * Translates one post into one language with AI, as a draft.
 */
final class AiTranslateHandler implements JobHandlerInterface
{
    public function __construct(private Assistant $assistant, private Access $access)
    {
    }

    public static function type(): string
    {
        return 'ai-translate';
    }

    public function handle(array $payload): void
    {
        $id = (int) ($payload['objectId'] ?? 0);

        if (get_current_user_id() !== 0 && !$this->access->canTranslate('post', $id)) {
            DomainException::raise(__('The user may not translate this.', 'versolect'));
        }

        try {
            $this->assistant->draft($id, (string) ($payload['language'] ?? ''));
        } catch (ModelException $e) {
            // Everything else is tried again, and goes on where it stopped.
            throw $e->isTemporary ? $e : new DomainException($e->getMessage(), 0, $e);
        }
    }
}
