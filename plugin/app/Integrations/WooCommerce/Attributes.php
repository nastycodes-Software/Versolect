<?php

declare(strict_types=1);

namespace Versolect\Integrations\WooCommerce;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;

/**
 * Attributes of products. Global ones are terms ("pa_color"); those of a single
 * product are text ("Small | Large"), and variations refer to that text.
 */
final class Attributes
{
    private const META = '_product_attributes';

    public function __construct(
        private TranslationRepositoryInterface $repository,
        private ContentTranslationService $content,
        private SettingsManager $settings
    ) {
    }

    /**
     * A variation needs its attributes in its language, so create what is
     * missing, with the name of the original.
     *
     * @param array<string> $languages
     */
    public function createTerms(int $productId, array $languages, ?string $taxonomy = null): void
    {
        $taxonomies = array_values(array_filter(
            $taxonomy === null ? get_object_taxonomies('product') : [$taxonomy],
            fn (string $name): bool => str_starts_with($name, 'pa_')
                && in_array($name, $this->settings->get()->enabledTaxonomies, true)
        ));
        $terms = $taxonomies === [] ? [] : wp_get_object_terms($productId, $taxonomies, ['fields' => 'ids']);

        foreach (is_array($terms) ? array_map('intval', $terms) : [] as $id) {
            foreach (array_filter($languages) as $language) {
                try {
                    if ($this->content->getLanguage('term', $id) !== $language) {
                        $this->content->createTranslation('term', $id, $language);
                    }
                } catch (DomainException) {
                    // The product is more important than one of its attributes.
                    continue;
                }
            }
        }
    }

    /**
     * Attributes of the source with the texts the translation already has.
     *
     * @param array<int|string, mixed> $attributes
     * @return array<int|string, mixed>
     */
    public function merge(array $attributes, int $targetId): array
    {
        $own = self::of($targetId);

        foreach ($attributes as $key => $attribute) {
            if (
                is_array($attribute)
                && empty($attribute['is_taxonomy'])
                && isset($own[$key]['name'], $own[$key]['value'])
                && count(self::options($own[$key])) === count(self::options($attribute))
            ) {
                $attributes[$key]['name'] = $own[$key]['name'];
                $attributes[$key]['value'] = $own[$key]['value'];
            }
        }

        return $attributes;
    }

    /**
     * Chosen values, such as those of a variation, in another language.
     *
     * @param array<int|string, mixed> $choice Attribute, with or without "attribute_" => slug or text.
     * @return array<int|string, mixed>
     */
    public function translateChoice(array $choice, int $sourceId, int $targetId, string $language): array
    {
        foreach ($choice as $name => $value) {
            $key = (string) preg_replace('/^attribute_/', '', (string) $name);

            if (is_string($value) && $value !== '') {
                $choice[$name] = str_starts_with($key, 'pa_')
                    ? $this->translateSlug($value, $key, $sourceId, $language)
                    : self::translateOption($value, $key, $sourceId, $targetId);
            }
        }

        return $choice;
    }

    /**
     * @return array<string, array{text: string, note: string}>
     */
    public function texts(int $productId): array
    {
        $texts = [];

        foreach (self::of($productId) as $key => $attribute) {
            if (is_array($attribute) && empty($attribute['is_taxonomy'])) {
                $note = 'WooCommerce: ' . ($attribute['name'] ?? $key);
                $texts["{$key}.name"] = ['text' => (string) ($attribute['name'] ?? ''), 'note' => $note];

                foreach (self::options($attribute) as $i => $option) {
                    $texts["{$key}.{$i}"] = ['text' => $option, 'note' => $note];
                }
            }
        }

        return $texts;
    }

    /**
     * @param array<string, string> $texts
     */
    public function saveTexts(int $sourceId, int $targetId, array $texts): void
    {
        $attributes = $this->merge(self::of($sourceId), $targetId);

        foreach ($attributes as $key => $attribute) {
            if (!is_array($attribute) || !empty($attribute['is_taxonomy'])) {
                continue;
            }

            $options = self::options($attribute);

            foreach ($options as $i => $option) {
                // The separator would make two options of one.
                $options[$i] = trim(str_replace('|', '/', wp_strip_all_tags($texts["{$key}.{$i}"] ?? $option)));
            }

            $attributes[$key]['name'] = wp_strip_all_tags($texts["{$key}.name"] ?? (string) $attribute['name']);
            $attributes[$key]['value'] = implode(' | ', $options);
        }

        update_post_meta($targetId, self::META, wp_slash($attributes));
    }

    private function translateSlug(string $slug, string $taxonomy, int $productId, string $language): string
    {
        $terms = wp_get_object_terms($productId, $taxonomy);

        foreach (is_array($terms) ? $terms : [] as $term) {
            if ($term->slug === $slug) {
                $id = $this->repository->translationsOf('term', [$term->term_id], $language)[$term->term_id] ?? 0;
                $translation = $id > 0 ? get_term($id, $taxonomy) : null;

                return $translation instanceof \WP_Term ? $translation->slug : $slug;
            }
        }

        return $slug;
    }

    /**
     * Options have no id, but their order is the same in all languages.
     */
    private static function translateOption(string $value, string $key, int $sourceId, int $targetId): string
    {
        $position = array_search($value, self::options(self::of($sourceId)[$key] ?? []), true);

        return $position === false ? $value : self::options(self::of($targetId)[$key] ?? [])[$position] ?? $value;
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function of(int $productId): array
    {
        $attributes = get_post_meta($productId, self::META, true);

        return is_array($attributes) ? $attributes : [];
    }

    /**
     * @return list<string>
     */
    private static function options(mixed $attribute): array
    {
        $value = is_array($attribute) ? (string) ($attribute['value'] ?? '') : '';

        return $value === '' ? [] : array_map('trim', explode('|', $value));
    }
}
