<?php

declare(strict_types=1);

namespace Versolect\Domains\Routing\Contracts;

/**
 * How a URL names its language: path prefix, host or query parameter.
 *
 * URLs of other sites are returned unchanged. localize() is idempotent and
 * replaces a language the URL already names.
 */
interface UrlStrategyInterface
{
    /**
     * The language a URL names, or null when it names none.
     */
    public function detect(string $url): ?string;

    public function localize(string $url, string $code): string;

    /**
     * Hosts (with port, if any) that belong to this site.
     *
     * @return list<string>
     */
    public function hosts(): array;
}
