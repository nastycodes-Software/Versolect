<?php

declare(strict_types=1);

namespace Versolect\Tests\Unit;

use Versolect\Core\Support\Paths;
use Versolect\Integrations\Compatibility\WpmlConfig;
use PHPUnit\Framework\TestCase;

final class WpmlConfigTest extends TestCase
{
    public function test_reads_every_section(): void
    {
        $config = WpmlConfig::parse(<<<'XML'
            <wpml-config>
                <custom-types>
                    <custom-type translate="1">book</custom-type>
                    <custom-type translate="2">movie</custom-type>
                    <custom-type translate="0">log</custom-type>
                </custom-types>
                <taxonomies><taxonomy translate="1">genre</taxonomy></taxonomies>
                <custom-fields>
                    <custom-field action="translate">_subtitle</custom-field>
                    <custom-field action="copy_once"> _layout </custom-field>
                </custom-fields>
                <custom-term-fields><custom-term-field action="copy">icon</custom-term-field></custom-term-fields>
                <custom-fields-texts>
                    <key name="_box"><key name="title"/><key name="rows"><key name="*"><key name="text"/></key></key></key>
                </custom-fields-texts>
                <admin-texts>
                    <key name="my_options"><key name="footer"/><key name="title-*"/></key>
                    <key name="my_notice"/>
                </admin-texts>
                <gutenberg-blocks>
                    <gutenberg-block type="my/card" translate="1"><key name="headline"/></gutenberg-block>
                    <gutenberg-block type="my/raw" translate="0"><key name="code"/></gutenberg-block>
                </gutenberg-blocks>
            </wpml-config>
            XML);

        $this->assertSame(['book', 'movie'], $config['types']);
        $this->assertSame(['genre'], $config['taxonomies']);
        $this->assertSame(['_subtitle' => 'translate', '_layout' => 'copy-once'], $config['meta']['post']);
        $this->assertSame(['icon' => 'copy'], $config['meta']['term']);
        $this->assertSame(['_box.title', '_box.rows.*.text'], $config['metaPaths']);
        $this->assertSame(['footer', 'title-*'], $config['options']['my_options']);
        $this->assertSame(['', '*', '*.*'], $config['options']['my_notice']);
        $this->assertSame(['my/card' => ['headline']], $config['blocks']);
    }

    public function test_ignores_files_that_are_broken_or_dangerous(): void
    {
        $this->assertSame([], WpmlConfig::parse('<wpml-config><custom-types>')['types']);
        $this->assertSame([], WpmlConfig::parse('')['types']);
        $config = WpmlConfig::parse(
            '<!DOCTYPE x [<!ENTITY f SYSTEM "file:///etc/passwd">]><wpml-config><custom-types>'
            . '<custom-type translate="1">&f;</custom-type></custom-types></wpml-config>'
        );
        $this->assertStringNotContainsString('root', implode('', $config['types']));
    }

    public function test_paths_with_a_wildcard_inside_of_a_name(): void
    {
        $seen = [];
        $result = Paths::map(
            ['title-post' => 'A', 'title-page' => 'B', 'metadesc-post' => 'C', 'title' => 'D'],
            ['title-*'],
            static function (string $text, string $path) use (&$seen): string {
                $seen[] = $path;

                return strtolower($text);
            }
        );

        $this->assertSame(['title-post', 'title-page'], $seen);
        $this->assertSame(['title-post' => 'a', 'title-page' => 'b', 'metadesc-post' => 'C', 'title' => 'D'], $result);
    }
}
