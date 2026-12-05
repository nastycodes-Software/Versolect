<?php

declare(strict_types=1);

namespace Versolect\Domains\MachineTranslation\Exceptions;

/**
 * The language model did not answer. The message can come from the provider.
 */
final class ModelException extends \RuntimeException
{
    /**
     * @param bool $isTemporary Whether it can work later without any change.
     */
    public function __construct(string $message, public readonly bool $isTemporary)
    {
        parent::__construct($message);
    }
}
