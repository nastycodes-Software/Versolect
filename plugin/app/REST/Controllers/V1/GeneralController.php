<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Core\Plugin;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\TypeBases;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\Integrations\Integrations;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Response;

final class GeneralController extends Controller
{
    public function __construct(
        WordPressContextInterface $wp,
        private LanguageManager $languages,
        private TypeBases $bases,
        private SettingsManager $settings,
        private Integrations $integrations
    ) {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $this->route('/statistics', 'GET', [$this, 'statistics'], [$this, 'canEdit']);
        $this->route('/post-types', 'GET', [$this, 'postTypes'], [$this, 'canManage']);
        $this->route('/taxonomies', 'GET', [$this, 'taxonomies'], [$this, 'canManage']);
        $this->route('/integrations', 'GET', [$this, 'integrations'], [$this, 'canManage']);
    }

    public function statistics(): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => [
            'languages' => count($this->languages->all()),
            'default' => $this->languages->default()?->code,
            'version' => Plugin::version(),
        ]);
    }

    /**
     * Post types that can be made translatable. Patterns and navigation menus
     * are not public, but their text is. Media files keep one entry for all
     * languages and have their own translated texts.
     */
    public function postTypes(): WP_REST_Response|WP_Error
    {
        $types = get_post_types(['public' => true, 'show_in_rest' => true], 'objects');
        $types += array_filter(array_map('get_post_type_object', [
            'wp_block' => 'wp_block',
            'wp_navigation' => 'wp_navigation',
        ]));
        unset($types['attachment']);

        return $this->respond(fn (): array => $this->describe('post', $types));
    }

    public function taxonomies(): WP_REST_Response|WP_Error
    {
        $taxonomies = get_taxonomies(['public' => true, 'show_in_rest' => true], 'objects');

        return $this->respond(fn (): array => $this->describe('term', $taxonomies));
    }

    /**
     * Plugins that Versolect works together with, and whether they are active.
     */
    public function integrations(): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->integrations->all());
    }

    /**
     * @param array<string, \WP_Post_Type|\WP_Taxonomy> $types
     * @param 'post'|'term'                              $objectType
     * @return list<array{slug: string, label: string, base: ?string, archiveBase: ?string, isRequired: bool}>
     */
    private function describe(string $objectType, array $types): array
    {
        return array_values(array_map(fn (\WP_Post_Type|\WP_Taxonomy $type): array => [
            'slug' => $type->name,
            'label' => (string) $type->label,
            'base' => $this->bases->find("{$objectType}:{$type->name}")['base'] ?? null,
            'archiveBase' => $objectType === 'post' ? $this->archiveBase($type->name) : null,
            'isRequired' => $this->settings->isRequired($objectType, $type->name),
        ], $types));
    }

    /**
     * The address of an archive that has a slug of its own. If it belongs to a
     * page, such as the shop of WooCommerce, the translations of the page count.
     */
    private function archiveBase(string $postType): ?string
    {
        $base = $this->bases->find("archive:{$postType}")['base'] ?? null;

        return $base === null || get_page_by_path($base) !== null ? null : $base;
    }
}
