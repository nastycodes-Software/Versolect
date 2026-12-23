<?php

declare(strict_types=1);

namespace Versolect\Integrations\Compatibility;

use Versolect\Content\StoredStrings;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Translation\Entities\TranslationRelation;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Frontend\LanguageLinks;
use Versolect\Frontend\LanguageSwitch;
use Versolect\Frontend\Switcher;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Answers the documented hooks of WPML. Element types are written as WPML does:
 * "post_page" and "tax_category", with term_taxonomy_ids for terms.
 */
final class WpmlApi
{
    private bool $hasSwitched = false;

    public function __construct(
        private LanguageManager $languages,
        private Router $router,
        private SettingsManager $settings,
        private ContentTranslationService $content,
        private TranslationRepositoryInterface $repository,
        private StringManager $strings,
        private StoredStrings $stored,
        private LanguageLinks $links,
        private LanguageSwitch $switch,
        private Switcher $switcher
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $filters = [
            'wpml_current_language' => fn (): string => $this->current(),
            'wpml_default_language' => fn (): ?string => $this->languages->default()?->code,
            'wpml_active_languages' => fn (mixed $value, mixed $args = []): array => $this->activeLanguages($args),
            'wpml_language_is_active' => fn (mixed $value, mixed $code = ''): bool
                => $this->languages->findByCode((string) $code)?->isEnabled ?? false,
            'wpml_is_rtl' => fn (): bool => $this->languages->findByCode($this->current())->isRtl ?? is_rtl(),
            'wpml_object_id' => [$this, 'objectId'],
            'wpml_permalink' => fn (mixed $url, mixed $code = null): string
                => $this->router->localize((string) $url, $this->code($code) ?? $this->router->current()),
            'wpml_home_url' => fn (mixed $url): string
                => $this->router->isFrontend() ? $this->router->home() : (string) $url,
            'wpml_element_type' => static fn (mixed $type): string => match (true) {
                taxonomy_exists((string) $type) => "tax_{$type}",
                post_type_exists((string) $type) => "post_{$type}",
                default => (string) $type,
            },
            'wpml_element_trid' => fn (mixed $value, mixed $id = 0, mixed $type = 'post_post'): ?int
                => $this->relation($id, $type)?->groupId,
            'wpml_get_element_translations' => fn (mixed $value, mixed $trid = 0, mixed $type = 'post_post'): array
                => $this->elements((int) $trid),
            'wpml_element_has_translations' => fn (mixed $value, mixed $id = 0, mixed $type = 'post_post'): bool
                => count($this->elements($this->relation($id, $type)->groupId ?? 0)) > 1,
            'wpml_element_language_code' => fn (mixed $value, mixed $args = []): ?string
                => $this->relation($args['element_id'] ?? 0, $args['element_type'] ?? 'post')?->languageCode,
            'wpml_element_language_details' => fn (mixed $value, mixed $args = []): ?object
                => $this->elementDetails((array) $args),
            'wpml_post_language_details' => fn (mixed $value, mixed $id = 0): array
                => $this->postLanguage((int) ($id ?: get_the_ID())),
            'wpml_is_translated_post_type' => fn (mixed $value, mixed $type = ''): bool
                => in_array($type, $this->settings->get()->enabledPostTypes, true),
            'wpml_is_translated_taxonomy' => fn (mixed $value, mixed $name = ''): bool
                => in_array($name, $this->settings->get()->enabledTaxonomies, true),
            'wpml_translate_single_string' => [$this, 'translateString'],
        ];

        foreach ($filters as $hook => $callback) {
            $wp->addFilter($hook, $callback, 10, 5);
        }

        $actions = [
            'wpml_switch_language' => [$this, 'switchLanguage'],
            'wpml_register_single_string' => fn (mixed $domain, mixed $name, mixed $value) => is_scalar($value)
                ? $this->stored->add((string) $domain, (string) $name, (string) $value)
                : null,
            'wpml_set_element_language_details' => [$this, 'setElement'],
            // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
            'wpml_add_language_selector' => fn () => print($this->switcher->render()),
            'wpml_footer_language_selector' => fn () => print($this->switcher->render()),
            // phpcs:enable
            'wpml_add_language_form_field' => fn () => printf(
                '<input type="hidden" name="lang" value="%s">',
                esc_attr($this->current())
            ),
            'wpml_make_post_duplicates' => function (mixed $id): void {
                if ($this->content->isTranslatable('post', (int) $id)) {
                    $this->content->createMissing('post', (int) $id, [], true);
                }
            },
        ];

        foreach ($actions as $hook => $callback) {
            $wp->addAction($hook, $callback, 10, 5);
        }
    }

    public function current(): string
    {
        return $this->router->isFrontend() ? $this->router->current() : 'all';
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function activeLanguages(mixed $args = []): array
    {
        $args = wp_parse_args(is_array($args) || is_string($args) ? $args : []);
        $languages = [];

        foreach ($this->links->all() as $link) {
            $language = $link['language'];
            $isCurrent = $link['isCurrent'] && $this->router->isFrontend();

            if (!empty($args['skip_missing']) && !$link['isTranslated'] && !$isCurrent) {
                continue;
            }

            $languages[$language->code] = [
                'id' => $language->id,
                'code' => $language->code,
                'language_code' => $language->code,
                'active' => $isCurrent ? '1' : 0,
                'missing' => $link['isTranslated'] ? 0 : 1,
                'native_name' => $language->nativeName,
                'translated_name' => $language->englishName,
                'default_locale' => $language->locale,
                'tag' => str_replace('_', '-', $language->locale),
                'encode_url' => 0,
                'country_flag_url' => '',
                'url' => $link['url'],
            ];
        }

        return $languages;
    }

    /**
     * Unlike other element functions this one takes plain type names and the
     * ids of terms.
     */
    public function objectId(mixed $id, mixed $type = 'post', mixed $orOriginal = false, mixed $code = null): ?int
    {
        $id = (int) $id;
        $type = (string) $type;
        $objectType = $type === 'tag' || taxonomy_exists($type) ? 'term' : 'post';
        $code = $this->code($code) ?? ($this->router->isFrontend() ? $this->router->current() : null);

        if ($id === 0) {
            return null;
        }

        // Content without languages is the same in all of them.
        if ($code === null || !$this->content->isTranslatable($objectType, $id)) {
            return $id;
        }

        $language = $this->content->getLanguage($objectType, $id) ?? $this->router->default();
        $translation = $language === $code
            ? $id
            : ($this->content->getTranslations($objectType, $id)[$code]['objectId'] ?? null);

        return $translation ?? ($orOriginal ? $id : null);
    }

    public function translateString(mixed $value, mixed $domain = '', mixed $name = '', mixed $code = null): mixed
    {
        return is_string($value)
            ? $this->strings->translate($value, (string) $domain, (string) $name, $this->code($code))
            : $value;
    }

    /**
     * Without a language it goes back to that of the request.
     */
    public function switchLanguage(mixed $code = null): void
    {
        if ($this->hasSwitched) {
            $this->switch->leave();
            $this->hasSwitched = false;
        }

        if (is_string($code) && $code !== '') {
            $this->hasSwitched = $this->switch->enter($code === 'all' ? null : strtolower($code));
        }
    }

    /**
     * @param array<string, mixed> $args
     */
    public function setElement(mixed $args): void
    {
        $args = (array) $args;
        [$type, $id] = self::element($args['element_id'] ?? 0, $args['element_type'] ?? 'post_post');
        $code = $this->code($args['language_code'] ?? null);

        if ($code === null || $id === 0 || !$this->content->isTranslatable($type, $id)) {
            return;
        }

        $members = empty($args['trid']) ? [] : $this->repository->relationsForGroup((int) $args['trid']);

        try {
            if ($members === [] || in_array($id, array_column($members, 'objectId'), true)) {
                $this->content->setLanguage($type, $id, $code);
            } else {
                $this->content->link($type, $members[0]->objectId, $id, $code);
            }
        } catch (DomainException) {
            // WPML does not report that either.
            return;
        }
    }

    /**
     * @return array<string, object>
     */
    private function elements(int $groupId): array
    {
        $members = $groupId === 0 ? [] : $this->repository->relationsForGroup($groupId);
        $source = null;
        $elements = [];

        foreach ($members as $member) {
            $source = $member->isOriginal ? $member->languageCode : $source;
        }

        foreach ($members as $member) {
            $isTerm = $member->objectType === 'term';
            $elements[$member->languageCode] = (object) [
                'translation_id' => $member->id,
                'language_code' => $member->languageCode,
                'source_language_code' => $member->isOriginal ? null : $source,
                'element_id' => $isTerm
                    ? (int) (get_term($member->objectId)->term_taxonomy_id ?? 0)
                    : $member->objectId,
                'term_id' => $isTerm ? $member->objectId : null,
                'original' => $member->isOriginal ? '1' : '0',
                'post_title' => $isTerm ? null : get_the_title($member->objectId),
                'name' => $isTerm ? (get_term($member->objectId)->name ?? null) : null,
            ];
        }

        return $elements;
    }

    /**
     * @param array<string, mixed> $args
     */
    private function elementDetails(array $args): ?object
    {
        $relation = $this->relation($args['element_id'] ?? 0, $args['element_type'] ?? 'post');

        return $relation === null ? null : (object) [
            'element_id' => (int) $args['element_id'],
            'trid' => $relation->groupId,
            'language_code' => $relation->languageCode,
            'source_language_code' => $this->elements($relation->groupId)[$relation->languageCode]
                ->source_language_code ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function postLanguage(int $id): array
    {
        $language = $this->languages->findByCode((string) $this->content->getLanguage('post', $id));

        return [
            'language_code' => $language?->code,
            'locale' => $language?->locale,
            'text_direction' => $language->isRtl ?? false,
            'display_name' => $language?->englishName,
            'native_name' => $language?->nativeName,
            'different_language' => $language !== null && $language->code !== $this->current(),
        ];
    }

    private function relation(mixed $id, mixed $type): ?TranslationRelation
    {
        [$objectType, $objectId] = self::element($id, $type);

        return $objectId === 0 ? null : $this->repository->relationForObject($objectType, $objectId);
    }

    /**
     * @return array{'post'|'term', int}
     */
    private static function element(mixed $id, mixed $type): array
    {
        $type = (string) $type;

        if (str_starts_with($type, 'tax_') || taxonomy_exists($type)) {
            $term = get_term_by('term_taxonomy_id', (int) $id);

            return ['term', $term instanceof \WP_Term ? $term->term_id : 0];
        }

        return ['post', (int) $id];
    }

    private function code(mixed $code): ?string
    {
        return is_string($code) && $code !== '' ? $this->languages->findByCode($code)?->code : null;
    }
}
