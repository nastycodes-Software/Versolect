<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Core\Container\Container;
use Versolect\Core\Plugin;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Adds a language-switcher dropdown to the WP admin bar on post-type
 * list screens. When a language is selected, the list table is filtered
 * to show only posts in that language.
 */
final class AdminBarServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
    }

    public function boot(Container $container): void
    {
        /** @var WordPressContextInterface $wp */
        $wp = $container->get(WordPressContextInterface::class);

        $wp->addAction('admin_bar_menu', [$this, 'renderSwitcher'], 999);
        $wp->addAction('pre_get_posts', [$this, 'filterByLanguage']);
        $wp->addAction('admin_head', [$this, 'inlineStyles']);
    }

    /**
     * Add the language switcher node to the admin bar.
     */
    public function renderSwitcher(\WP_Admin_Bar $bar): void
    {
        if (!is_admin()) {
            return;
        }

        $screen = get_current_screen();
        if ($screen === null || $screen->base !== 'edit') {
            return;
        }

        /** @var SettingsManager $settingsMgr */
        $settingsMgr = Plugin::app()->container()->get(SettingsManager::class);
        $enabledTypes = $settingsMgr->get()->enabledPostTypes;

        $postType = $screen->post_type;
        if (!in_array($postType, $enabledTypes, true)) {
            return;
        }

        /** @var LanguageManager $langMgr */
        $langMgr = Plugin::app()->container()->get(LanguageManager::class);

        // Hidden languages too: they are the ones people are working on.
        $languages = $langMgr->all();
        if ($languages === []) {
            return;
        }

        $currentLang = sanitize_text_field(wp_unslash($_GET['versolect_lang'] ?? ''));
        if ($currentLang === '') {
            // Show "All languages" as active by default
            $currentLabel = __('All', 'versolect');
        } else {
            $activeLang = null;
            foreach ($languages as $lang) {
                if ($lang->code === $currentLang) {
                    $activeLang = $lang;
                    break;
                }
            }
            $currentLabel = $activeLang !== null
                ? $activeLang->nativeName
                : strtoupper($currentLang);
        }

        $bar->add_node([
            'id'    => 'versolect-language-switcher',
            'title' => '🌐 ' . $currentLabel,
        ]);

        // "All languages" option (removes the filter)
        $bar->add_node([
            'id'     => 'versolect-lang-all',
            'parent' => 'versolect-language-switcher',
            'title'  => __('All languages', 'versolect'),
            'href'   => remove_query_arg('versolect_lang'),
            'meta'   => [
                'class' => $currentLang === '' ? 'versolect-lang-active' : '',
            ],
        ]);

        foreach ($languages as $lang) {
            $isActive = $lang->code === $currentLang;

            $bar->add_node([
                'id'     => 'versolect-lang-' . $lang->code,
                'parent' => 'versolect-language-switcher',
                'title'  => $this->formatLabel($lang),
                'href'   => $this->buildUrl($postType, $lang->code),
                'meta'   => [
                    'class' => $isActive ? 'versolect-lang-active' : '',
                ],
            ]);
        }
    }

    /**
     * Filter the main query on admin list tables when `versolect_lang` is set.
     */
    public function filterByLanguage(\WP_Query $query): void
    {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }

        if (!isset($_GET['versolect_lang'])) {
            return;
        }

        $langCode = sanitize_text_field(wp_unslash($_GET['versolect_lang']));
        if ($langCode === '') {
            return;
        }

        $screen = get_current_screen();
        if ($screen === null || $screen->base !== 'edit') {
            return;
        }

        // Also finds content without a language, which counts as the default one.
        $query->set('lang', $langCode);
    }

    /**
     * Minimal inline styles for the active language highlight.
     */
    public function inlineStyles(): void
    {
        ?>
        <style>
            .versolect-lang-active { font-weight: 700; }
            .versolect-lang-active::before { content: "\2713\00a0"; }
        </style>
        <?php
    }

    /**
     * Build the filter URL for a given post type and language code.
     */
    private function buildUrl(string $postType, string $langCode): string
    {
        $args = ['post_type' => $postType, 'versolect_lang' => $langCode];

        return add_query_arg($args, admin_url('edit.php'));
    }

    /**
     * Format a language label: "Native Name (CODE)".
     */
    private function formatLabel(Language $lang): string
    {
        return $lang->nativeName . ' (' . strtoupper($lang->code) . ')';
    }
}
