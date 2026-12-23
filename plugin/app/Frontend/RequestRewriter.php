<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Infrastructure\WordPress\Request;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Hides the language prefix and translated URL bases from WordPress while it
 * resolves the request, so every existing rewrite rule works in every language.
 * Everybody else keeps seeing the real request URI.
 */
final class RequestRewriter
{
    private ?string $original = null;

    public function __construct(private Router $router)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('do_parse_request', [$this, 'strip'], PHP_INT_MAX);
        // Before rest_api_loaded(), which ends the request.
        $wp->addAction('parse_request', [$this, 'restore'], PHP_INT_MIN);
    }

    public function strip(bool $parse): bool
    {
        if ($parse && $this->router->requested() !== null) {
            // WordPress expects slashes in it.
            $this->original = wp_slash(Request::uri());
            $_SERVER['REQUEST_URI'] = wp_slash(self::path($this->router->internal($this->router->requestUrl())));
        }

        return $parse;
    }

    private static function path(string $url): string
    {
        return substr($url, (int) strpos($url, '/', strpos($url, '://') + 3));
    }

    public function restore(): void
    {
        if ($this->original !== null) {
            $_SERVER['REQUEST_URI'] = $this->original;
            $this->original = null;
        }
    }
}
