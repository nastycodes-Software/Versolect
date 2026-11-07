<?php

declare(strict_types=1);

namespace Versolect\Domains\Routing\Strategies;

use Versolect\Domains\Routing\Contracts\UrlStrategyInterface;
use Versolect\Domains\Routing\UrlConfig;

/**
 * https://site.test/de/about/
 */
final class PrefixStrategy implements UrlStrategyInterface
{
    public function __construct(private UrlConfig $config)
    {
    }

    public function detect(string $url): ?string
    {
        return $this->parse($url)['code'] ?? null;
    }

    public function localize(string $url, string $code): string
    {
        $prefix = $this->config->hidesLanguage($code) ? '' : '/' . $code;

        return $this->build($url, $prefix);
    }

    /**
     * The URL without any language, as WordPress knows it.
     */
    public function strip(string $url): string
    {
        return $this->build($url, '');
    }

    public function hosts(): array
    {
        return [$this->config->host];
    }

    private function build(string $url, string $prefix): string
    {
        $parts = $this->parse($url);

        if ($parts === null) {
            return $url;
        }

        $rest = $parts['rest'];

        // "/de" without its prefix is the home page, not an empty path.
        if ($parts['code'] !== null && $prefix === '' && !str_starts_with($rest, '/')) {
            $rest = '/' . $rest;
        }

        return $parts['origin'] . $prefix . $rest;
    }

    /**
     * @return array{origin: string, code: ?string, rest: string}|null
     */
    private function parse(string $url): ?array
    {
        $parts = UrlConfig::split($url, $this->hosts());
        $path = $this->config->path;

        if ($parts === null || preg_match('~^' . preg_quote($path, '~') . '(?=[/?#]|$)~', $parts['rest']) !== 1) {
            return null;
        }

        $origin = $parts['scheme'] . $parts['host'] . $path;
        $rest = substr($parts['rest'], strlen($path));
        $code = null;

        if (preg_match('~^/([a-z0-9-]+)(?=[/?#]|$)~i', $rest, $m) === 1) {
            $candidate = strtolower($m[1]);

            if (in_array($candidate, $this->config->codes, true)) {
                $code = $candidate;
                $rest = substr($rest, strlen($m[0]));
            }
        }

        return ['origin' => $origin, 'code' => $code, 'rest' => $rest];
    }
}
