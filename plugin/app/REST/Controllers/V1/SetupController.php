<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Catalog;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Entities\Settings;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\LanguagePacks;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Suggestions for languages, language packs of WordPress, and the first setup.
 */
final class SetupController extends Controller
{
    public function __construct(
        WordPressContextInterface $wp,
        private LanguageManager $languages,
        private SettingsManager $settings,
        private LanguagePacks $packs
    ) {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $manage = [$this, 'canManage'];
        $names = ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1];

        $this->route('/catalog', 'GET', [$this, 'catalog'], $manage);
        $this->route('/languages/(?P<code>[a-z0-9-]+)/pack', 'POST', [$this, 'pack'], $manage);
        $this->route('/setup', 'POST', [$this, 'setup'], $manage, [
            'locales' => $names + ['required' => true],
            'urlMode' => ['type' => 'string', 'enum' => Settings::URL_MODES, 'default' => 'prefix'],
            'postTypes' => $names,
        ]);
    }

    /**
     * Languages that can be added with one click.
     */
    public function catalog(): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => [
            'locale' => get_locale(),
            'canInstall' => $this->packs->canInstall(),
            'languages' => array_map(
                fn (array $entry): array => $entry + ['hasPack' => $this->packs->has($entry['locale'])],
                Catalog::all($this->packs->known())
            ),
        ]);
    }

    /**
     * Install the translation of WordPress for a language.
     */
    public function pack(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $language = $this->languages->findByCode((string) $request['code']);

        return $language === null ? $this->notFound() : $this->respond(function () use ($language): array {
            $this->packs->install($language->locale);

            return ['hasPack' => true];
        });
    }

    /**
     * The first locale becomes the default language. Languages that already
     * exist are kept, so the request can be repeated.
     */
    public function setup(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $catalog = array_column(Catalog::all($this->packs->known()), null, 'locale');
            $locales = array_values(array_unique((array) $request['locales']));
            $unknown = array_diff($locales, array_keys($catalog));

            if ($unknown !== []) {
                DomainException::raise(
                    /* translators: %s: language code */
                    __('Unknown language "%s".', 'versolect'),
                    (string) reset($unknown)
                );
            }

            foreach ($locales as $order => $locale) {
                if ($this->languages->findByCode($catalog[$locale]['code']) === null) {
                    $this->languages->create($catalog[$locale] + ['order' => $order, 'isEnabled' => true]);
                }
            }

            $this->languages->setDefault($catalog[$locales[0]]['code']);
            $this->settings->update(
                ['urlMode' => $request['urlMode']]
                + ($request['postTypes'] === null ? [] : ['enabledPostTypes' => array_values((array) $request['postTypes'])])
            );

            return ['languages' => array_map(static fn (string $locale): string => $catalog[$locale]['code'], $locales)];
        }, 201);
    }
}
