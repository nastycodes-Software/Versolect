<?php

declare(strict_types=1);

namespace Versolect\Core\Exceptions;

use Exception;

/**
 * A rule that was violated. The message is for people: REST answers with it,
 * and WP-CLI prints it.
 */
class DomainException extends Exception
{
    /**
     * @param string $message Translated text, with placeholders for sprintf().
     */
    public static function raise(string $message, string|int ...$values): never
    {
        // Plain text. Whoever shows it as HTML has to escape it, as with any other text.
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        throw new self($values === [] ? $message : vsprintf($message, $values));
    }
}
