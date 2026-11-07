<?php

declare(strict_types=1);

namespace Versolect\Domains\Routing\Services;

/**
 * Matches an Accept-Language header against the site's languages.
 */
final class BrowserLanguage
{
    /**
     * @param list<string> $codes
     */
    public static function match(string $header, array $codes): ?string
    {
        $wanted = [];

        foreach (explode(',', $header) as $entry) {
            if (preg_match('~^\s*([a-z]{1,8}(?:-[a-z0-9]{1,8})*)\s*(?:;\s*q\s*=\s*([0-9.]+))?\s*$~i', $entry, $m) === 1) {
                $wanted[strtolower($m[1])] ??= (float) ($m[2] ?? 1);
            }
        }

        arsort($wanted);

        foreach ($wanted as $tag => $quality) {
            if ($quality <= 0) {
                continue;
            }

            $primary = explode('-', (string) $tag)[0];

            foreach ([$tag, $primary] as $candidate) {
                if (in_array($candidate, $codes, true)) {
                    return (string) $candidate;
                }
            }

            foreach ($codes as $code) {
                if (explode('-', $code)[0] === $primary) {
                    return $code;
                }
            }
        }

        return null;
    }
}
