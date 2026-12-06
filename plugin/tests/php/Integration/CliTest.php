<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Tests\Support\FakeAiProvider;

/**
 * Runs the commands as somebody would type them, in the same transaction.
 */
final class CliTest extends IntegrationTestCase
{
    public function test_export_and_import(): void
    {
        $directory = get_temp_dir() . 'vl-' . wp_generate_password(8, false);
        mkdir($directory);
        $id = $this->post(['post_title' => 'Good morning', 'post_content' => '']);

        try {
            $this->assertStringContainsString('1 objects, 1 texts, 2 words', $this->wp("versolect export {$id} --lang=de --dir={$directory}"));
            $file = glob("{$directory}/*-en-de.xlf")[0];
            file_put_contents($file, preg_replace(
                '~<target state="needs-translation"/>~',
                '<target>Guten Morgen</target>',
                (string) file_get_contents($file)
            ));

            $this->assertStringContainsString('1 created, 0 updated, 0 unchanged, 0 failed (nothing was saved)', $this->wp("versolect import {$file} --dry-run"));
            $this->assertNull(versolect_translation($id, 'de'));
            $this->assertStringContainsString('1 created', $this->wp("versolect import {$file} --status=publish"));
            $post = get_post(versolect_translation($id, 'de'));
            $this->assertSame(['Guten Morgen', 'publish'], [$post->post_title, $post->post_status]);

            $this->assertStringContainsString('nothing to translate', $this->wp("versolect export {$id} --lang=de --missing --dir={$directory}"));
            $this->wp("versolect export --post_type=post --taxonomy=category --strings --xliff=2.1 --dir={$directory}");
            $this->assertCount(2, glob("{$directory}/*-en-*.xlf"), 'one file per language, the old one was replaced');
            $this->assertStringContainsString('version="2.1"', (string) file_get_contents($file));
            $this->assertStringContainsString('not translatable', $this->wp("versolect export --post_type=nope --dir={$directory}", 1));
            $this->assertStringContainsString('Cannot read', $this->wp("versolect import {$directory}/nope.xlf", 1));
        } finally {
            array_map('unlink', glob("{$directory}/*"));
            rmdir($directory);
        }
    }

    public function test_content(): void
    {
        $id = $this->post(['post_title' => 'Vlcli one']);
        $other = $this->post(['post_title' => 'Vlcli two']);
        $this->assertSame("{$other} {$id}", trim($this->wp('versolect content list --missing=de --search=Vlcli --format=ids')));

        $this->assertStringContainsString("{$id} -> de:", $this->wp("versolect content translate {$id} --lang=de,fr"));
        $this->assertSame((string) $other, trim($this->wp('versolect content list --lang=en --missing=de --search=Vlcli --format=ids')));
        $german = versolect_translation($id, 'de');
        $rows = json_decode($this->wp('versolect content list --lang=de --search=Vlcli --format=json'), true);
        $this->assertSame([$german, 'de', "en:{$id} de:{$german} fr:" . versolect_translation($id, 'fr')], [
            $rows[0]['id'], $rows[0]['lang'], $rows[0]['translations'],
        ]);

        $this->wp("versolect content mirror {$german}");
        $this->assertTrue($this->content->getTranslations('post', $id)['de']['isMirror']);
        $this->wp("versolect content mirror {$german} --off");
        $this->wp("versolect content unlink {$german}");
        $this->assertNull(versolect_translation($id, 'de'));
        $this->wp("versolect content language de {$other}");
        $this->wp("versolect content link {$id} {$other} de");
        $this->assertSame($other, versolect_translation($id, 'de'));
        $this->assertStringContainsString('2 translation(s) synchronized', $this->wp("versolect content resync {$id}"));
        $this->assertStringContainsString('queued', $this->wp('versolect content resync --all'));
        $this->assertStringContainsString('1 done, 0 failed, 0 left', $this->wp('versolect job run'));
        $this->assertStringContainsString('failed: 0', $this->wp('versolect job list'));
        $this->assertStringContainsString('de', $this->wp('versolect content stats'));

        $this->assertStringContainsString('not configured', $this->wp("versolect content translate {$id} --lang=it", 1));
        $this->assertStringContainsString('--all', $this->wp('versolect content resync', 1));
    }

    public function test_ai_and_health(): void
    {
        if (!function_exists('wp_ai_client_prompt')) {
            self::markTestSkipped('Needs WordPress 7.0.');
        }

        $id = $this->post(['post_title' => 'Vl team', 'post_content' => '']);
        FakeAiProvider::translate(static fn (string $text): string => "DE {$text}");
        $this->assertStringContainsString('turned off', $this->wp("versolect ai translate {$id} --lang=de", 1));
        $this->wp('versolect setting set aiTranslation yes');
        $status = $this->wp('versolect ai status');
        $this->assertStringContainsString('language model: ready', $status);
        $this->assertStringContainsString('- fake: connected', $status);
        $this->assertStringContainsString("{$id} -> de: 1 text(s)", $this->wp("versolect ai translate {$id} --lang=de"));
        $this->assertSame('DE Vl team', get_post(versolect_translation($id, 'de'))->post_title);
        $this->assertStringContainsString('1 translation(s) queued', $this->wp("versolect ai translate {$id} --lang=fr --background"));
        $this->assertStringContainsString('1 done, 0 failed', $this->wp('versolect job run'));
        FakeAiProvider::$isConnected = false;
        $other = $this->post(['post_title' => 'Vl other']);
        $this->assertStringContainsString('1 translation(s) failed', $this->wp("versolect ai translate {$other} --lang=de", 1));

        global $wpdb;
        $wpdb->delete($wpdb->posts, ['ID' => $other]);
        $this->assertMatchesRegularExpression('/orphans\s+1\s+yes\s+post:' . $other . '/', $this->wp('versolect health check', 1));
        $this->assertStringContainsString('orphans: 1', $this->wp('versolect health repair'));
        $this->assertStringContainsString('by hand', $this->wp('versolect health repair hreflang', 1));
        $this->assertStringNotContainsString('orphans', (string) \WP_CLI::runcommand('versolect health check --format=json', [
            'launch' => false, 'return' => true, 'exit_error' => false,
        ]));
    }

    public function test_languages_and_settings(): void
    {
        $this->assertSame(
            ['code' => 'en', 'locale' => 'en_US', 'name' => 'English', 'default' => 'yes', 'enabled' => 'yes'],
            json_decode($this->wp('versolect language list --format=json'), true)[0]
        );
        $this->wp('versolect language update de --name=Österreichisch --locale=de_AT --enabled=no --fallback=en');
        $german = $this->languages->findByCode('de');
        $this->assertSame(['Österreichisch', 'de_AT', false, 'en'], [$german->nativeName, $german->locale, $german->isEnabled, $german->fallbackCode]);
        $this->assertStringContainsString('neither yes nor no', $this->wp('versolect language update de --enabled=perhaps', 1));
        $this->assertStringContainsString('cannot be disabled', $this->wp('versolect language update en --enabled=no', 1));
        $this->assertStringContainsString('Say what', $this->wp('versolect language update de', 1));

        $this->wp('versolect setting set sync meta,taxonomies');
        $this->assertSame('["taxonomies","meta"]', trim($this->wp('versolect setting get sync')));
        $this->wp('versolect setting set hideDefaultPrefix no');
        $this->assertContains(
            ['key' => 'hideDefaultPrefix', 'value' => 'false'],
            json_decode($this->wp('versolect setting list --format=json'), true)
        );

        foreach (['urlMode nope', 'sync nope', 'slugs nope', 'nope 1', 'copyContent nope'] as $wrong) {
            $this->wp("versolect setting set {$wrong}", 1);
        }
    }

    /**
     * @return string Everything the command has written.
     */
    private function wp(string $command, int $expectedCode = 0): string
    {
        $result = \WP_CLI::runcommand($command, ['launch' => false, 'return' => 'all', 'exit_error' => false]);
        $output = $result->stdout . $result->stderr;
        $this->assertSame($expectedCode, $result->return_code, $output);

        return $output;
    }
}
