<?php

declare(strict_types=1);

namespace Versolect\Tests\Unit;

use Versolect\Domains\Routing\Contracts\UrlStrategyInterface;
use Versolect\Domains\Routing\Services\BrowserLanguage;
use Versolect\Domains\Routing\Strategies\HostStrategy;
use Versolect\Domains\Routing\Strategies\PrefixStrategy;
use Versolect\Domains\Routing\Strategies\QueryStrategy;
use Versolect\Domains\Routing\UrlConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RoutingTest extends TestCase
{
    private const CODES = ['en', 'de', 'pt-br'];

    /**
     * @return iterable<string, array{UrlStrategyInterface, string, string, string}>
     */
    public static function urls(): iterable
    {
        $config = new UrlConfig('https://site.test', self::CODES, 'en');
        $prefix = new PrefixStrategy($config);
        yield 'prefix' => [$prefix, 'https://site.test/about/', 'de', 'https://site.test/de/about/'];
        yield 'prefix home' => [$prefix, 'https://site.test/', 'de', 'https://site.test/de/'];
        yield 'prefix home without slash' => [$prefix, 'https://site.test', 'de', 'https://site.test/de'];
        yield 'prefix hidden for default' => [$prefix, 'https://site.test/about/', 'en', 'https://site.test/about/'];
        yield 'prefix region' => [$prefix, 'https://site.test/a?b=1#c', 'pt-br', 'https://site.test/pt-br/a?b=1#c'];
        yield 'prefix keeps similar slug' => [$prefix, 'https://site.test/design/', 'en', 'https://site.test/design/'];
        yield 'prefix query' => [$prefix, 'https://site.test/?p=5', 'de', 'https://site.test/de/?p=5'];
        yield 'prefix foreign' => [$prefix, 'https://other.test/about/', 'de', 'https://other.test/about/'];

        $shown = new PrefixStrategy(new UrlConfig('https://site.test', self::CODES, 'en', false));
        yield 'prefix shown for default' => [$shown, 'https://site.test/about/', 'en', 'https://site.test/en/about/'];

        $sub = new PrefixStrategy(new UrlConfig('http://localhost:8080/blog', self::CODES, 'en'));
        yield 'subdirectory' => [$sub, 'http://localhost:8080/blog/a/', 'de', 'http://localhost:8080/blog/de/a/'];
        yield 'outside subdirectory' => [$sub, 'http://localhost:8080/blogs/', 'de', 'http://localhost:8080/blogs/'];

        $query = new QueryStrategy($config);
        yield 'query' => [$query, 'https://site.test/a/?x=1#y', 'de', 'https://site.test/a/?x=1&lang=de#y'];
        yield 'query default' => [$query, 'https://site.test/a/?lang=de', 'en', 'https://site.test/a/'];
        yield 'query appended path' => [$query, 'https://site.test/a/?lang=de/feed/', 'de', 'https://site.test/a/feed/?lang=de'];

        $hosts = HostStrategy::subdomains(new UrlConfig('https://www.site.test', self::CODES, 'en'));
        yield 'subdomain' => [$hosts, 'https://www.site.test/a/', 'de', 'https://de.site.test/a/'];
        yield 'subdomain default' => [$hosts, 'https://de.site.test/a/', 'en', 'https://www.site.test/a/'];

        $domains = HostStrategy::domains($config, ['de' => 'site.de:8080']);
        yield 'domain' => [$domains, 'https://site.test/a/?b=1', 'de', 'https://site.de:8080/a/?b=1'];
        yield 'domain missing' => [$domains, 'https://site.de:8080/a/', 'pt-br', 'https://site.test/a/?lang=pt-br'];
    }

    #[DataProvider('urls')]
    public function test_localizes_urls(UrlStrategyInterface $strategy, string $url, string $code, string $expected): void
    {
        $this->assertSame($expected, $strategy->localize($url, $code));
        $this->assertSame($expected, $strategy->localize($expected, $code), 'idempotent');

        // Through any other language and back.
        $this->assertSame($expected, $strategy->localize($strategy->localize($url, 'pt-br'), $code));
    }

    public function test_detects_the_language(): void
    {
        $config = new UrlConfig('https://site.test', self::CODES, 'en');
        $prefix = new PrefixStrategy($config);
        $this->assertSame('de', $prefix->detect('https://site.test/de/about/'));
        $this->assertSame('de', $prefix->detect('https://site.test/DE'));
        $this->assertNull($prefix->detect('https://site.test/design/'));
        $this->assertNull($prefix->detect('https://evil.test/de/'));
        $this->assertSame('https://site.test/', $prefix->strip('https://site.test/de'));

        $this->assertSame('de', (new QueryStrategy($config))->detect('https://site.test/?a=1&lang=de'));
        $this->assertNull((new QueryStrategy($config))->detect('https://site.test/?lang=xx'));

        $domains = HostStrategy::domains($config, ['de' => 'site.de', 'xx' => 'unknown.test']);
        $this->assertSame('de', $domains->detect('https://SITE.de/about/'));
        $this->assertSame('pt-br', $domains->detect('https://site.test/?lang=pt-br'));
        $this->assertNull($domains->detect('https://site.test/'));
        $this->assertSame(['site.test', 'site.de'], $domains->hosts());
    }

    public function test_matches_browser_languages(): void
    {
        $this->assertSame('de', BrowserLanguage::match('fr;q=0.9, de-AT, en;q=0.8', self::CODES));
        $this->assertSame('pt-br', BrowserLanguage::match('pt-PT,en;q=0.5', self::CODES));
        $this->assertSame('en', BrowserLanguage::match('de;q=0, en;q=0.1', self::CODES));
        $this->assertNull(BrowserLanguage::match('', self::CODES));
        $this->assertNull(BrowserLanguage::match('ja, *;q=0.5', self::CODES));
    }
}
