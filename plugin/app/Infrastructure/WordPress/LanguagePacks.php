<?php

declare(strict_types=1);

namespace Versolect\Infrastructure\WordPress;

use Versolect\Core\Exceptions\DomainException;

/**
 * Translations of WordPress itself, for dates, forms and messages in the
 * language of a page.
 */
final class LanguagePacks
{
    /**
     * Languages WordPress is translated into. Asks wordpress.org at most every
     * three hours; empty if it cannot be reached.
     *
     * @return array<string, array{language: string, english_name: string, native_name: string, iso: array<int, string>}>
     */
    public function known(): array
    {
        require_once ABSPATH . 'wp-admin/includes/translation-install.php';

        return wp_get_available_translations();
    }

    public function has(string $locale): bool
    {
        return $locale === 'en_US' || in_array($locale, get_available_languages(), true);
    }

    public function canInstall(): bool
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/translation-install.php';

        return current_user_can('install_languages') && wp_can_install_language_pack();
    }

    /**
     * Also gets the translations of installed plugins and themes.
     */
    public function install(string $locale): void
    {
        if ($this->has($locale)) {
            return;
        }

        if (!$this->canInstall()) {
            DomainException::raise(
                __('WordPress may not write files here. Install the language with "wp language core install".', 'versolect')
            );
        }

        if (!isset($this->known()[$locale])) {
            DomainException::raise(/* translators: %s: locale */ __('WordPress has no translation for "%s".', 'versolect'), $locale);
        }

        if (wp_download_language_pack($locale) !== $locale) {
            DomainException::raise(__('The language pack could not be downloaded from wordpress.org.', 'versolect'));
        }

        // WordPress asks for updates of plugins with the installed languages.
        delete_site_transient('update_plugins');
        delete_site_transient('update_themes');
    }
}
