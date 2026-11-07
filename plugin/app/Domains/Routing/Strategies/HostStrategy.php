<?php

declare(strict_types=1);

namespace Versolect\Domains\Routing\Strategies;

use Versolect\Domains\Routing\Contracts\UrlStrategyInterface;
use Versolect\Domains\Routing\UrlConfig;

/**
 * One host per language: https://de.site.test/about/ or https://site.de/about/.
 *
 * The default language stays on the site's own host. A language without a host
 * remains reachable there through the query parameter.
 */
final class HostStrategy implements UrlStrategyInterface
{
    /** @var array<string, string> Language code => host. */
    private array $map;

    /**
     * @param array<string, string> $map
     */
    public function __construct(private UrlConfig $config, array $map)
    {
        $this->map = array_intersect_key($map, array_flip($config->codes));
    }

    public static function subdomains(UrlConfig $config): self
    {
        $base = (string) preg_replace('~^www\.~', '', $config->host);
        $map = [];

        foreach ($config->codes as $code) {
            if (!$config->hidesLanguage($code)) {
                $map[$code] = $code . '.' . $base;
            }
        }

        return new self($config, $map);
    }

    /**
     * @param array<string, string> $domains Language code => host.
     */
    public static function domains(UrlConfig $config, array $domains): self
    {
        unset($domains[$config->default]);

        return new self($config, $domains);
    }

    public function detect(string $url): ?string
    {
        $parts = UrlConfig::split($url, $this->hosts());

        if ($parts === null) {
            return null;
        }

        $code = array_search(strtolower($parts['host']), $this->map, true);

        return $code !== false ? $code : $this->query()->detect($url);
    }

    public function localize(string $url, string $code): string
    {
        $parts = UrlConfig::split($url, $this->hosts());

        if ($parts === null) {
            return $url;
        }

        $byHost = isset($this->map[$code]) || $code === $this->config->default;
        $url = $this->query()->localize(
            $parts['scheme'] . $this->config->host . $parts['rest'],
            $byHost ? $this->config->default : $code
        );

        return isset($this->map[$code])
            ? $parts['scheme'] . $this->map[$code] . substr($url, strlen($parts['scheme'] . $this->config->host))
            : $url;
    }

    public function hosts(): array
    {
        return array_values(array_unique([$this->config->host, ...array_values($this->map)]));
    }

    private function query(): QueryStrategy
    {
        return new QueryStrategy(new UrlConfig(
            $this->config->scheme . '://' . $this->config->host,
            $this->config->codes,
            $this->config->default
        ));
    }
}
