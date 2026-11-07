<?php

declare(strict_types=1);

namespace Versolect\Tests\Unit;

use Versolect\Domains\Routing\UrlBases;
use Versolect\Domains\Settings\Entities\Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UrlBasesTest extends TestCase
{
    /** @return iterable<array{string, string}> WordPress path, German path. */
    public static function paths(): iterable
    {
        yield 'single' => ['/product/lamp/?a=1#b', '/produkt/lamp/?a=1#b'];
        yield 'archive' => ['/product/', '/produkt/'];
        yield 'archive without slash' => ['/product', '/produkt'];
        yield 'archive with query' => ['/product?a=1', '/produkt?a=1'];
        yield 'term' => ['/category/news/', '/thema/news/'];
        yield 'no page of its own' => ['/category/', '/category/'];
        yield 'longest base' => ['/product/type/big/', '/produkt-art/big/'];
        yield 'similar slug' => ['/products/lamp/', '/products/lamp/'];
        yield 'not at the start' => ['/a/product/lamp/', '/a/product/lamp/'];
        yield 'other script' => ['/tag/x/', '/%D8%B9%D9%84%D8%A7%D9%85%D8%A9/x/'];
        yield 'swapped' => ['/one/x/', '/two/x/'];
        yield 'swapped back' => ['/two/x/', '/one/x/'];
    }

    #[DataProvider('paths')]
    public function test_translates_paths(string $path, string $german): void
    {
        $bases = new UrlBases();
        $bases->add('product', true, ['de' => 'produkt']);
        $bases->add('product/type', false, ['de' => 'produkt-art']);
        $bases->add('category', false, ['de' => 'thema']);
        $bases->add('tag', false, ['de' => 'علامة']);
        $bases->add('one', false, ['de' => 'two']);
        $bases->add('two', false, ['de' => 'one']);

        $this->assertSame($german, $bases->translate($path, 'de'));
        $this->assertSame($path, $bases->restore($german, 'de'));
        $this->assertSame($path, $bases->translate($path, 'fr'));
    }

    public function test_settings_accept_valid_slugs_only(): void
    {
        $settings = Settings::fromArray(['slugs' => [
            'post:product' => ['DE' => ' /Produkt/ ', 'fr' => '../x', 'es' => ''],
            'archive:product' => ['de' => 'alle-produkte'],
            'term:genre' => ['ar' => 'علامة/نوع'],
            'author' => ['de' => 'autor'],
            'post:../x' => ['de' => 'x'],
            'page' => ['de' => 'x'],
        ]]);

        $this->assertSame([
            'post:product' => ['de' => 'produkt'],
            'archive:product' => ['de' => 'alle-produkte'],
            'term:genre' => ['ar' => 'علامة/نوع'],
            'author' => ['de' => 'autor'],
        ], $settings->slugs);
    }
}
