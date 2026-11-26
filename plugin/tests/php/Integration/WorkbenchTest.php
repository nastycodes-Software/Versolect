<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

final class WorkbenchTest extends IntegrationTestCase
{
    private const CONTENT = "<!-- wp:paragraph -->\n<p>Read <a href=\"/more\">more</a> now.</p>\n<!-- /wp:paragraph -->\n\n"
        . "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Team</h2>\n<!-- /wp:heading -->";

    public function test_translates_text_by_text(): void
    {
        $this->actAs('editor');
        $id = $this->post(['post_title' => 'Hello & welcome', 'post_content' => self::CONTENT]);
        $data = $this->open($id);

        $this->assertNull($data['targetId']);
        $this->assertSame('Hello & welcome', $data['title']);
        $this->assertSame(['title', 'content', 'content'], array_column($data['units'], 'field'));
        $this->assertSame(['initial'], array_values(array_unique(array_column($data['units'], 'state'))));
        $link = $data['units'][1];
        $this->assertSame('Read <g id="1">more</g> now.', $link['source']);
        $this->assertSame([1], array_column($link['codes'], 'id'));

        $saved = $this->save($id, [$link['id'] => '<g id="1">Mehr</g> lesen & <script>'])->get_data()['data'];
        $this->assertSame([1, 0], [$saved['texts'], $saved['outdated']]);
        $this->assertSame('draft', $saved['status']);
        $this->assertSame('translated', $saved['units'][1]['state']);
        $content = get_post($saved['targetId'])->post_content;
        $this->assertStringContainsString('<p><a href="/more">Mehr</a> lesen &amp; &lt;script&gt;</p>', $content);
        $this->assertStringContainsString('>Team</h2>', $content, 'the rest is still the original');

        // The same from the side of the translation.
        $this->assertSame($id, $this->open($saved['targetId'])['objectId']);
        $this->save($id, [$data['units'][0]['id'] => 'Hallo'], 'publish');
        $this->assertSame(['Hallo', 'publish'], [get_post($saved['targetId'])->post_title, get_post_status($saved['targetId'])]);
    }

    public function test_reports_what_no_longer_fits(): void
    {
        $this->actAs('editor');
        $id = $this->post(['post_content' => self::CONTENT]);
        $units = $this->open($id)['units'];

        foreach (['<g id="1">Mehr', '</g>Mehr<g id="1">', '<g id="7">Mehr</g>', '<g id="1">a</g><g id="1">b</g>'] as $broken) {
            $this->assertSame(422, $this->save($id, [$units[1]['id'] => $broken])->get_status(), $broken);
        }

        $this->assertNull($this->open($id)['targetId'], 'nothing was created');
        wp_update_post(['ID' => $id, 'post_title' => 'Changed']);
        $data = $this->save($id, [$units[0]['id'] => 'Hallo'])->get_data()['data'];
        $this->assertSame([0, 1], [$data['texts'], $data['outdated']]);
    }

    public function test_translations_that_somebody_wrote_by_hand(): void
    {
        $this->actAs('editor');
        $block = static fn (string $html, string $name = 'paragraph'): string => "<!-- wp:{$name} -->\n{$html}\n<!-- /wp:{$name} -->";
        $id = $this->post(['post_title' => 'About', 'post_content' => implode("\n\n", [
            $block('<p>We build bicycles in Berlin since 1971, by hand.</p>'),
            $block('<p>Open the <a href="/shop">shop</a> to buy one.</p>'),
            $block('<h2 class="wp-block-heading">Contact</h2>', 'heading'),
        ])]);
        $german = $this->content->createTranslation('post', $id, 'de');
        $first = $block('<p>Wir bauen seit 1971 in Berlin Fahrräder von Hand.</p>');
        $extra = $block('<p>Diesen langen Absatz gibt es im Original nicht. Er steht nur in der Übersetzung, und dort soll er bleiben.</p>');
        $last = $block('<h2 class="wp-block-heading">Kontakt</h2>', 'heading');
        $empty = $block('<p></p>');
        $write = static fn (string ...$blocks) => wp_update_post(['ID' => $german, 'post_content' => implode("\n\n", $blocks)]);
        $content = static fn (): string => get_post($german)->post_content;

        // One paragraph is missing, two were added.
        $write($first, $extra, $extra, $last, $empty);
        $units = $this->open($id)['units'];
        $this->assertSame(
            [null, 'Wir bauen seit 1971 in Berlin Fahrräder von Hand.', null, 'Kontakt'],
            array_column($units, 'target')
        );
        $saved = $this->save($id, [$units[2]['id'] => 'Kauf eins im <g id="1">Shop</g>.'])->get_data()['data'];
        $this->assertSame([1, 0], [$saved['texts'], $saved['outdated']]);
        $new = $block('<p>Kauf eins im <a href="/shop">Shop</a>.</p>');
        $this->assertSame(implode("\n\n", [$first, $new, $extra, $extra, $last, $empty]), $content(), 'it goes where it belongs');
        $this->assertSame('Kauf eins im <g id="1">Shop</g>.', $saved['units'][2]['target']);

        // Somebody left out the link and made a word bold. That is a translation, too.
        $bold = $block('<p>Im <strong>Laden</strong> kannst du eins kaufen.</p>');
        $write($first, $bold, $last);
        $unit = $this->open($id)['units'][2];
        $this->assertSame(['translated', 'Im Laden kannst du eins kaufen.'], [$unit['state'], $unit['target']]);
        $this->save($id, [$unit['id'] => $unit['target'], $units[3]['id'] => 'So erreichst du uns']);
        $this->assertStringContainsString($bold, $content(), 'nothing changed there');
        $this->save($id, [$unit['id'] => 'Im <g id="1">Laden</g> kannst du eins kaufen.']);
        $this->assertStringContainsString('<p>Im <a href="/shop">Laden</a> kannst du eins kaufen.</p>', $content());

        // At the start.
        $write($new, $last);
        $this->save($id, [$units[1]['id'] => 'Fahrräder aus Berlin seit 1971.']);
        $this->assertSame(implode("\n\n", [$block('<p>Fahrräder aus Berlin seit 1971.</p>'), $new, $last]), $content());

        // Nothing fits: all texts together must not replace the page.
        $write($block('<ul class="wp-block-list"><li>x</li></ul>', 'list'), $extra);
        $before = $content();
        $texts = array_fill_keys(array_slice(array_column($units, 'id'), 1), 'Neu');
        $saved = $this->save($id, $texts)->get_data()['data'];
        $this->assertSame([0, 3], [$saved['texts'], $saved['outdated']]);
        $this->assertSame($before, $content());
    }

    public function test_rights(): void
    {
        $id = $this->post(['post_content' => self::CONTENT]);
        $unit = $this->open($id, 403)['units'][0]['id'] ?? 'x';
        $this->actAs('author');
        $this->open($id, 403);
        $this->assertSame(403, $this->save($id, [$unit => 'Hallo'])->get_status());

        $this->actAs('contributor');
        $own = $this->post(['post_status' => 'draft', 'post_author' => get_current_user_id()]);
        $data = $this->open($own);
        $this->assertFalse($data['canPublish']);
        $this->assertSame(422, $this->save($own, [$data['units'][0]['id'] => 'Hallo'], 'publish')->get_status());
        $this->assertSame(200, $this->save($own, [$data['units'][0]['id'] => 'Hallo'])->get_status());
    }

    public function test_terms(): void
    {
        $this->actAs('editor');
        $id = wp_insert_term('Vl News', 'category')['term_id'];
        $unit = $this->open($id, 200, 'term')['units'][0]['id'];
        $data = $this->save($id, [$unit => 'Vl Neues'], null, 'term')->get_data()['data'];
        $this->assertSame('Vl Neues', get_term($data['targetId'])->name);
        $this->assertSame('vl-neues', get_term($data['targetId'])->slug);
    }

    /** @return array<string, mixed> */
    private function open(int $id, int $status = 200, string $type = 'post'): array
    {
        $response = $this->request('GET', '/content/texts', ['objectType' => $type, 'objectId' => $id, 'lang' => 'de']);
        $this->assertSame($status, $response->get_status() === 401 ? 403 : $response->get_status());

        return $response->get_data()['data'] ?? [];
    }

    /** @param array<string, string> $texts */
    private function save(int $id, array $texts, ?string $status = null, string $type = 'post'): \WP_REST_Response
    {
        return $this->request('POST', '/content/texts', array_filter([
            'objectType' => $type, 'objectId' => $id, 'lang' => 'de', 'texts' => $texts, 'status' => $status,
        ]));
    }
}
