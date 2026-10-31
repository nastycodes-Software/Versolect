<?php

declare(strict_types=1);

namespace Versolect\Tests\Unit;

use Versolect\Core\Events\EventDispatcher;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Repositories\LanguageRepositoryInterface;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Infrastructure\Cache\CacheInterface;
use PHPUnit\Framework\TestCase;

/**
 * In-memory fake of the language repository used to unit test the manager
 * without a database.
 */
final class FakeLanguageRepository implements LanguageRepositoryInterface
{
    private array $store = [];
    private int $nextId = 1;

    public function save(Language $language): Language
    {
        if ($language->id > 0) {
            $this->store[$language->id] = $language;

            return $language;
        }

        $saved = $language->with(['id' => $this->nextId++]);
        $this->store[$saved->id] = $saved;

        return $saved;
    }

    public function delete(int $id): bool
    {
        if (!isset($this->store[$id])) {
            return false;
        }
        unset($this->store[$id]);

        return true;
    }

    public function find(int $id): ?Language
    {
        return $this->store[$id] ?? null;
    }

    public function findByCode(string $code): ?Language
    {
        foreach ($this->store as $language) {
            if ($language->code === strtolower($code)) {
                return $language;
            }
        }

        return null;
    }

    public function all(): array
    {
        return array_values($this->store);
    }

    public function enabled(): array
    {
        return array_values(array_filter($this->store, static fn (Language $l) => $l->isEnabled));
    }

    public function default(): ?Language
    {
        foreach ($this->store as $language) {
            if ($language->isDefault) {
                return $language;
            }
        }

        return null;
    }

    public function count(): int
    {
        return count($this->store);
    }
}

final class FakeCache implements CacheInterface
{
    private array $items = [];

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->items[$key] ?? $default;
    }

    public function set(string $key, mixed $value, int $ttl = 0): bool
    {
        $this->items[$key] = $value;

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->items[$key]);

        return true;
    }

    public function remember(string $key, callable $computation, int $ttl = 0): mixed
    {
        if (isset($this->items[$key])) {
            return $this->items[$key];
        }

        return $this->items[$key] = $computation();
    }

    public function flush(): bool
    {
        $this->items = [];

        return true;
    }
}

final class LanguageManagerTest extends TestCase
{
    private FakeLanguageRepository $repository;
    private LanguageManager $manager;

    protected function setUp(): void
    {
        $this->repository = new FakeLanguageRepository();
        $this->manager = new LanguageManager(
            $this->repository,
            new EventDispatcher(),
            new FakeCache()
        );
    }

    public function test_first_language_becomes_default(): void
    {
        $language = $this->manager->create([
            'code' => 'en',
            'locale' => 'en_US',
            'nativeName' => 'English',
        ]);

        $this->assertTrue($language->isDefault);
        $this->assertSame('en', $this->manager->default()?->code);
    }

    public function test_duplicate_code_is_rejected(): void
    {
        $this->manager->create(['code' => 'en', 'locale' => 'en_US', 'nativeName' => 'English']);

        $this->expectException(DomainException::class);
        $this->manager->create(['code' => 'en', 'locale' => 'en_US', 'nativeName' => 'English']);
    }

    public function test_set_default_moves_flag(): void
    {
        $this->manager->create(['code' => 'en', 'locale' => 'en_US', 'nativeName' => 'English']);
        $this->manager->create(['code' => 'de', 'locale' => 'de_DE', 'nativeName' => 'Deutsch']);

        $this->manager->setDefault('de');

        $this->assertTrue($this->manager->findByCode('de')?->isDefault);
        $this->assertFalse($this->manager->findByCode('en')?->isDefault);
    }

    public function test_default_language_cannot_be_deleted(): void
    {
        $this->manager->create(['code' => 'en', 'locale' => 'en_US', 'nativeName' => 'English']);

        $this->expectException(DomainException::class);
        $this->manager->delete($this->manager->default()->id);
    }

    public function test_unsetting_default_is_rejected(): void
    {
        $this->manager->create(['code' => 'en', 'locale' => 'en_US', 'nativeName' => 'English']);

        $this->expectException(DomainException::class);
        $this->manager->update($this->manager->default()->id, ['isDefault' => false]);
    }
}
