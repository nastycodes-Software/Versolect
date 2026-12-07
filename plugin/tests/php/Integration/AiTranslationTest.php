<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Plugin;
use Versolect\Domains\Jobs\Contracts\JobQueueInterface;
use Versolect\Domains\Jobs\Services\Worker;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Tests\Support\FakeAiProvider;
use WordPress\AiClient\Common\Exception\TokenLimitReachedException;
use WordPress\AiClient\Providers\Http\Exception\ClientException;
use WordPress\AiClient\Providers\Http\Exception\ServerException;

final class AiTranslationTest extends IntegrationTestCase
{
    private const CONTENT = "<!-- wp:paragraph -->\n<p>Read <a href=\"/more\">more</a> &amp; learn.</p>\n<!-- /wp:paragraph -->\n\n"
        . "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Team</h2>\n<!-- /wp:heading -->";

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('wp_ai_client_prompt')) {
            self::markTestSkipped('Needs WordPress 7.0.');
        }

        delete_option('versolect_ai_guidance');
        $this->settings(['aiTranslation' => true]);
        FakeAiProvider::translate(self::german(...));
    }

    protected function tearDown(): void
    {
        FakeAiProvider::$isConnected = false;
        remove_all_filters('versolect_ai_prompt');
        remove_all_filters('versolect_ai_instructions');
        remove_filter('wp_supports_ai', '__return_false');
        remove_filter('wp_ai_client_prevent_prompt', '__return_true');
        parent::tearDown();
    }

    public function test_suggests_texts_without_saving_them(): void
    {
        $this->actAs('editor');
        $id = $this->post(['post_title' => 'About us', 'post_content' => self::CONTENT]);
        $units = $this->units($id);
        $response = $this->suggest($id, array_column($units, 'id'));

        $this->assertSame(200, $response->get_status());
        $data = $response->get_data()['data'];
        $this->assertSame([], $data['failed']);
        $this->assertSame([
            $units[0]['id'] => 'DE About us',
            $units[1]['id'] => 'DE Read <g id="1">more</g> &amp; learn.',
            $units[2]['id'] => 'DE Team',
        ], (array) $data['texts']);
        $this->assertNull(versolect_translation($id, 'de'), 'nothing was saved');

        $this->assertCount(1, FakeAiProvider::$requests);
        ['message' => $message, 'instructions' => $instructions, 'hasSchema' => $hasSchema] = FakeAiProvider::$requests[0];
        $this->assertTrue($hasSchema);
        $this->assertSame('About us', $message['title']);
        $this->assertSame(['title', 'content', 'content'], array_column($message['texts'], 'type'));
        $this->assertStringContainsString('from English (en_US) into Deutsch (de_DE)', $instructions);

        // Only what was asked for.
        $this->suggest($id, [$units[2]['id']]);
        $this->assertSame(['Team'], array_column(FakeAiProvider::$requests[1]['message']['texts'], 'text'));
    }

    public function test_answers_that_would_break_something_are_not_used(): void
    {
        $this->actAs('editor');
        $id = $this->post(['post_title' => 'Hi %s', 'post_content' => self::CONTENT]);
        $units = $this->units($id);
        $ask = fn (int $unit): array => $this->suggest($id, [$units[$unit]['id']])->get_data()['data'];

        foreach (
            [
                'an unknown tag' => '<a1>Mehr</a1><x9/>',
                'tags in the wrong order' => '</a1>Mehr<a1>',
                'invented HTML' => '<a1>Mehr</a1><script>alert(1)</script>',
                'nothing' => ' ',
            ] as $name => $answer
        ) {
            FakeAiProvider::translate(static fn (): string => $answer);
            $this->assertSame([$units[1]['id']], $ask(1)['failed'], $name);
            $this->assertCount(2, FakeAiProvider::$requests, 'it was tried twice');
        }

        FakeAiProvider::translate(static fn (): string => 'Hallo');
        $this->assertSame([$units[0]['id']], $ask(0)['failed'], 'the placeholder is missing');
        FakeAiProvider::translate(static fn (): string => 'Hallo %s');
        $this->assertSame(['Hallo %s'], array_values((array) $ask(0)['texts']));

        foreach (['', 'Sorry, I cannot do that.', '{"translations": "no"}', '{"translations": [{"id": "7", "text": "x"}, 5]}'] as $answer) {
            FakeAiProvider::connect(static fn (): string => $answer === '' ? ' ' : $answer);
            $this->assertCount(1, $ask(2)['failed'], $answer);
        }

        // The second attempt can succeed.
        $count = 0;
        FakeAiProvider::translate(static function (string $text) use (&$count): ?string {
            return ++$count === 1 ? null : self::german($text);
        });
        $this->assertSame(['DE Team'], array_values((array) $ask(2)['texts']));
    }

    public function test_models_see_simple_tags(): void
    {
        $this->actAs('editor');
        $id = $this->post(['post_content' => '<p>A <a href="/x">b <strong>c</strong></a><br>d &lt; e</p>']);
        $unit = $this->units($id)[1]['id'];
        $ask = fn (): array => array_map(
            static fn (mixed $value): array => (array) $value,
            $this->suggest($id, [$unit])->get_data()['data']
        );

        FakeAiProvider::translate(static fn (): string => '<A1>B <strong2>C</strong2></a1>A<br3>D &lt; E');
        $result = ['texts' => [$unit => '<g id="1">B <g id="2">C</g></g>A<x id="3"/>D &lt; E'], 'failed' => [], 'incomplete' => []];
        $this->assertSame($result, $ask());
        $this->assertSame('A <a1>b <strong2>c</strong2></a1><br3/>d &lt; e', FakeAiProvider::$requests[0]['message']['texts'][0]['text']);

        // A suggestion without the link is better than none, if somebody is told.
        foreach (['no tags' => 'A B C', 'not closed' => '<a1>A B C', 'crossed' => '<a1>A <strong2>B</a1> C</strong2>'] as $name => $answer) {
            FakeAiProvider::translate(static fn (): string => $answer);
            $data = $ask();
            $this->assertCount(2, FakeAiProvider::$requests, 'it was tried twice');

            if ($name === 'crossed') {
                $this->assertSame([$unit], $data['failed']);
                continue;
            }

            $this->assertSame([[$unit => 'A B C'], [], [$unit]], array_values($data), $name);
        }

        // Nobody sees a draft being written, so there it does not count.
        FakeAiProvider::translate(static fn (string $text): string => strip_tags($text));
        Plugin::app()->container()->get(\Versolect\Domains\MachineTranslation\Services\Assistant::class)->draft($id, 'de');
        $this->assertStringContainsString('A <a href="/x">b', get_post(versolect_translation($id, 'de'))->post_content);
    }

    public function test_models_without_json_mode(): void
    {
        FakeAiProvider::connect(static fn (): string => "Here you are:\n```json\n{\"translations\": [{\"id\": 1, \"text\": \"Mannschaft\"}]}\n```");
        FakeAiProvider::$hasSchema = false;
        $id = $this->post(['post_title' => 'Team', 'post_content' => '']);
        $this->actAs('editor');
        $this->assertSame(['Mannschaft'], array_values((array) $this->suggest($id, [$this->units($id)[0]['id']])->get_data()['data']['texts']));
        $this->assertFalse(FakeAiProvider::$requests[0]['hasSchema']);
    }

    public function test_long_texts_are_split_and_numbers_are_not_sent(): void
    {
        $paragraphs = array_map(static fn (int $i): string => "<p>Paragraph {$i} " . str_repeat('word ', 60) . '</p>', range(1, 30));
        $id = $this->post(['post_content' => implode("\n\n", $paragraphs) . "\n\n<p>2026</p>"]);
        $this->actAs('editor');
        $units = $this->units($id);
        $this->assertCount(32, $units);

        $data = $this->suggest($id, array_column($units, 'id'))->get_data()['data'];
        $this->assertCount(32, (array) $data['texts']);
        $this->assertCount(2, FakeAiProvider::$requests);
        $this->assertStringNotContainsString('2026', (string) json_encode(FakeAiProvider::$requests));

        // An answer that was cut off is asked for again in smaller portions.
        $sizes = [];
        FakeAiProvider::connect(static function (array $message) use (&$sizes): string {
            $sizes[] = count($message['texts']);

            if (count($message['texts']) > 5) {
                throw new TokenLimitReachedException('Too long');
            }

            return (string) json_encode(['translations' => array_map(
                static fn (array $text): array => ['id' => $text['id'], 'text' => 'DE ' . $text['text']],
                $message['texts']
            )]);
        });
        $this->assertCount(32, (array) $this->suggest($id, array_column($units, 'id'))->get_data()['data']['texts']);
        $this->assertLessThanOrEqual(5, max(array_slice($sizes, 2)));
    }

    public function test_glossary_and_tone(): void
    {
        $this->actAs('administrator');
        $guidance = [
            'tone' => 'Friendly.',
            'tones' => ['de' => 'Informal: du.', 'fr' => 'Vouvoyer.'],
            'glossary' => [
                ['term' => 'cart', 'translations' => ['de' => 'Warenkorb', 'fr' => 'panier'], 'note' => 'In the shop'],
                ['term' => 'Versolect', 'translations' => []],
                ['term' => 'plugin', 'translations' => ['fr' => 'extension']],
                ['term' => 'unused', 'translations' => ['de' => 'ungenutzt']],
            ],
        ];
        $response = $this->request('PATCH', '/ai/guidance', $guidance);
        $this->assertSame(200, $response->get_status());
        $this->assertSame('{}', json_encode($response->get_data()['data']['glossary'][1]['translations']));
        $this->assertEquals($response->get_data(), $this->request('GET', '/ai/guidance')->get_data());

        $id = $this->post(['post_title' => 'Your Cart in the Versolect plugin', 'post_content' => '']);
        $this->suggest($id, [$this->units($id)[0]['id']]);
        ['message' => $message, 'instructions' => $instructions] = FakeAiProvider::$requests[0];
        $this->assertSame([
            ['term' => 'cart', 'translation' => 'Warenkorb', 'note' => 'In the shop'],
            ['term' => 'Versolect', 'translation' => 'Versolect'],
        ], $message['glossary']);
        $this->assertStringContainsString("Friendly.\nInformal: du.", $instructions);
        $this->assertStringNotContainsString('Vouvoyer', $instructions);

        // From another language, its form is the term.
        $french = $this->post(['post_title' => 'Votre panier', 'post_content' => '']);
        $this->content->setLanguage('post', $french, 'fr');
        $this->suggest($french, [$this->units($french)[0]['id']]);
        $this->assertSame('panier', FakeAiProvider::$requests[1]['message']['glossary'][0]['term']);

        // Only what was sent changes.
        $this->request('PATCH', '/ai/guidance', ['tone' => 'Short.']);
        $data = $this->request('GET', '/ai/guidance')->get_data()['data'];
        $this->assertSame(['Short.', 4], [$data['tone'], count($data['glossary'])]);
        $this->assertSame(400, $this->request('PATCH', '/ai/guidance', ['glossary' => [['term' => '']]])->get_status());
    }

    public function test_rights_and_the_setting(): void
    {
        $id = $this->post();
        $this->actAs('author');
        $this->assertSame(403, $this->suggest($id, ['x'])->get_status());
        $this->assertSame(403, $this->request('GET', '/ai')->get_status());
        $this->assertSame(403, $this->request('GET', '/ai/guidance')->get_status());
        $this->assertSame(403, $this->request('POST', '/ai/strings/' . md5('x'), ['lang' => 'de'])->get_status());
        $this->assertSame(0, $this->request('POST', '/ai/drafts', ['objectIds' => [$id]])->get_data()['data']['queued']);

        $this->actAs('editor');
        $this->assertSame(400, $this->suggest($id, array_fill(0, 41, 'x'))->get_status());
        $this->settings(['aiTranslation' => false]);
        $this->assertSame(422, $this->suggest($id, [$this->units($id)[0]['id']])->get_status());
        $this->assertSame(0, $this->request('POST', '/ai/drafts', ['objectIds' => [$id]])->get_data()['data']['queued']);
        $this->assertSame([], FakeAiProvider::$requests, 'no text has left the site');
        $this->assertFalse(\Versolect\Domains\Settings\Entities\Settings::fromArray([])->aiTranslation, 'off by default');
    }

    public function test_state_of_the_connection(): void
    {
        $this->actAs('administrator');
        $state = fn (): array => $this->request('GET', '/ai')->get_data()['data'];

        $this->assertSame('ready', $state()['state']);
        $this->assertSame([['id' => 'fake', 'name' => 'fake', 'isConnected' => true]], $state()['providers'], 'no real one');
        $this->assertStringEndsWith('/wp-admin/options-connectors.php', $state()['connectorsUrl']);
        FakeAiProvider::$isConnected = false;
        $this->assertSame('unconnected', $state()['state']);
        add_filter('wp_supports_ai', '__return_false');
        $this->assertSame(['disabled', []], [$state()['state'], $state()['providers']]);
    }

    public function test_errors_of_the_provider(): void
    {
        $id = $this->post(['post_title' => 'Team', 'post_content' => '']);
        $this->actAs('administrator');
        $unit = $this->units($id)[0]['id'];
        FakeAiProvider::connect(static fn () => throw new ServerException('Overloaded', 529));
        $this->assertSame([503, 'Overloaded'], $this->error($this->suggest($id, [$unit])));
        FakeAiProvider::connect(static fn () => throw new ClientException('Invalid key sk-123', 401));
        $this->assertSame([502, 'Invalid key sk-123'], $this->error($this->suggest($id, [$unit])));

        $this->actAs('editor');
        [$status, $message] = $this->error($this->suggest($id, [$unit]));
        $this->assertSame(502, $status);
        $this->assertStringNotContainsString('sk-123', $message);

        add_filter('wp_ai_client_prevent_prompt', '__return_true');
        $this->assertSame(502, $this->suggest($id, [$unit])->get_status());
    }

    public function test_drafts_in_the_background(): void
    {
        $this->actAs('editor');
        $id = $this->post(['post_title' => 'About us', 'post_content' => self::CONTENT]);
        $published = $this->translated(['en' => 'vl-one', 'de' => 'vl-eins']);
        $order = fn (array $langs): int => $this->request('POST', '/ai/drafts', [
            'objectIds' => [$id, $published['en'], $published['de']],
            'targetLangs' => $langs,
        ])->get_data()['data']['queued'];

        $this->assertSame(1, $order(['de']), 'one is already published');
        $this->assertSame(['done' => 1, 'failed' => 0], $this->work());
        $german = get_post(versolect_translation($id, 'de'));
        $this->assertSame(['DE About us', 'draft'], [$german->post_title, $german->post_status]);
        $this->assertStringContainsString('<p>DE Read <a href="/more">more</a> &amp; learn.</p>', $german->post_content);
        $this->assertSame('vl-eins', get_post($published['de'])->post_title);

        // What a person has written stays, and costs nothing.
        wp_update_post(['ID' => $german->ID, 'post_title' => 'Über uns']);
        FakeAiProvider::$requests = [];
        $order(['de']);
        $this->work();
        $this->assertSame([], FakeAiProvider::$requests);
        $this->assertSame('Über uns', get_post($german->ID)->post_title);

        // Published after it was ordered.
        $order(['fr']);
        $french = $this->content->createTranslation('post', $id, 'fr');
        wp_publish_post($french);
        $this->content->createTranslation('post', $published['en'], 'fr');
        $this->assertSame(['done' => 1, 'failed' => 1], $this->work());
        $this->assertSame('About us', get_post($french)->post_title);
    }

    public function test_a_job_goes_on_where_it_stopped(): void
    {
        $this->actAs('editor');
        $paragraphs = array_map(static fn (int $i): string => "<p>Paragraph {$i}</p>", range(1, 60));
        $id = $this->post(['post_title' => 'Long', 'post_content' => implode("\n\n", $paragraphs)]);
        $this->request('POST', '/ai/drafts', ['objectIds' => [$id], 'targetLangs' => ['de']]);
        FakeAiProvider::connect(static function (array $message): string {
            if (count(FakeAiProvider::$requests) === 2) {
                throw new ServerException('Overloaded', 529);
            }

            return (string) json_encode(['translations' => array_map(
                static fn (array $text): array => ['id' => $text['id'], 'text' => self::german($text['text'])],
                $message['texts']
            )]);
        });
        $this->assertSame(['done' => 0, 'failed' => 1], $this->work());
        $this->assertSame(39, substr_count(get_post(versolect_translation($id, 'de'))->post_content, 'DE '));

        global $wpdb;
        $wpdb->query("UPDATE {$wpdb->prefix}versolect_jobs SET run_at = '2000-01-01 00:00:00'");
        $this->assertSame(['done' => 1, 'failed' => 0], $this->work());
        $this->assertSame(60, substr_count(get_post(versolect_translation($id, 'de'))->post_content, 'DE '));
        $this->assertCount(21, FakeAiProvider::$requests[2]['message']['texts'], 'nothing was translated twice');

        // Without any use, it is given up at once.
        FakeAiProvider::connect(static fn () => throw new ClientException('Invalid key', 401));
        $this->request('POST', '/ai/drafts', ['objectIds' => [$id], 'targetLangs' => ['fr']]);
        $this->work();
        $this->assertSame(1, Plugin::app()->container()->get(JobQueueInterface::class)->counts()['failed']);
    }

    public function test_strings(): void
    {
        $this->actAs('administrator');
        versolect_register_string('Vl', 'plain', 'Good <b>morning</b> %s');
        $key = TranslatableString::key('Vl', 'plain');
        $response = $this->request('POST', "/ai/strings/{$key}", ['lang' => 'de']);
        $this->assertSame('DE Good <b>morning</b> %s', $response->get_data()['data']['value'], (string) json_encode($response->get_data()));
        $this->assertSame('Good <b>morning</b> %s', versolect_translate('Good <b>morning</b> %s', 'Vl', 'plain', 'de'), 'nothing was saved');
        FakeAiProvider::translate(static fn (): ?string => null);
        $this->assertSame(422, $this->request('POST', "/ai/strings/{$key}", ['lang' => 'de'])->get_status());
        $this->assertSame(422, $this->request('POST', '/ai/strings/' . md5('x'), ['lang' => 'de'])->get_status());
    }

    public function test_bulk_action(): void
    {
        $this->actAs('editor');
        $label = 'Draft with AI';
        $offer = static fn (string $screen): array => apply_filters("bulk_actions-edit-{$screen}", []);
        $this->assertSame(
            ['versolect_ai_all', 'versolect_ai_en', 'versolect_ai_de', 'versolect_ai_fr'],
            array_keys(array_values($offer('post'))[1])
        );
        $this->assertCount(1, $offer('category'), 'terms have no drafts');
        $id = $this->post();
        $url = apply_filters('handle_bulk_actions-edit-post', 'edit.php', 'versolect_ai_all', [$id]);
        $this->assertSame('edit.php?versolect_queued=2', $url);
        $this->settings(['aiTranslation' => false]);
        $this->assertCount(1, $offer('post'), $label);
    }

    public function test_developers_can_change_the_request(): void
    {
        $this->actAs('editor');
        $id = $this->post(['post_title' => 'Team', 'post_content' => '']);
        add_filter('versolect_ai_instructions', static fn (string $text, string $from, string $to): string => "{$from}>{$to}", 10, 3);
        add_filter('versolect_ai_prompt', static fn ($builder) => $builder->using_model_preference('fake-1'));
        $this->suggest($id, [$this->units($id)[0]['id']]);
        $this->assertSame('en>de', FakeAiProvider::$requests[0]['instructions']);
        $this->settings(['aiProvider' => 'gone']);
        $this->assertSame(200, $this->suggest($id, [$this->units($id)[0]['id']])->get_status());
    }

    public static function german(string $text): string
    {
        return 'DE ' . $text;
    }

    /** @return array{done: int, failed: int} */
    private function work(): array
    {
        return Plugin::app()->container()->get(Worker::class)->run(20);
    }

    /** @return list<array<string, mixed>> */
    private function units(int $id): array
    {
        return $this->request('GET', '/content/texts', ['objectId' => $id, 'lang' => 'de'])->get_data()['data']['units'];
    }

    /** @param list<string> $units */
    private function suggest(int $id, array $units): \WP_REST_Response
    {
        return $this->request('POST', '/ai/texts', ['objectId' => $id, 'lang' => 'de', 'units' => $units]);
    }

    /** @return array{int, string} */
    private function error(\WP_REST_Response $response): array
    {
        return [$response->get_status(), $response->get_data()['message'] ?? ''];
    }
}
