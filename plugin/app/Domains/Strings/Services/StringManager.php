<?php

declare(strict_types=1);

namespace Versolect\Domains\Strings\Services;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Repositories\StringRepositoryInterface;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Translates strings and manages their translations.
 */
final class StringManager
{
    public const STATUSES = ['missing', 'outdated', 'translated'];

    /** @var array<string, array{strings: array<string, mixed>, values: array<string, string>}> */
    private array $bySource = [];

    public function __construct(
        private StringRepositoryInterface $repository,
        private StringRegistry $registry,
        private LanguageManager $languages,
        private Router $router,
        private WordPressContextInterface $wp
    ) {
    }

    /**
     * The text in a language, or unchanged if there is no translation. Without
     * a language it is that of the page; outside of the front end nothing changes.
     */
    public function translate(string $value, string $context, string $name, ?string $languageCode = null): string
    {
        $languageCode ??= $this->router->isFrontend() ? $this->router->current() : null;

        if ($languageCode === null || trim($value) === '') {
            return $value;
        }

        $key = TranslatableString::key($context, $name);

        return $this->repository->forLanguage($languageCode)[$key]['value'] ?? $value;
    }

    public function hasTranslations(?string $languageCode): bool
    {
        return $languageCode !== null && $this->repository->forLanguage($languageCode) !== [];
    }

    /**
     * What is stored for a language, or null.
     */
    public function translation(string $context, string $name, string $languageCode): ?string
    {
        return $this->repository->forLanguage($languageCode)[TranslatableString::key($context, $name)]['value'] ?? null;
    }

    /**
     * Translation of a text of which only the text itself is known.
     *
     * @param string|null $languageCode Defaults to the language of the page.
     */
    public function translateText(string $value, ?string $languageCode = null): string
    {
        $languageCode ??= $this->router->isFrontend() ? $this->router->current() : null;

        if ($languageCode === null || trim($value) === '') {
            return $value;
        }

        $strings = $this->repository->forLanguage($languageCode);

        if (($this->bySource[$languageCode]['strings'] ?? null) !== $strings) {
            $this->bySource[$languageCode] = [
                'strings' => $strings,
                'values' => array_column($strings, 'value', 'source'),
            ];
        }

        return (string) ($this->bySource[$languageCode]['values'][$value] ?? $value);
    }

    /**
     * @return list<array{
     *     key: string,
     *     context: string,
     *     name: string,
     *     value: string,
     *     isMultiline: bool,
     *     translations: array<string, array{value: string, isOutdated: bool}>
     * }>
     */
    public function all(): array
    {
        $translations = [];

        foreach ($this->languages->all() as $language) {
            $translations[$language->code] = $this->repository->forLanguage($language->code);
        }

        return array_values(array_map(
            fn (TranslatableString $string): array => $this->describe($string, $translations),
            array_filter($this->registry->all(), static fn (TranslatableString $string): bool => $string->isListed)
        ));
    }

    /**
     * Strings that contain a text and have a state in a language.
     *
     * @param array{search?: ?string, context?: ?string, lang?: ?string, status?: ?string} $filter
     * @return list<array<string, mixed>>
     */
    public function find(array $filter): array
    {
        $search = mb_strtolower(trim((string) ($filter['search'] ?? '')));
        $context = (string) ($filter['context'] ?? '');
        $language = strtolower((string) ($filter['lang'] ?? ''));
        $status = (string) ($filter['status'] ?? '');

        return array_values(array_filter($this->all(), static function (array $string) use (
            $search,
            $context,
            $language,
            $status
        ): bool {
            $texts = [$string['name'], $string['value'], ...array_column($string['translations'], 'value')];

            return ($context === '' || $string['context'] === $context)
                && ($search === '' || str_contains(mb_strtolower(implode("\n", $texts)), $search))
                && ($status === '' || $language === ''
                    || self::status($string['translations'][$language] ?? null) === $status);
        }));
    }

    /**
     * Store a translation. An empty one removes it.
     *
     * @return array<string, mixed> The string with all its translations.
     */
    public function save(string $key, string $languageCode, string $value): array
    {
        $string = $this->registry->find($key) ?? DomainException::raise(__('This string does not exist.', 'versolect'));
        $language = $this->languages->get($languageCode);
        $value = $this->sanitize($string, $value);

        if (trim($value) === '') {
            $this->repository->delete($key, $language->code);
        } else {
            $this->repository->save($string, $language->code, $value);
        }

        $translations = [];

        foreach ($this->languages->all() as $each) {
            $translations[$each->code] = $this->repository->forLanguage($each->code);
        }

        return $this->describe($string, $translations);
    }

    private function sanitize(TranslatableString $string, string $value): string
    {
        // Without a user (cron, WP-CLI) there is nobody to restrict.
        if ($this->wp->currentUserId() !== 0 && !$this->wp->currentUserCan('unfiltered_html')) {
            $value = wp_kses_post($value);
        }

        return $string->sanitize === null ? $value : ($string->sanitize)($value);
    }

    /**
     * @param array{value: string, isOutdated: bool}|null $translation
     */
    private static function status(?array $translation): string
    {
        return match (true) {
            $translation === null => 'missing',
            $translation['isOutdated'] => 'outdated',
            default => 'translated',
        };
    }

    /**
     * @param array<string, array<string, array{value: string, source: string}>> $translations By language and key.
     * @return array{
     *     key: string,
     *     context: string,
     *     name: string,
     *     value: string,
     *     isMultiline: bool,
     *     translations: array<string, array{value: string, isOutdated: bool}>
     * }
     */
    private function describe(TranslatableString $string, array $translations): array
    {
        $own = [];

        foreach ($translations as $code => $strings) {
            if (isset($strings[$string->key])) {
                $own[$code] = [
                    'value' => $strings[$string->key]['value'],
                    'isOutdated' => $strings[$string->key]['source'] !== $string->value,
                ];
            }
        }

        return [
            'key' => $string->key,
            'context' => $string->context,
            'name' => $string->name,
            'value' => $string->value,
            'isMultiline' => $string->isMultiline || str_contains($string->value, "\n"),
            'translations' => $own,
        ];
    }
}
