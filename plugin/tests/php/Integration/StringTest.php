<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;

final class StringTest extends IntegrationTestCase
{
    public function test_site_title_in_the_language_of_the_page(): void
    {
        update_option('blogname', 'Tom &amp; Co');
        $this->translate('WordPress', 'blogname', 'de', 'Tom & Söhne <b>');

        $this->visit('/de/');
        $this->assertSame('Tom &amp; Söhne &lt;b&gt;', get_bloginfo('name'));
        $this->visit('/');
        $this->assertSame('Tom &amp; Co', get_bloginfo('name'));
        $this->visit('/fr/');
        $this->assertSame('Tom &amp; Co', get_bloginfo('name'), 'falls back to the original');
        add_filter('versolect_is_frontend', '__return_false', 99);
        $this->visit('/de/');
        $this->assertSame('Tom &amp; Co', get_bloginfo('name'), 'the admin sees the original');
        remove_filter('versolect_is_frontend', '__return_false', 99);
    }

    public function test_options_of_other_plugins(): void
    {
        update_option('vl_theme', ['footer' => ['text' => 'Hello', 'color' => 'red'], 'slides' => [['title' => 'A'], ['title' => 'B']]]);
        versolect_translate_option('vl_theme', ['footer.text', 'slides.*.title'], 'Theme');
        $this->translate('Theme', 'vl_theme.footer.text', 'de', 'Hallo');
        $this->translate('Theme', 'vl_theme.slides.1.title', 'de', 'B de');

        $this->visit('/de/');
        $value = get_option('vl_theme');
        $this->assertSame(['footer' => ['text' => 'Hallo', 'color' => 'red'], 'slides' => [['title' => 'A'], ['title' => 'B de']]], $value);

        // Reading, changing and storing it must not lose the original.
        $value['footer']['color'] = 'blue';
        $value['slides'][0]['title'] = 'New';
        update_option('vl_theme', $value);
        $this->visit('/');
        $this->assertSame(['footer' => ['text' => 'Hello', 'color' => 'blue'], 'slides' => [['title' => 'New'], ['title' => 'B']]], get_option('vl_theme'));
    }

    public function test_widgets(): void
    {
        update_option('widget_text', [7 => ['title' => 'News', 'text' => "One\nTwo", 'filter' => true], '_multiwidget' => 1]);
        update_option('widget_block', [8 => ['content' => '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->'], '_multiwidget' => 1]);
        wp_set_sidebars_widgets(['wp_inactive_widgets' => ['text-9'], 'vl-side' => ['text-7', 'block-8']]);
        $list = fn (string $column): array => array_column(
            array_filter($this->strings()->all(), static fn (array $s): bool => $s['context'] === 'Widgets'),
            $column,
            'name'
        );
        $this->assertSame([], $list('value'), 'the theme does not show this area');
        register_sidebar(['id' => 'vl-side']);
        $this->assertSame(['text-7.title' => false, 'text-7.text' => true, 'block-8.content.' . substr(md5('Hi'), 0, 12) => false], $list('isMultiline'));
        $this->translate('Widgets', 'text-7.title', 'de', 'Neues');
        // As it was done at first: with its markup.
        $this->translateWhole('block-8.content', '<!-- wp:paragraph --><p>Hallo</p><!-- /wp:paragraph -->');
        $this->assertArrayHasKey('block-8.content', $list('value'), 'can still be changed');

        $this->visit('/de/');
        $this->assertSame(['Neues', "One\nTwo"], array_values(array_slice($this->widget('text-7'), 0, 2)));
        $this->assertStringContainsString('Hallo', $this->widget('block-8')['content']);
        $this->visit('/');
        $this->assertSame('News', $this->widget('text-7')['title']);
        unregister_sidebar('vl-side');
    }

    public function test_block_widgets_show_only_their_texts(): void
    {
        $content = '<!-- wp:group --><div class="wp-block-group"><!-- wp:heading --><h2>News &amp; more</h2><!-- /wp:heading -->'
            . '<!-- wp:latest-posts /--></div><!-- /wp:group --><!-- wp:paragraph --><p>Read <a href="/x">all</a></p><!-- /wp:paragraph -->'
            . '<!-- wp:search {"label":"Find it"} /-->';
        update_option('widget_block', [3 => ['content' => '<!-- wp:search /-->'], 4 => ['content' => $content], '_multiwidget' => 1]);
        wp_set_sidebars_widgets(['vl-side' => ['block-3', 'block-4']]);
        register_sidebar(['id' => 'vl-side']);
        $strings = array_values(array_filter($this->strings()->all(), static fn (array $s): bool => $s['context'] === 'Widgets'));
        $this->assertSame(['News &amp; more', 'Read <a href="/x">all</a>', 'Find it'], array_column($strings, 'value'));

        foreach (['Neues &amp; mehr', '<a href="/y">Alles</a> lesen', 'Finde "es" -->'] as $i => $text) {
            $this->strings()->save($strings[$i]['key'], 'de', $text);
        }

        $this->visit('/de/');
        $blocks = parse_blocks($this->widget('block-4')['content']);
        $this->assertStringContainsString('<h2>Neues &amp; mehr</h2>', serialize_block($blocks[0]));
        $this->assertSame('<p><a href="/y">Alles</a> lesen</p>', $blocks[1]['innerHTML']);
        $this->assertSame('Finde "es" --&gt;', $blocks[2]['attrs']['label']);
        $this->visit('/fr/');
        $this->assertSame($content, $this->widget('block-4')['content']);
        unregister_sidebar('vl-side');
    }

    public function test_formats_of_dates_belong_to_a_language(): void
    {
        update_option('date_format', 'F j, Y');
        $this->assertNotContains('date_format', array_column($this->strings()->all(), 'name'));
        // Stored before they moved.
        $this->translate('WordPress', 'date_format', 'de', 'j. F Y');
        $this->actAs('administrator');
        $language = fn (): array => $this->request('GET', '/languages/de')->get_data()['data'];
        $this->assertSame(['j. F Y', ''], [$language()['dateFormat'], $language()['timeFormat']]);

        $saved = $this->request('PATCH', '/languages/de', ['dateFormat' => 'j \d\e F', 'timeFormat' => 'H:i'])->get_data()['data'];
        $this->assertSame(['j \d\e F', 'H:i', 'Deutsch'], [$saved['dateFormat'], $saved['timeFormat'], $saved['nativeName']]);
        $this->request('PATCH', '/languages/de', ['flag' => 'x']);
        $this->visit('/de/');
        $this->assertSame(['j \d\e F', 'H:i'], [get_option('date_format'), get_option('time_format')]);
        $this->visit('/');
        $this->assertSame('F j, Y', get_option('date_format'));
        $this->request('PATCH', '/languages/de', ['dateFormat' => '']);
        $this->assertSame('', $language()['dateFormat']);

        $locale = get_locale();
        $choices = $this->request('GET', '/languages/de/formats', ['date' => 'Y'])->get_data()['data'];
        $this->assertSame(['', 'Y'], [$choices['dateFormat'][0]['format'], array_slice($choices['dateFormat'], -1)[0]['format']]);
        $this->assertSame(wp_date('Y'), array_slice($choices['dateFormat'], -1)[0]['preview']);
        $this->assertContains('H:i', array_column($choices['timeFormat'], 'format'));
        $this->assertSame($locale, get_locale());
        $this->actAs('editor');
        $this->assertSame(403, $this->request('GET', '/languages/de/formats')->get_status());
    }

    public function test_registered_strings_over_rest(): void
    {
        $value = 'Read more';
        $register = static function () use (&$value): void {
            versolect_register_string('Shop', 'more', $value);
            versolect_register_string('Shop', 'empty', ' ');
        };
        add_action('versolect_register_strings', $register);
        $this->actAs('administrator');
        $key = TranslatableString::key('Shop', 'more');

        $list = $this->request('GET', '/strings', ['context' => 'Shop'])->get_data()['data'];
        $this->assertSame([1, 'Read more', []], [$list['total'], $list['items'][0]['value'], (array) $list['items'][0]['translations']]);
        $this->assertContains('WordPress', $list['contexts']);

        $saved = $this->request('POST', "/strings/{$key}", ['lang' => 'de', 'value' => 'Mehr "lesen" \\d']);
        $this->assertSame(['de' => ['value' => 'Mehr "lesen" \\d', 'isOutdated' => false]], (array) $saved->get_data()['data']['translations']);
        $this->assertSame('Mehr "lesen" \\d', versolect_translate($value, 'Shop', 'more', 'de'));
        $this->assertSame('Read more', versolect_translate($value, 'Shop', 'more', 'fr'));
        $this->assertSame('Read more', versolect_translate($value, 'Shop', 'more'));

        $value = 'Continue';
        $count = fn (array $filter): int => $this->request('GET', '/strings', $filter + ['context' => 'Shop'])->get_data()['data']['total'];
        $this->assertSame([1, 0, 1, 0], [
            $count(['lang' => 'de', 'status' => 'outdated']),
            $count(['lang' => 'de', 'status' => 'translated']),
            $count(['lang' => 'fr', 'status' => 'missing', 'search' => 'LESEN']),
            $count(['search' => 'nothing']),
        ]);

        $this->request('POST', "/strings/{$key}", ['lang' => 'de', 'value' => '']);
        $this->assertSame('Continue', versolect_translate($value, 'Shop', 'more', 'de'));
        $this->assertSame([], get_option('versolect_string_languages'));

        $this->assertSame(422, $this->request('POST', "/strings/{$key}", ['lang' => 'xx', 'value' => 'x'])->get_status());
        $this->assertSame(422, $this->request('POST', '/strings/' . md5('x'), ['lang' => 'de', 'value' => 'x'])->get_status());
        $this->actAs('editor');
        $this->assertSame(403, $this->request('GET', '/strings')->get_status());
        $this->assertSame(403, $this->request('POST', "/strings/{$key}", ['lang' => 'de', 'value' => 'x'])->get_status());
        remove_action('versolect_register_strings', $register);
    }

    private function translateWhole(string $name, string $value): void
    {
        Plugin::app()->container()->get(\Versolect\Domains\Strings\Repositories\StringRepositoryInterface::class)
            ->save(new TranslatableString('Widgets', $name, 'x'), 'de', $value);
    }

    /** @return array<string, mixed> */
    private function widget(string $id): array
    {
        preg_match('/^(.+)-(\d+)$/', $id, $match);
        $widget = $match[1] === 'block' ? new \WP_Widget_Block() : new \WP_Widget_Text();
        $widget->_set((int) $match[2]);

        return apply_filters('widget_display_callback', get_option("widget_{$match[1]}")[(int) $match[2]], $widget, []);
    }

    private function strings(): StringManager
    {
        return Plugin::app()->container()->get(StringManager::class);
    }

    private function translate(string $context, string $name, string $language, string $value): void
    {
        $this->strings()->save(TranslatableString::key($context, $name), $language, $value);
    }
}
