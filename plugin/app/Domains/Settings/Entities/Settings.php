<?php

declare(strict_types=1);

namespace Versolect\Domains\Settings\Entities;

/**
 * Typed settings aggregate for the platform.
 *
 * Acts as a value object; use {@see self::with()} to derive modified copies.
 */
final class Settings
{
    public const URL_MODES = ['prefix', 'subdomain', 'domain', 'query'];
    /** What can be kept identical in all translations. */
    public const SYNC_FIELDS = [
        'taxonomies', 'meta', 'thumbnail', 'template', 'format', 'sticky',
        'author', 'date', 'parent', 'order', 'comments',
    ];
    /** One or more path segments, in any script. */
    public const SLUG_PATTERN = '^[\\p{L}\\p{M}\\p{N}_-]+(/[\\p{L}\\p{M}\\p{N}_-]+)*$';
    private const PROVIDER = '/^[a-z0-9_-]{1,64}$/D';
    private const SLUG_KEY = '/^((post|archive|term):[a-z0-9_-]{1,32}|author|search)$/D';

    /**
     * @param bool                  $copyContent     New translations start with the original's text.
     * @param list<string>          $sync            Subset of SYNC_FIELDS.
     * @param array<string, string> $domainMap       Language code => host, used by the
     *                                                "subdomain" and "domain" URL modes.
     * @param list<string>          $enabledPostTypes  Translatable post types.
     * @param list<string>          $enabledTaxonomies Translatable taxonomies.
     * @param array<string, array<string, string>> $slugs First part of the URLs of a type per language, e.g.
     *                                                "post:product" => ["de" => "produkt"]. Other keys are
     *                                                "archive:<post type>", "term:<taxonomy>", "author" and
     *                                                "search".
     * @param bool                  $aiTranslation    Whether texts may be sent to a language model.
     * @param string                $aiProvider       Id of its provider in WordPress. Empty: WordPress decides.
     */
    public function __construct(
        public readonly string $urlMode = 'prefix',
        public readonly bool $hideDefaultPrefix = true,
        public readonly bool $detectBrowserLanguage = false,
        public readonly bool $copyContent = true,
        public readonly array $sync = ['taxonomies', 'thumbnail'],
        public readonly array $domainMap = [],
        public readonly array $enabledPostTypes = ['post', 'page'],
        public readonly array $enabledTaxonomies = ['category', 'post_tag'],
        public readonly array $slugs = [],
        public readonly bool $aiTranslation = false,
        public readonly string $aiProvider = ''
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            urlMode: in_array($data['urlMode'] ?? null, self::URL_MODES, true) ? $data['urlMode'] : 'prefix',
            hideDefaultPrefix: (bool) ($data['hideDefaultPrefix'] ?? true),
            detectBrowserLanguage: (bool) ($data['detectBrowserLanguage'] ?? false),
            copyContent: (bool) ($data['copyContent'] ?? true),
            sync: is_array($data['sync'] ?? null)
                ? array_values(array_intersect(self::SYNC_FIELDS, $data['sync']))
                : ['taxonomies', 'thumbnail'],
            domainMap: self::normalizeDomainMap($data['domainMap'] ?? []),
            enabledPostTypes: self::normalizeSlugs($data['enabledPostTypes'] ?? null, ['post', 'page']),
            enabledTaxonomies: self::normalizeSlugs($data['enabledTaxonomies'] ?? null, ['category', 'post_tag']),
            slugs: self::normalizeUrlSlugs($data['slugs'] ?? []),
            aiTranslation: (bool) ($data['aiTranslation'] ?? false),
            aiProvider: is_string($data['aiProvider'] ?? null) && preg_match(self::PROVIDER, $data['aiProvider']) === 1
                ? $data['aiProvider']
                : '',
        );
    }

    /**
     * @return array<string, string>
     */
    private static function normalizeDomainMap(mixed $value): array
    {
        $map = [];

        foreach (is_array($value) ? $value : [] as $code => $host) {
            // Accept a pasted URL, store the bare host with an optional port.
            $host = is_string($host) ? strtolower(trim($host)) : '';
            $host = preg_replace('#^https?://|/.*$#', '', $host) ?? '';

            if (is_string($code) && preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?$/D', $host) === 1) {
                $map[strtolower($code)] = $host;
            }
        }

        return $map;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function normalizeUrlSlugs(mixed $value): array
    {
        $slugs = [];

        foreach (is_array($value) ? $value : [] as $key => $translations) {
            if (!is_string($key) || !is_array($translations) || preg_match(self::SLUG_KEY, $key) !== 1) {
                continue;
            }

            foreach ($translations as $code => $slug) {
                $slug = is_string($slug) ? mb_strtolower(trim($slug, "/ \t\n\r")) : '';

                if (is_string($code) && preg_match('~' . self::SLUG_PATTERN . '~Du', $slug) === 1) {
                    $slugs[$key][strtolower($code)] = $slug;
                }
            }
        }

        return $slugs;
    }

    /**
     * @param list<string> $default
     * @return list<string>
     */
    private static function normalizeSlugs(mixed $value, array $default): array
    {
        if (!is_array($value)) {
            return $default;
        }

        return array_values(array_unique(array_filter(
            $value,
            // Media files are shared by all languages; only their texts differ.
            static fn (mixed $slug): bool => is_string($slug)
                && $slug !== 'attachment'
                && preg_match('/^[a-z0-9_-]{1,32}$/D', $slug) === 1
        )));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'urlMode' => $this->urlMode,
            'hideDefaultPrefix' => $this->hideDefaultPrefix,
            'detectBrowserLanguage' => $this->detectBrowserLanguage,
            'copyContent' => $this->copyContent,
            'sync' => $this->sync,
            'domainMap' => $this->domainMap,
            'enabledPostTypes' => $this->enabledPostTypes,
            'enabledTaxonomies' => $this->enabledTaxonomies,
            'slugs' => $this->slugs,
            'aiTranslation' => $this->aiTranslation,
            'aiProvider' => $this->aiProvider,
        ];
    }

    /**
     * @param array<string, mixed> $changes
     */
    public function with(array $changes): self
    {
        return self::fromArray(array_merge($this->toArray(), $changes));
    }

    /**
     * JSON schema of every setting.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schema(): array
    {
        $bool = ['type' => 'boolean'];
        $slugs = ['type' => 'array', 'items' => ['type' => 'string', 'pattern' => '^[a-z0-9_-]{1,32}$']];

        return [
            'urlMode' => ['type' => 'string', 'enum' => self::URL_MODES],
            'hideDefaultPrefix' => $bool,
            'detectBrowserLanguage' => $bool,
            'copyContent' => $bool,
            'sync' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::SYNC_FIELDS]],
            'domainMap' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
            'enabledPostTypes' => $slugs,
            'enabledTaxonomies' => $slugs,
            'slugs' => ['type' => 'object', 'additionalProperties' => [
                'type' => 'object',
                'additionalProperties' => ['type' => 'string', 'pattern' => self::SLUG_PATTERN],
            ]],
            'aiTranslation' => $bool,
            'aiProvider' => ['type' => 'string', 'pattern' => '^[a-z0-9_-]{0,64}$'],
        ];
    }
}
