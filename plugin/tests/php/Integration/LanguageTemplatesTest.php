<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

final class LanguageTemplatesTest extends IntegrationTestCase
{
    public function test_parts_of_a_language_replace_the_original(): void
    {
        $this->part('vl-foot', 'All languages');
        $this->part('vl-foot-de', 'Nur deutsch');
        $block = '<!-- wp:template-part {"slug":"vl-foot"} /-->';

        $this->visit('/de/');
        $this->assertStringContainsString('Nur deutsch', do_blocks($block));
        $this->visit('/fr/');
        $this->assertStringContainsString('All languages', do_blocks($block));
    }

    public function test_templates_of_a_language_come_first(): void
    {
        $this->assertSame(['home.php'], apply_filters('home_template_hierarchy', ['home.php']));
        $this->visit('/de/');
        $this->assertSame(
            ['landing-de', 'landing', 'page-about-de.php', 'page-about.php', 'page.php'],
            apply_filters('page_template_hierarchy', ['landing', 'page-about.php', 'page.php'])
        );
        $this->assertSame(['front-page-de.php', 'front-page.php'], apply_filters('frontpage_template_hierarchy', ['front-page.php']));
    }

    private function part(string $slug, string $text): void
    {
        $id = $this->post([
            'post_type' => 'wp_template_part', 'post_name' => $slug, 'post_title' => $slug,
            'post_content' => "<!-- wp:paragraph --><p>{$text}</p><!-- /wp:paragraph -->",
        ]);
        wp_set_object_terms($id, get_stylesheet(), 'wp_theme');
    }
}
