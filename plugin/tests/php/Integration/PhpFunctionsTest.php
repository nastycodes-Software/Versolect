<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Tests\Support\Documentation;

/**
 * Functions for themes and plugins that create content, and the examples of
 * docs/PHP-API.md.
 */
final class PhpFunctionsTest extends IntegrationTestCase
{
    public function test_link_existing_content(): void
    {
        $ids = ['en' => $this->post(), 'de' => $this->post(), 'fr' => $this->post()];
        versolect_link_translations(['en' => $ids['en'], 'de' => $ids['de']]);
        versolect_link_translations(['de' => $ids['de'], 'fr' => $ids['fr']]);
        versolect_link_translations($ids);

        $this->assertEqualsCanonicalizing($ids, versolect_translations($ids['fr']));
        $this->assertTrue($this->content->getTranslations('post', $ids['en'])['en']['isOriginal']);

        $term = (int) wp_insert_term('Vl News', 'category')['term_id'];
        versolect_set_language($term, 'de', 'term');
        $this->assertSame('de', versolect_language_of('term', $term));
    }

    public function test_rules_are_not_broken_silently(): void
    {
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);

        foreach (
            [
                static fn () => versolect_set_language($ids['de'], 'en'),
                static fn () => versolect_set_language($ids['de'], 'xx'),
                fn () => versolect_link_translations(['en' => $ids['en'], 'de' => $this->post()]),
            ] as $i => $call
        ) {
            try {
                $call();
                $this->fail("Call {$i} was accepted.");
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame($ids, versolect_translations($ids['en']));
    }

    public function test_documented_way_to_create_content(): void
    {
        foreach (Documentation::examples(Documentation::all()['docs/PHP-API.md']) as $code) {
            if (str_contains($code, 'function myplugin_create_pages') && !function_exists('myplugin_create_pages')) {
                eval($code);
            }
        }

        foreach (get_posts(['post_type' => 'page', 'name' => 'team', 'lang' => '']) as $page) {
            wp_delete_post($page->ID, true);
        }

        $ids = myplugin_create_pages();
        $this->assertSame($this->home() . '/team/', get_permalink($ids['en']));
        $this->assertSame($this->home() . '/de/team/', get_permalink($ids['de']));

        $this->visit('/');
        $pages = static fn (array $args): array => array_column(get_posts($args + ['post_type' => 'page', 'name' => 'team']), 'ID');
        $this->assertSame([$ids['en']], $pages([]));
        $this->assertSame([$ids['de']], $pages(['lang' => 'de']));
        $this->assertCount(2, $pages(['lang' => '']));
    }
}
