<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Adds the parameter `lang` to the core REST lists of translated content, for
 * example /wp/v2/posts?lang=de. Without it the lists show every language.
 */
final class RestLanguage
{
    public function __construct(private SettingsManager $settings, private LanguageManager $languages)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $settings = $this->settings->get();

        foreach ([...$settings->enabledPostTypes, ...$settings->enabledTaxonomies] as $type) {
            $wp->addFilter("rest_{$type}_collection_params", [$this, 'describe']);
            $wp->addFilter("rest_{$type}_query", [$this, 'apply'], 10, 2);
        }
    }

    /**
     * @param array<string, array<string, mixed>> $params
     * @return array<string, array<string, mixed>>
     */
    public function describe(array $params): array
    {
        $params['lang'] = [
            'description' => __('Limit the result to one language.', 'versolect'),
            'type' => 'string',
            'enum' => array_map(static fn (Language $l): string => $l->code, $this->languages->all()),
        ];

        return $params;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function apply(array $args, \WP_REST_Request $request): array
    {
        if ($request['lang'] !== null) {
            $args['lang'] = $request['lang'];
        }

        return $args;
    }
}
