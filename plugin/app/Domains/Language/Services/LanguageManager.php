<?php

declare(strict_types=1);

namespace Versolect\Domains\Language\Services;

use Versolect\Core\Events\EventDispatcherInterface;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Events\DefaultLanguageChanged;
use Versolect\Domains\Language\Events\LanguageCreated;
use Versolect\Domains\Language\Events\LanguageDeleted;
use Versolect\Domains\Language\Events\LanguageUpdated;
use Versolect\Domains\Language\Repositories\LanguageRepositoryInterface;
use Versolect\Infrastructure\Cache\CacheInterface;

/**
 * Application-agnostic language orchestration. Validates invariants
 * (unique codes, exactly one default language), persists through the
 * repository and emits domain events.
 */
final class LanguageManager
{
    public function __construct(
        private LanguageRepositoryInterface $repository,
        private EventDispatcherInterface $dispatcher,
        private CacheInterface $cache
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): Language
    {
        $code = strtolower((string) ($data['code'] ?? ''));

        if ($code === '') {
            DomainException::raise(__('A language code is required.', 'versolect'));
        }

        if ($this->repository->findByCode($code) !== null) {
            DomainException::raise(/* translators: %s: language code */ __('Language "%s" already exists.', 'versolect'), $code);
        }

        $previous = $this->repository->default()?->code;
        $data['isDefault'] = !empty($data['isDefault']) || $this->repository->count() === 0;

        $language = Language::fromArray(array_merge($data, ['code' => $code, 'id' => 0]));
        $this->assertFallback($language);

        if ($language->isDefault) {
            $this->clearDefault();
        }

        $saved = $this->repository->save($language);

        $this->cache->delete('languages.all');
        $this->dispatcher->dispatch(new LanguageCreated($saved));

        if ($saved->isDefault) {
            $this->dispatcher->dispatch(new DefaultLanguageChanged($saved->code, $previous));
        }

        return $saved;
    }

    /**
     * @param array<string, mixed> $changes
     */
    public function update(int $id, array $changes): Language
    {
        $existing = $this->repository->find($id);

        if ($existing === null) {
            DomainException::raise(/* translators: %d: ID of the language */ __('Language #%d not found.', 'versolect'), $id);
        }

        // Content, URLs and translations refer to the code.
        if (isset($changes['code']) && strtolower((string) $changes['code']) !== $existing->code) {
            DomainException::raise(__('The code of a language cannot be changed.', 'versolect'));
        }

        $previous = $this->repository->default()?->code;
        $updated = $existing->with(array_merge($changes, ['id' => $id, 'code' => $existing->code]));
        $this->assertFallback($updated);

        if ($existing->isDefault && !$updated->isDefault) {
            DomainException::raise(__('A default language must always exist.', 'versolect'));
        }

        if ($updated->isDefault && !$updated->isEnabled) {
            DomainException::raise(__('The default language cannot be disabled.', 'versolect'));
        }

        if ($updated->isDefault) {
            $this->clearDefault();
        }

        $saved = $this->repository->save($updated);

        $this->cache->delete('languages.all');
        $this->dispatcher->dispatch(new LanguageUpdated($saved, $existing));

        if ($saved->isDefault && !$existing->isDefault) {
            $this->dispatcher->dispatch(new DefaultLanguageChanged($saved->code, $previous));
        }

        return $saved;
    }

    public function delete(int $id): bool
    {
        $language = $this->repository->find($id);

        if ($language === null) {
            return false;
        }

        if ($language->isDefault) {
            DomainException::raise(__('The default language cannot be deleted.', 'versolect'));
        }

        $result = $this->repository->delete($id);

        if ($result) {
            $this->cache->delete('languages.all');
            $this->dispatcher->dispatch(new LanguageDeleted($id, $language->code));
        }

        return $result;
    }

    public function setDefault(string $code): Language
    {
        $language = $this->get($code);

        $previous = $this->repository->default()?->code;

        $this->clearDefault();
        $updated = $this->repository->save($language->with(['isDefault' => true, 'isEnabled' => true]));

        $this->cache->delete('languages.all');
        $this->dispatcher->dispatch(new DefaultLanguageChanged($updated->code, $previous));

        return $updated;
    }

    /**
     * @param array<string, int> $order Map of language code => sort position.
     */
    public function reorder(array $order): void
    {
        foreach ($order as $code => $position) {
            $language = $this->repository->findByCode((string) $code);
            if ($language !== null) {
                $this->repository->save($language->with(['order' => (int) $position]));
            }
        }

        $this->cache->delete('languages.all');
    }

    /**
     * @return list<Language>
     */
    public function all(): array
    {
        return $this->cache->remember('languages.all', fn () => $this->repository->all());
    }

    /**
     * @return list<Language>
     */
    public function enabled(): array
    {
        return array_values(array_filter($this->all(), static fn (Language $l) => $l->isEnabled));
    }

    public function default(): ?Language
    {
        foreach ($this->all() as $language) {
            if ($language->isDefault) {
                return $language;
            }
        }

        return null;
    }

    public function get(string $code): Language
    {
        return $this->findByCode($code)
            ?? DomainException::raise(/* translators: %s: language code */ __('Language "%s" is not configured.', 'versolect'), $code);
    }

    public function findByCode(string $code): ?Language
    {
        $code = strtolower($code);

        foreach ($this->all() as $language) {
            if ($language->code === $code) {
                return $language;
            }
        }

        return null;
    }

    private function assertFallback(Language $language): void
    {
        $fallback = $language->fallbackCode;

        if ($fallback === null) {
            return;
        }

        if ($fallback === $language->code || $this->repository->findByCode($fallback) === null) {
            DomainException::raise(
                /* translators: %s: language code */
                __('"%s" cannot be used as fallback language.', 'versolect'),
                $fallback
            );
        }
    }

    private function clearDefault(): void
    {
        foreach ($this->repository->all() as $language) {
            if ($language->isDefault) {
                $this->repository->save($language->with(['isDefault' => false]));
            }
        }
    }
}
