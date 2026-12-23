<?php

declare(strict_types=1);

namespace Versolect\Domains\Routing;

/**
 * What every URL strategy needs to know about the site.
 */
final class UrlConfig
{
    public readonly string $scheme;
    public readonly string $host;
    /** Path of a site in a subdirectory, without trailing slash. */
    public readonly string $path;

    /**
     * @param string       $home  The site's home URL in the default language.
     * @param list<string> $codes
     */
    public function __construct(
        string $home,
        public readonly array $codes,
        public readonly string $default,
        public readonly bool $hideDefault = true
    ) {
        $parts = wp_parse_url($home) ?: [];
        $this->scheme = $parts['scheme'] ?? 'http';
        $this->host = strtolower(($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : ''));
        $this->path = rtrim($parts['path'] ?? '', '/');
    }

    public function hidesLanguage(string $code): bool
    {
        return $this->hideDefault && $code === $this->default;
    }

    /**
     * Split a URL of one of the given hosts into origin and the rest.
     *
     * @param list<string> $hosts
     * @return array{scheme: string, host: string, rest: string}|null
     */
    public static function split(string $url, array $hosts): ?array
    {
        if (preg_match('~^((?:https?:)?//)([^/?#]+)(.*)$~is', $url, $m) !== 1) {
            return null;
        }

        $host = strtolower($m[2]);

        return in_array($host, $hosts, true) ? ['scheme' => $m[1], 'host' => $m[2], 'rest' => $m[3]] : null;
    }
}
