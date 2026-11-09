<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Contracts\ContentAdapterInterface;

/**
 * The language content is shown in. Content without a language, and content of
 * types that are not translated, belongs to the default language.
 */
final class ContentLanguage
{
    public function __construct(
        private Router $router,
        private SettingsManager $settings,
        private ContentAdapterInterface $content
    ) {
    }

    public function of(string $objectType, int $id): string
    {
        $settings = $this->settings->get();
        $translated = $objectType === 'term'
            ? in_array(get_term($id)->taxonomy ?? '', $settings->enabledTaxonomies, true)
            : in_array(get_post_type($id), $settings->enabledPostTypes, true);

        // WordPress loads the meta of all objects in a list at once, so this
        // needs no query per object.
        return ($translated ? $this->content->getLanguage($objectType, $id) : null) ?? $this->router->default();
    }
}
