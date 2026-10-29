<?php

declare(strict_types=1);

namespace Versolect\Domains\Settings\Services;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Settings\Entities\Settings;
use Versolect\Domains\Settings\Repositories\SettingsRepositoryInterface;

final class SettingsManager
{
    /** @var array{post: list<string>, term: list<string>} */
    private array $required = ['post' => [], 'term' => []];

    public function __construct(private SettingsRepositoryInterface $repository)
    {
    }

    /**
     * The stored settings, together with the types plugins and themes require.
     */
    public function get(): Settings
    {
        $settings = $this->repository->load();
        $types = array_diff($this->required['post'], $settings->enabledPostTypes);
        $taxonomies = array_diff($this->required['term'], $settings->enabledTaxonomies);

        return $types === [] && $taxonomies === [] ? $settings : $settings->with([
            'enabledPostTypes' => [...$settings->enabledPostTypes, ...$types],
            'enabledTaxonomies' => [...$settings->enabledTaxonomies, ...$taxonomies],
        ]);
    }

    /**
     * Types that are always translatable, because their plugin or theme says so.
     *
     * @param 'post'|'term' $objectType
     * @param list<string>  $names
     */
    public function require(string $objectType, array $names): void
    {
        $this->required[$objectType] = array_values(array_unique([...$this->required[$objectType], ...$names]));
    }

    /**
     * @param 'post'|'term' $objectType
     */
    public function isRequired(string $objectType, string $name): bool
    {
        return in_array($name, $this->required[$objectType], true);
    }

    /**
     * @param array<string, mixed> $changes
     */
    public function update(array $changes): Settings
    {
        if (isset($changes['urlMode']) && !in_array($changes['urlMode'], Settings::URL_MODES, true)) {
            DomainException::raise(__('Unknown URL mode.', 'versolect'));
        }

        $updated = $this->repository->load()->with($changes);
        $this->repository->save($updated);

        return $updated;
    }
}
