<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\WordPress;

/**
 * What the current request says, without the slashes WordPress adds to it.
 *
 * Nothing here is proof that somebody wanted a change. Code that changes
 * something checks a nonce, or is called by WordPress after it did.
 */
final class Request
{
    /**
     * A value of the address, or null if it is missing or a list.
     */
    public static function query(string $key): ?string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above.
        return isset($_GET[$key]) && is_string($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : null;
    }

    /**
     * A value of a form, or null if it is missing or a list.
     */
    public static function posted(string $key): ?string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- See above.
        return isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : null;
    }

    /**
     * A header, such as "HTTP_HOST", or an empty text.
     */
    public static function header(string $key): string
    {
        return isset($_SERVER[$key]) ? sanitize_text_field(wp_unslash((string) $_SERVER[$key])) : '';
    }

    /**
     * Path and query exactly as requested. Escape it for output.
     */
    public static function uri(): string
    {
        // Cleaning would remove encoded letters: "/%C3%BCber-uns/" is a normal address.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        return isset($_SERVER['REQUEST_URI']) ? wp_unslash((string) $_SERVER['REQUEST_URI']) : '/';
    }
}
