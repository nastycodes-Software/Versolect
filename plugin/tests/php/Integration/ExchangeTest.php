<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Domains\Exchange\Services\Exporter;
use Versolect\Domains\Exchange\Services\Importer;
use Versolect\Domains\Exchange\Xliff\XliffReader;
use Versolect\Domains\Jobs\Contracts\JobQueueInterface;
use Versolect\Domains\Jobs\Services\Worker;
use Versolect\Domains\Media\Contracts\MediaManagerInterface;
use Versolect\Domains\Strings\Services\StringManager;

final class ExchangeTest extends IntegrationTestCase
{
    /** @return iterable<string, array{string}> */
    public static function versions(): iterable
    {
        yield 'XLIFF 1.2' => ['1.2'];
        yield 'XLIFF 2.1' => ['2.1'];
    }

    /** @dataProvider versions */
    public function test_a_post_is_exported_translated_and_imported(string $version): void
    {
        $linked = $this->translated(['en' => 'vl-target', 'de' => 'vl-ziel']);
        $id = $this->post([
            'post_title' => 'Tom &amp; Jerry',
            'post_content' => '<!-- wp:paragraph --><p>Read <strong>all</strong> of <a href="' . get_permalink($linked['en'])
                . '">this &lt;page&gt;</a>.</p><!-- /wp:paragraph --><!-- wp:search {"label":"Search"} /-->',
            'post_excerpt' => "First\n\nSecond",
        ]);

        $xliff = $this->export([$id], ['de'], $version);
        $this->assertStringContainsString("version=\"{$version}\"", $xliff);
        $translated = $this->fill($xliff, [
            'Tom & Jerry' => 'Tom &amp; Jerry (de)',
            'Read all of this <page>.' => null,
            'Search' => 'Suchen',
            'First' => 'Erstens',
            'Second' => 'Zweitens',
        ]);

        $preview = $this->import($translated, isDryRun: true);
        $this->assertSame(['created', 5, 0], [$preview['result'], $preview['texts'], $preview['outdated']]);
        $this->assertNull(versolect_translation($id, 'de'), 'a dry run changes nothing');

        $result = $this->import($translated, 'publish');
        $this->assertSame(['created', 5, 0], [$result['result'], $result['texts'], $result['outdated']]);
        $post = get_post(versolect_translation($id, 'de'));
        $this->assertSame('Tom &amp; Jerry (de)', $post->post_title);
        $this->assertSame('tom-jerry-de', $post->post_name);
        $this->assertSame('publish', $post->post_status);
        $this->assertSame("Erstens\n\nZweitens", $post->post_excerpt);
        $this->assertSame(
            '<!-- wp:paragraph --><p><a href="' . get_permalink($linked['de']) . '">DIESE &lt;SEITE&gt;</a> ganz <strong>LESEN</strong></p>'
            . '<!-- /wp:paragraph --><!-- wp:search {"label":"Suchen"} /-->',
            $post->post_content
        );

        $this->assertSame('unchanged', $this->import($translated)['result'], 'importing twice');
        $again = $this->export([$post->ID], ['de'], $version);
        $this->assertStringContainsString('Erstens', $again, 'existing translations are part of the file');
        $this->assertSame('unchanged', $this->import($again)['result']);
        $this->assertSame([], $this->exporter()->export([['type' => 'post', 'id' => $id]], ['de'], $version, true));
    }

    public function test_changes_since_the_export_are_respected(): void
    {
        $id = $this->post(['post_title' => 'Title', 'post_content' => '<p>One</p><p>Two <a href="/x">link</a></p><p>Three</p>']);
        $file = $this->fill($this->export([$id], ['de']), [
            'Title' => 'Titel', 'One' => 'Eins', 'Two link' => 'Zwei <g id="1">Verweis</g>', 'Three' => 'Drei',
        ]);
        $german = $this->content->createTranslation('post', $id, 'de');
        $content = static fn (): string => get_post($german)->post_content;

        // The original changed: only what still fits is taken over.
        wp_update_post(['ID' => $id, 'post_content' => '<p>One</p><p>Two <a href="/x">link</a></p><p>Three!</p><p>New</p>']);
        $result = $this->import($file);
        $this->assertSame(['updated', 4, 0], [$result['result'], $result['texts'], $result['outdated']]);
        $this->assertSame('<p>Eins</p><p>Zwei <a href="/x">Verweis</a></p><p>Drei</p>', $content());

        // Somebody adapted the translation: everything but the words stays.
        wp_update_post(['ID' => $id, 'post_content' => '<p>One</p><p>Two <a href="/x">link</a></p><p>Three!</p>']);
        wp_update_post(['ID' => $german, 'post_content' => '<p class="a">1</p><p><a href="/y">2</a></p><p>3</p>']);
        $result = $this->import($file);
        $this->assertSame([3, 1], [$result['texts'], $result['outdated']]);
        $this->assertSame('<p class="a">Eins</p><p><a href="/y">Zwei Verweis</a></p><p>3</p>', $content());
        wp_update_post(['ID' => $german, 'post_content' => '<p><b>1</b></p><p><i>2</i> <a href="/y">L</a></p><p>3</p>']);
        $this->import($file);
        $this->assertSame('<p><b>Eins</b></p><p>Zwei <a href="/y">Verweis</a></p><p>3</p>', $content());
        wp_update_post(['ID' => $german, 'post_content' => '<p>1</p><p><b>2</b></p><p>3</p>']);
        $this->import($file);
        $this->assertSame('<p>Eins</p><p><b>Zwei <a href="/x">Verweis</a></b></p><p>3</p>', $content());

        // Nothing fits any more.
        wp_update_post(['ID' => $german, 'post_content' => '<h2>Ganz</h2><p>anders</p>']);
        $result = $this->import($file);
        $this->assertSame(['unchanged', 1, 3], [$result['result'], $result['texts'], $result['outdated']]);
        $this->assertSame('<h2>Ganz</h2><p>anders</p>', $content());
    }

    public function test_terms_media_strings_and_custom_fields(): void
    {
        add_filter('versolect_translatable_meta', $paths = static fn (): array => ['subtitle', 'slides.*.text']);
        $post = $this->post(['post_title' => 'P', 'post_content' => '']);
        update_post_meta($post, 'subtitle', 'Salt & "pepper"');
        update_post_meta($post, 'slides', [['text' => '<b>Hi</b> you', 'id' => 5], ['text' => '7']]);
        $term = wp_insert_term('Apples', 'category', ['description' => 'Red fruit'])['term_id'];
        $image = wp_insert_attachment(['post_title' => 'Lamp', 'post_excerpt' => 'A <em>lamp</em>', 'post_mime_type' => 'image/png'], 'vl-1.png');
        update_post_meta($image, '_wp_attachment_image_alt', 'On & off');
        versolect_register_string('Theme', 'footer', 'Made in Berlin');

        $files = $this->exporter()->export([
            ['type' => 'post', 'id' => $post],
            ['type' => 'term', 'id' => $term],
            ['type' => 'media', 'id' => $image],
            ['type' => 'strings', 'id' => 0],
        ], ['de', 'en']);
        $this->assertCount(1, $files, 'nothing is translated into its own language');
        $this->assertSame(4, $files[0]['items']);
        $this->assertStringEndsWith('-en-de.xlf', $files[0]['name']);

        $results = $this->importer()->import($this->reader()->read($this->fill($files[0]['content'], [
            'P' => 'P2',
            'Salt & "pepper"' => 'Salz &amp; "Pfeffer"',
            'Hi you' => '<g id="1">Hallo</g> du',
            '7' => '8',
            'Apples' => 'Äpfel',
            'Red fruit' => 'Rotes Obst',
            'Lamp' => 'Lampe',
            'A lamp' => 'Eine <g id="1">Lampe</g>',
            'On & off' => 'An &amp; aus',
            'Made in Berlin' => 'Aus Berlin',
        ], isPartial: true)));
        $this->assertSame(['created', 'created', 'updated', 'updated'], array_column($results, 'result'));

        $german = versolect_translation($post, 'de');
        $this->assertSame('Salz & "Pfeffer"', get_post_meta($german, 'subtitle', true));
        $this->assertSame([['text' => '<b>Hallo</b> du', 'id' => 5], ['text' => '8']], get_post_meta($german, 'slides', true));
        $translation = get_term(versolect_translation($term, 'de', 'term'));
        $this->assertSame(['Äpfel', 'Rotes Obst'], [$translation->name, $translation->description]);
        $this->assertSame(sanitize_title('Äpfel'), $translation->slug);
        $this->assertSame(
            ['alt' => 'An & aus', 'title' => 'Lampe', 'caption' => 'Eine <em>Lampe</em>', 'description' => ''],
            Plugin::app()->container()->get(MediaManagerInterface::class)->all($image, 'de')
        );
        $this->assertSame('Aus Berlin', Plugin::app()->container()->get(StringManager::class)->translate('Made in Berlin', 'Theme', 'footer', 'de'));

        // Synchronization must not bring the original texts back.
        $this->settings(['sync' => ['meta']]);
        update_post_meta($post, 'subtitle', 'New');
        update_post_meta($post, 'price', '1');
        $this->assertSame(['Salz & "Pfeffer"', '1'], [get_post_meta($german, 'subtitle', true), get_post_meta($german, 'price', true)]);
        remove_filter('versolect_translatable_meta', $paths);
    }

    public function test_foreign_files_are_refused(): void
    {
        $id = $this->post(['post_title' => 'Title']);
        $file = $this->fill($this->export([$id], ['de']), ['Title' => 'Titel', 'World' => 'Welt']);

        $other = (string) preg_replace('/(versolect:post:\d+:)[^"]+/', '$1other', $file);
        $this->assertStringContainsString('another site', $this->import($other)['message']);
        $this->assertStringContainsString('not exported', $this->import(str_replace('versolect:post', 'x:post', $file))['message']);
        $this->assertNull(versolect_translation($id, 'de'));

        $mirror = $this->content->createTranslation('post', $id, 'de');
        $this->content->setMirror($mirror, true);
        $this->assertStringContainsString('copy of its original', $this->import($file)['message']);
        $this->assertSame([], $this->exporter()->export([['type' => 'post', 'id' => $id]], ['de']));

        $this->actAs('administrator');
        $import = fn (string $content): \WP_REST_Response => $this->request('POST', '/exchange/import', ['content' => $content]);

        foreach (['', 'text', '<html/>', '<xliff version="3.0"/>', substr($file, 0, 300), str_replace('de-DE', 'it-IT', $file)] as $broken) {
            $this->assertSame(422, $import($broken)->get_status());
        }

        $entity = str_replace('?>', '?><!DOCTYPE xliff [<!ENTITY a SYSTEM "file:///etc/passwd">]>', $file);
        $this->assertStringContainsString('document type', $import(str_replace('Titel', '&a;', $entity))->get_data()['message']);
    }

    public function test_translators_cannot_add_markup(): void
    {
        $id = $this->post(['post_title' => 'Title', 'post_content' => '<p title="Tip">Text</p>']);
        $this->import($this->fill($this->export([$id], ['de']), [
            'Title' => '&lt;script&gt;1&lt;/script&gt;',
            'Text' => '&lt;img src=x onerror=1&gt;',
            'Tip' => '" onclick="1',
        ]));
        $post = get_post(versolect_translation($id, 'de'));
        $this->assertSame('&lt;script&gt;1&lt;/script&gt;', $post->post_title);
        $this->assertSame('<p title="&quot; onclick=&quot;1">&lt;img src=x onerror=1&gt;</p>', $post->post_content);
    }

    public function test_rights(): void
    {
        $author = $this->actAs('author');
        $own = $this->post(['post_title' => 'Own', 'post_author' => $author]);
        $foreign = $this->post(['post_title' => 'Foreign', 'post_author' => 1]);
        $export = fn (array $params): array => $this->request('POST', '/exchange/export', $params + ['targetLangs' => ['de']])->get_data()['data']['files'] ?? [];

        $files = $export(['items' => [['type' => 'post', 'id' => $own], ['type' => 'post', 'id' => $foreign], ['type' => 'strings', 'id' => 0]]]);
        $this->assertSame(1, $files[0]['items']);
        $this->assertSame([], $export(['items' => [['type' => 'post', 'id' => $foreign]]]));

        wp_set_current_user(0);
        $file = $this->fill($this->export([$own, $foreign], ['de']), ['Own' => 'Eigenes', 'Foreign' => 'Fremdes', 'World' => 'Welt']);
        wp_set_current_user($author);
        $results = $this->request('POST', '/exchange/import', ['content' => $file, 'status' => 'publish'])->get_data()['data']['results'];
        $this->assertSame(['created', 'failed'], array_column($results, 'result'));
        $this->assertStringContainsString('post.php?post=' . versolect_translation($own, 'de'), $results[0]['editUrl']);

        $this->actAs('contributor');
        $draft = $this->post(['post_title' => 'Draft', 'post_status' => 'draft', 'post_author' => get_current_user_id()]);
        $file = $this->fill($this->export([$draft], ['de']), ['Draft' => 'Entwurf', 'World' => 'Welt']);
        $this->assertStringContainsString('not allowed', $this->import($file, 'publish')['message']);
        $this->assertSame('created', $this->import($file)['result']);
        $this->actAs('subscriber');
        $this->assertSame(403, $this->request('POST', '/exchange/import', ['content' => $file])->get_status());
    }

    public function test_large_files_are_imported_in_the_background(): void
    {
        $ids = array_map(fn (int $i): int => $this->post(['post_title' => "Post {$i}"]), range(1, 21));
        $texts = ['World' => 'Welt'];

        for ($i = 1; $i <= 21; $i++) {
            $texts["Post {$i}"] = "Beitrag {$i}";
        }

        $file = $this->fill($this->export($ids, ['de']), $texts);
        $this->actAs('administrator');
        $data = $this->request('POST', '/exchange/import', ['content' => $file])->get_data()['data'];
        $this->assertSame([21, []], [$data['queued'], $data['results']]);
        $this->assertSame(3, Plugin::app()->container()->get(JobQueueInterface::class)->counts()['pending']);
        $this->assertSame(['done' => 3, 'failed' => 0], Plugin::app()->container()->get(Worker::class)->run(20));
        $this->assertSame('Beitrag 21', get_post(versolect_translation($ids[20], 'de'))->post_title);
    }

    public function test_files_changed_by_translation_programs(): void
    {
        $document = $this->reader()->read('<?xml version="1.0" encoding="utf-16"?>
            <xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2"><file original="k" source-language="en" target-language="de">
            <header/><body><group id="g"><trans-unit id="1"><source>A. <g id="1">B</g></source><seg-source><mrk mtype="seg" mid="0">A.</mrk></seg-source>
            <target><mrk mtype="seg" mid="0">Ä. </mrk><mrk mtype="seg" mid="1"><bpt id="1">&lt;b&gt;</bpt>B<ept id="1">&lt;/b&gt;</ept></mrk></target>
            <alt-trans><target>No</target></alt-trans></trans-unit>
            <trans-unit id="2"><source>C</source><target state="new">C</target></trans-unit></group></body></file></xliff>');
        [$first, $second] = $document->items[0]['units'];
        $this->assertSame('Ä. <g id="1">B</g>', $first->target);
        $this->assertTrue($first->isTranslated());
        $this->assertFalse($second->isTranslated(), 'only the original filled in');

        $document = $this->reader()->read('<xliff version="2.0" xmlns="urn:oasis:names:tc:xliff:document:2.0" srcLang="en" trgLang="de">
            <file id="f" original="k"><unit id="1"><segment state="final"><source>A.</source><target>Ä.</target></segment>
            <ignorable><source> </source></ignorable><segment state="translated"><source><pc id="1">B</pc></source>
            <target><sc id="1"/>B<ec startRef="1"/><mrk id="m">!</mrk></target></segment></unit></file></xliff>');
        $this->assertSame('Ä. <g id="1">B</g>!', $document->items[0]['units'][0]->target);
    }

    /**
     * Do the work of a translator.
     *
     * @param array<string, string|null> $texts Fragments by plain text; null writes a sentence with the
     *                                          codes 1 and 2 swapped.
     */
    private function fill(string $xliff, array $texts, bool $isPartial = false): string
    {
        $dom = new \DOMDocument();
        $dom->loadXML($xliff);

        foreach (iterator_to_array($dom->getElementsByTagName('source')) as $source) {
            if ($isPartial && !array_key_exists($source->textContent, $texts)) {
                // Texts of the site the tests run on.
                continue;
            }

            $this->assertArrayHasKey($source->textContent, $texts);
            $isOld = $dom->documentElement->getAttribute('version') === '1.2';
            $target = $texts[$source->textContent] ?? ' <g id="2">DIESE &lt;SEITE&gt;</g> ganz <g id="1">LESEN</g>';
            $target = trim($isOld ? $target : (string) preg_replace('~(</?)g\b~', '$1pc', $target));
            $parent = $source->parentNode;

            foreach (iterator_to_array($parent->childNodes) as $child) {
                if ($child->localName === 'target') {
                    $parent->removeChild($child);
                }
            }

            $fragment = new \DOMDocument();
            $fragment->loadXML("<target xmlns=\"{$source->namespaceURI}\">{$target}</target>");
            $parent->insertBefore($dom->importNode($fragment->documentElement, true), $source->nextSibling);

            if (!$isOld) {
                $parent->setAttribute('state', 'translated');
            }
        }

        return (string) $dom->saveXML();
    }

    /**
     * @param list<int>    $ids
     * @param list<string> $languages
     */
    private function export(array $ids, array $languages, string $version = '1.2'): string
    {
        $files = $this->exporter()->export(
            array_map(static fn (int $id): array => ['type' => 'post', 'id' => $id], $ids),
            $languages,
            $version
        );
        $this->assertCount(1, $files);

        return $files[0]['content'];
    }

    /** @return array<string, mixed> */
    private function import(string $xliff, ?string $status = null, bool $isDryRun = false): array
    {
        return $this->importer()->import($this->reader()->read($xliff), $status, $isDryRun)[0];
    }

    private function exporter(): Exporter
    {
        return Plugin::app()->container()->get(Exporter::class);
    }

    private function importer(): Importer
    {
        return Plugin::app()->container()->get(Importer::class);
    }

    private function reader(): XliffReader
    {
        return Plugin::app()->container()->get(XliffReader::class);
    }
}
