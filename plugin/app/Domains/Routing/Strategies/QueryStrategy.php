<?php

declare(strict_types=1);

namespace Versolect\Domains\Routing\Strategies;

use Versolect\Domains\Routing\Contracts\UrlStrategyInterface;
use Versolect\Domains\Routing\UrlConfig;

/**
 * https://site.test/about/?lang=de
 */
final class QueryStrategy implements UrlStrategyInterface
{
    public const PARAM = 'lang';

    public function __construct(private UrlConfig $config)
    {
    }

    public function detect(string $url): ?string
    {
        if (
            UrlConfig::split($url, $this->hosts()) === null
            || preg_match('~[?&]' . self::PARAM . '=([a-z0-9-]+)~i', explode('#', $url, 2)[0], $m) !== 1
        ) {
            return null;
        }

        $code = strtolower($m[1]);

        return in_array($code, $this->config->codes, true) ? $code : null;
    }

    public function localize(string $url, string $code): string
    {
        if (UrlConfig::split($url, $this->hosts()) === null) {
            return $url;
        }

        [$url, $fragment] = explode('#', $url, 2) + [1 => null];
        [$path, $query] = explode('?', $url, 2) + [1 => ''];
        $args = [];

        foreach (explode('&', $query) as $arg) {
            if ($arg === '') {
                continue;
            }

            if (preg_match('~^' . self::PARAM . '=[^/]*(/.*)?$~', $arg, $m) !== 1) {
                $args[] = $arg;
            } elseif (isset($m[1])) {
                // Core appends "feed/", "page/2/" etc. to permalinks as text.
                $path = rtrim($path, '/') . $m[1];
            }
        }

        if (!$this->config->hidesLanguage($code)) {
            $args[] = self::PARAM . '=' . $code;
        }

        return $path
            . ($args === [] ? '' : '?' . implode('&', $args))
            . ($fragment === null ? '' : '#' . $fragment);
    }

    public function hosts(): array
    {
        return [$this->config->host];
    }
}
