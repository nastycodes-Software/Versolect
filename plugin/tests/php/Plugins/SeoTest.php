<?php

declare(strict_types=1);

namespace Versolect\Tests\Plugins;

use Versolect\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\RequiresFunction;

/**
 * Fields of the real Yoast SEO and Rank Math. Only one of them can be active.
 */
final class SeoTest extends IntegrationTestCase
{
    #[RequiresFunction('YoastSEO')]
    public function test_yoast(): void
    {
        $category = (int) wp_insert_term('Vl News', 'category')['term_id'];
        $this->content->setLanguage('term', $category, 'en');
        \WPSEO_Taxonomy_Meta::set_values($category, 'category', ['wpseo_title' => 'News title', 'wpseo_noindex' => 'noindex']);
        $id = $this->post(['post_title' => 'A', 'post_name' => 'vl-a', 'post_category' => [$category]]);
        $this->content->setLanguage('post', $id, 'en');
        \WPSEO_Meta::set_value('title', 'Search title', $id);
        \WPSEO_Meta::set_value('metadesc', 'Search text', $id);
        \WPSEO_Meta::set_value('canonical', 'https://a.example/', $id);

        $de = $this->content->createTranslation('post', $id, 'de');
        $german = $this->content->createTranslation('term', $category, 'de');
        $this->assertSame(['Search title', 'Search text', ''], [
            \WPSEO_Meta::get_value('title', $de), \WPSEO_Meta::get_value('metadesc', $de), \WPSEO_Meta::get_value('canonical', $de),
        ]);
        $this->assertSame('News title', \WPSEO_Taxonomy_Meta::get_term_meta($german, 'category', 'title'));

        wp_update_post(['ID' => $de, 'post_status' => 'publish', 'post_name' => 'vl-b']);
        $this->visit('/de/vl-b/');
        $this->assertSame($this->home() . '/de/vl-b/', YoastSEO()->meta->for_post($de)->canonical);
    }

    #[RequiresFunction('rank_math')]
    public function test_rank_math(): void
    {
        $id = $this->post(['post_title' => 'A', 'post_name' => 'vl-a']);
        $this->content->setLanguage('post', $id, 'en');
        update_post_meta($id, 'rank_math_title', 'Search title');
        update_post_meta($id, 'rank_math_description', 'Search text');
        update_post_meta($id, 'rank_math_canonical_url', 'https://a.example/');
        $de = $this->content->createTranslation('post', $id, 'de');
        $this->assertSame(['Search title', 'Search text', ''], array_map(
            static fn (string $key): string => (string) \RankMath\Post::get_meta($key, $de),
            ['title', 'description', 'canonical_url']
        ));
    }
}
