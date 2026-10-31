<?php

declare(strict_types=1);

namespace Versolect\Domains\Language\Entities;

use Versolect\Core\Exceptions\DomainException;

/**
 * Immutable representation of a single managed language.
 *
 * A Language is a value object: equality is determined by its ISO code.
 * Mutations return a new instance via {@see self::with()}.
 */
final class Language
{
    /** The code becomes part of URLs: "de", "pt-br", "zh-hans". */
    public const CODE_PATTERN = '/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/D';
    public const LOCALE_PATTERN = '/^[a-z]{2,3}(_[A-Za-z0-9]{2,12})*$/D';

    /**
     * @param int         $id           Internal surrogate key (0 for unsaved).
     * @param string      $code         ISO 639-1 language code, e.g. "en".
     * @param string      $locale       WordPress locale, e.g. "en_US".
     * @param string      $englishName  English name used for administration.
     * @param string      $nativeName   Endonym, e.g. "Deutsch".
     * @param bool        $isDefault    Exactly one language is the default.
     * @param bool        $isEnabled    Whether the language is publicly active.
     * @param bool        $isRtl        Right-to-left script.
     * @param string|null $flag         URL or emoji/code for the flag asset.
     * @param string|null $icon         Optional icon identifier.
     * @param string|null $fallbackCode ISO code used when a translation misses.
     * @param string|null $region       Regional variant, e.g. "AT".
     * @param int         $order        Sort order in switchers.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $code,
        public readonly string $locale,
        public readonly string $englishName,
        public readonly string $nativeName,
        public readonly bool $isDefault = false,
        public readonly bool $isEnabled = true,
        public readonly bool $isRtl = false,
        public readonly ?string $flag = null,
        public readonly ?string $icon = null,
        public readonly ?string $fallbackCode = null,
        public readonly ?string $region = null,
        public readonly int $order = 0
    ) {
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            DomainException::raise(/* translators: %s: language code */ __('"%s" is not a valid language code.', 'versolect'), $code);
        }

        if (preg_match(self::LOCALE_PATTERN, $locale) !== 1) {
            DomainException::raise(/* translators: %s: locale */ __('"%s" is not a valid locale.', 'versolect'), $locale);
        }

        if (trim($nativeName) === '') {
            DomainException::raise(__('A language needs a name.', 'versolect'));
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) ($data['id'] ?? 0),
            code: strtolower((string) ($data['code'] ?? '')),
            locale: (string) ($data['locale'] ?? ''),
            englishName: (string) ($data['englishName'] ?? $data['english_name'] ?? $data['nativeName'] ?? ''),
            nativeName: (string) ($data['nativeName'] ?? $data['native_name'] ?? ''),
            isDefault: (bool) ($data['isDefault'] ?? $data['is_default'] ?? false),
            isEnabled: (bool) ($data['isEnabled'] ?? $data['is_enabled'] ?? true),
            isRtl: (bool) ($data['isRtl'] ?? $data['is_rtl'] ?? false),
            flag: isset($data['flag']) ? (string) $data['flag'] : null,
            icon: isset($data['icon']) ? (string) $data['icon'] : null,
            fallbackCode: self::optionalCode($data['fallbackCode'] ?? $data['fallback_code'] ?? null),
            region: isset($data['region']) ? (string) $data['region'] : null,
            order: (int) ($data['order'] ?? $data['sort_order'] ?? 0),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'locale' => $this->locale,
            'englishName' => $this->englishName,
            'nativeName' => $this->nativeName,
            'isDefault' => $this->isDefault,
            'isEnabled' => $this->isEnabled,
            'isRtl' => $this->isRtl,
            'flag' => $this->flag,
            'icon' => $this->icon,
            'fallbackCode' => $this->fallbackCode,
            'region' => $this->region,
            'order' => $this->order,
        ];
    }

    /**
     * Return a copy with the given scalar fields replaced.
     *
     * @param array<string, mixed> $changes
     */
    public function with(array $changes): self
    {
        return self::fromArray(array_merge($this->toArray(), $changes));
    }

    private static function optionalCode(mixed $code): ?string
    {
        return is_string($code) && $code !== '' ? strtolower($code) : null;
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }
}
