<?php

declare(strict_types=1);

namespace Versolect\Tests\Plugins;

use Elementor\Plugin as ElementorPlugin;
use Versolect\Core\Plugin;
use Versolect\Integrations\Elementor;
use Versolect\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\RequiresMethod;

/**
 * Pages that the real Elementor saves and shows.
 */
#[RequiresMethod(ElementorPlugin::class, 'instance')]
final class ElementorTest extends IntegrationTestCase
{
    public function test_a_page_is_translated_and_shown(): void
    {
        $this->actAs('administrator');
        $target = $this->translated(['en' => 'vl-target', 'de' => 'vl-ziel']);
        $id = $this->post(['post_type' => 'page', 'post_title' => 'Landing', 'post_content' => '']);
        $this->content->setLanguage('post', $id, 'en');
        $widget = static fn (string $id, string $type, array $settings): array => [
            'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => [],
        ];
        $saved = ElementorPlugin::$instance->documents->get($id)->save(['elements' => [[
            'id' => 'aaaaaa1', 'elType' => 'container', 'settings' => [], 'elements' => [
                $widget('bbbbbb1', 'heading', ['title' => 'Welcome "home"', 'link' => ['url' => get_permalink($target['en'])]]),
                $widget('bbbbbb2', 'text-editor', ['editor' => '<p>Some <strong>bold</strong> words</p>']),
                $widget('bbbbbb3', 'button', ['text' => 'Buy now', 'size' => 'lg']),
                $widget('bbbbbb4', 'icon-list', ['icon_list' => [
                    ['_id' => 'ccccc1', 'text' => 'First point'], ['_id' => 'ccccc2', 'text' => 'Second point'],
                ]]),
            ],
        ]]]);
        $this->assertTrue($saved);
        // As opening the editor does.
        ElementorPlugin::$instance->documents->get($id)->set_is_built_with_elementor(true);

        $elementor = Plugin::app()->container()->get(Elementor::class);
        $texts = array_map(static fn (array $text): string => $text['text'], $elementor->read('post', $id));
        $this->assertEqualsCanonicalizing(
            ['Welcome "home"', '<p>Some <strong>bold</strong> words</p>', 'Buy now', 'First point', 'Second point'],
            array_values($texts)
        );

        $de = $this->content->createTranslation('post', $id, 'de');
        // Elementor has to find out itself which styles the new page needs.
        $this->assertSame('', get_post_meta($de, '_elementor_global_class_usage_indexed', true));
        $elementor->write('post', $id, $de, [
            array_search('Welcome "home"', $texts, true) => 'Willkommen "daheim"',
            array_search('Buy now', $texts, true) => 'Jetzt kaufen',
            array_search('Second point', $texts, true) => 'Zweiter Punkt',
        ]);
        wp_update_post(['ID' => $de, 'post_status' => 'publish']);

        $german = $this->show($de);
        $this->assertStringContainsString('Willkommen "daheim"', html_entity_decode($german));
        $this->assertStringContainsString('First point', $german);
        $this->assertStringContainsString('Jetzt kaufen', $german);
        $this->assertStringContainsString('Zweiter Punkt', $german);
        $this->assertStringContainsString((string) get_permalink($target['de']), $german);
        $this->assertStringNotContainsString('Buy now', $german);
        $this->assertStringContainsString('Buy now', $this->show($id));
        // Search and feeds use the plain text.
        $this->assertStringContainsString('Jetzt kaufen', get_post($de)->post_content);
    }

    private function show(int $id): string
    {
        return ElementorPlugin::$instance->frontend->get_builder_content($id);
    }
}
