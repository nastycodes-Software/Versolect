<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Domains\Exchange\Entities\Field;
use Versolect\Domains\Exchange\Text\Segmenter;
use Versolect\Domains\Exchange\Text\Slot;
use Versolect\Domains\Exchange\Text\Template;
use Versolect\Domains\Exchange\Text\Translations;

final class SegmenterTest extends IntegrationTestCase
{
    /**
     * @dataProvider texts
     * @param list<string> $expected
     */
    public function test_text_is_split_and_restored(string $text, array $expected): void
    {
        $template = (new Segmenter())->text($text);

        $this->assertSame($expected, $this->sources($template));
        $this->assertSame($text, $template->render());
        // Translating everything into itself changes nothing for a reader.
        $same = array_combine($expected, $expected);
        $this->assertSame($this->normalized($text), $this->normalized($this->rendered($template, $same)));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function texts(): iterable
    {
        yield 'inline tags are codes' => [
            '<p class="a">Hi <strong>there</strong> &amp; <a href="/x" title="Go">you<br>now</a>!</p>',
            ['Hi <g id="1">there</g> &amp; <g id="2">you<x id="3"/>now</g>!', 'Go'],
        ];
        yield 'formatting of the whole text stays outside' => ["<h2>\n <em><b>Title</b></em> </h2>", ['Title']];
        yield 'lists and tables' => ['<ul><li>One</li><li>Two</li></ul><table><tr><td>3</td><td> </td></tr></table>', ['One', 'Two', '3']];
        yield 'classic paragraphs' => ["First\nline\n\nSecond [gallery ids=\"1\"] here\n\n[gallery ids=\"2\"]\n\n<!--more-->\nThird", [
            "First\nline", 'Second <x id="1"/> here', 'Third',
        ]];
        yield 'images' => ['<figure><img src="a.png" alt="A &quot;lamp&quot;"/><figcaption>Lamp</figcaption></figure>', ['A "lamp"', 'Lamp']];
        yield 'nothing to read' => ['<p>&nbsp;</p><script>var a = "<p>x</p>";</script><style>p{}</style><div>…</div>', []];
        yield 'protected parts' => ['<p>Use <code translate="no">wp</code> or <span class="b notranslate">Acme <i>X</i></span>.</p>', ['Use <x id="1"/> or <x id="2"/>.']];
        yield 'broken markup' => ['<p>a <b>b <i>c</b> d</i> e</p>', ['a <x id="1"/>b <x id="2"/>c<x id="3"/> d<x id="4"/> e']];
        yield 'special characters' => ['<p>1 &lt; 2 — ‘ü’ 😀</p>', ['1 &lt; 2 — ‘ü’ 😀']];
        yield 'blocks' => [
            '<!-- wp:cover {"url":"a.png","alt":"Sea","dimRatio":50} --><div class="c"><img alt="Sea" src="a.png"/><div>'
            . '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->' . "\n\n"
            . '<!-- wp:search {"label":"Search \u0026amp; \u003cem\u003efind\u003c/em\u003e","buttonText":"Go"} /-->'
            . '<!-- wp:code --><pre class="wp-block-code"><code>echo 1;</code></pre><!-- /wp:code -->',
            ['Sea', 'Sea', 'Text', 'Search &amp; <g id="1">find</g>', 'Go'],
        ];
    }

    public function test_translations_keep_the_markup(): void
    {
        $segmenter = new Segmenter();
        $template = $segmenter->text('<p>Hi <strong>there</strong>, <a href="/x" title="Go">you</a><br>x</p>');
        $source = $this->sources($template)[0];

        $this->assertSame(
            '<p><a href="/x" title="Los &quot;jetzt&quot;">Du</a>, <strong>hallo</strong> &lt;b&gt;&amp;</p>',
            $this->rendered($template, [$source => '<g id="2">Du</g>, <g id="1">hallo</g> &lt;b&gt;&amp;', 'Go' => 'Los "jetzt"'])
        );
        $this->assertSame('<p>A<strong>b</strong></p>', $this->rendered($template, [$source => 'A<g id="1">b<g id="9"></g><x id="8"/>']), 'unknown and open codes');

        $blocks = $segmenter->text('<!-- wp:search {"label":"Find"} /-->');
        $rendered = $this->rendered($blocks, ['Find' => 'Suche "--> <b> \\ & ü']);
        $this->assertSame('Suche "--&gt; &lt;b&gt; \\ &amp; ü', parse_blocks($rendered)[0]['attrs']['label']);
        $this->assertCount(1, parse_blocks($rendered));
    }

    public function test_translations_are_compared_with_their_original(): void
    {
        $segmenter = new Segmenter();
        $source = $segmenter->text('<h2>Title</h2><p>One <b>two</b> <a href="/x">three</a></p>');
        $pairs = $source->pairs($segmenter->text('<h2 id="x"><em>Titel</em></h2><p><a href="/y">Drei</a> <b>zwei</b> eins</p>'));

        $this->assertSame(['Title', 'Titel'], [$pairs[0][0]->source, $pairs[0][1]->source]);
        $this->assertSame([1 => 2, 2 => 1], $pairs[1][0]->match($pairs[1][1]));
        $this->assertNull($pairs[1][0]->match($pairs[0][1]), 'has no tags');
    }

    public function test_translations_that_are_built_differently(): void
    {
        $segmenter = new Segmenter();
        $pairs = static function (string $own, string $other) use ($segmenter): ?array {
            $pairs = $segmenter->text($own)->pairs($segmenter->text($other));

            return $pairs === null ? null : array_map(static fn (array $pair): array => [$pair[0]?->source, $pair[1]?->source], $pairs);
        };
        $own = '<h2>Our team</h2><p>We build bicycles in Berlin since 1971, by hand.</p><p>Visit us!</p><ul><li>Repairs</li><li>Rental</li></ul>';

        $this->assertSame(
            [['One', 'Eins'], ['Two', 'Zwei']],
            $pairs('<p>One</p><p>Two</p>', "<p>Eins</p><p></p><p>Zwei</p>\n<p><strong></strong></p>"),
            'empty paragraphs'
        );
        $this->assertSame(
            [
                ['Our team', 'Unser Team'],
                [null, 'Zusatz: Diesen langen Absatz gibt es im Original nicht, er steht nur in der Übersetzung.'],
                ['We build bicycles in Berlin since 1971, by hand.', 'Wir bauen seit 1971 in Berlin Fahrräder von Hand.'],
                ['Visit us!', 'Besuch uns!'],
                ['Repairs', 'Reparatur'],
                ['Rental', 'Verleih'],
            ],
            $pairs($own, '<h3>Unser Team</h3><p>Zusatz: Diesen langen Absatz gibt es im Original nicht, er steht nur in der Übersetzung.</p>'
                . '<p>Wir bauen seit 1971 in Berlin Fahrräder von Hand.</p><p>Besuch uns!</p><ul><li>Reparatur</li><li>Verleih</li></ul>'),
            'a new paragraph, another heading'
        );
        $this->assertSame(
            [
                ['Our team', 'Unser Team'],
                ['We build bicycles in Berlin since 1971, by hand.', null],
                ['Visit us!', 'Besuch uns!'],
                ['Repairs', 'Reparatur'],
                ['Rental', 'Verleih'],
            ],
            $pairs($own, '<h2>Unser Team</h2><p>Besuch uns!</p><ul><li>Reparatur</li><li>Verleih</li></ul>'),
            'a missing paragraph'
        );
        $this->assertNull($pairs('<p>One</p><p>Two</p><p>Three</p>', '<h2>Ganz</h2><p>anders</p>'), 'another text');
    }

    public function test_text_that_is_not_html_stays_so(): void
    {
        $template = (new Segmenter())->split('Tom & "Jerry" < 3', Field::PLAIN);
        $this->assertSame(['Tom &amp; "Jerry" &lt; 3'], $this->sources($template));
        $this->assertSame('A & B <b>', $this->rendered($template, ['Tom &amp; "Jerry" &lt; 3' => 'A &amp; B &lt;b&gt;']));
    }

    public function test_kinds_of_text(): void
    {
        $this->assertSame(Field::PLAIN, Field::kindOf("Tom & Jerry < 3\nx"));
        $this->assertSame(Field::LINE, Field::kindOf('Tom &amp; Jerry'));
        $this->assertSame(Field::LINE, Field::kindOf('A <b>lamp</b>'));
        $this->assertSame(Field::TEXT, Field::kindOf('<p>One</p><p>Two</p>'));
        $this->assertSame(Field::TEXT, Field::kindOf('<!-- wp:heading --><h2>Archive</h2><!-- /wp:heading -->'));
    }

    public function test_titles_are_one_unit(): void
    {
        $template = (new Segmenter())->line("Tom &amp; <em>Jerry</em>\n\n2");
        $this->assertSame(["Tom &amp; <g id=\"1\">Jerry</g>\n\n2"], $this->sources($template));
    }

    /** @param array<string, string> $texts Fragments by source. */
    private function rendered(Template $template, array $texts): string
    {
        $translations = new Translations();

        foreach ($template->slots() as $slot) {
            if (isset($texts[$slot->source])) {
                $translations->set($slot, $texts[$slot->source]);
            }
        }

        return $template->render($translations);
    }

    /** @return list<string> */
    private function sources(Template $template): array
    {
        return array_map(static fn (Slot $slot): string => $slot->source, $template->slots());
    }

    private function normalized(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
