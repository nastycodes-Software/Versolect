<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Content\BulkTranslate;
use Versolect\Content\ContentReferences;
use Versolect\Content\LiveSync;
use Versolect\Content\NewContentScreens;
use Versolect\Content\RestFields;
use Versolect\Content\SharedSlugs;
use Versolect\Core\Container\Container;
use Versolect\Core\Events\EventDispatcherInterface;
use Versolect\Core\Events\EventInterface;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Domains\Translation\Contracts\ContentAdapterInterface;
use Versolect\Domains\Translation\Contracts\ContentReferencesInterface;
use Versolect\Domains\Translation\Services\ContentSync;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Domains\Translation\Services\NewContentLanguage;
use Versolect\Infrastructure\WordPress\LanguageSql;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\Infrastructure\WordPress\WpContentAdapter;
use Versolect\Domains\Language\Events\LanguageDeleted;
use Versolect\Domains\Language\Services\LanguageManager;

/**
 * Wires the content <-> translation coupling and registers the WordPress
 * hooks that automatically make every saved post/term translatable.
 */
final class ContentServiceProvider implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->singleton(LanguageSql::class);
        $container->singleton(SharedSlugs::class);
        $container->singleton(ContentAdapterInterface::class, WpContentAdapter::class);

        $container->singleton(ContentReferencesInterface::class, ContentReferences::class);

        $services = [
            NewContentLanguage::class,
            ContentSync::class,
            ContentTranslationService::class,
            LiveSync::class,
            BulkTranslate::class,
            RestFields::class,
            NewContentScreens::class,
        ];

        foreach ($services as $class) {
            $container->singleton($class);
        }
    }

    public function boot(Container $container): void
    {
        /** @var WordPressContextInterface $wp */
        $wp = $container->get(WordPressContextInterface::class);
        /** @var ContentTranslationService $service */
        $service = $container->get(ContentTranslationService::class);
        /** @var LanguageManager $languages */
        $languages = $container->get(LanguageManager::class);

        $container->get(SharedSlugs::class)->register($wp);
        $container->get(LiveSync::class)->register($wp);
        $container->get(BulkTranslate::class)->register($wp);
        $container->get(RestFields::class)->register($wp);
        $container->get(NewContentScreens::class)->register($wp);

        $register = static function (string $type, int $id) use ($service, $languages): void {
            if (
                !ContentTranslationService::hooksSuppressed()
                && $languages->default() !== null
                && $service->isTranslatable($type, $id)
            ) {
                $service->ensureGroup($type, $id);
            }
        };

        $wp->addAction('save_post', static function (int $postId, \WP_Post $post) use ($register): void {
            if ($post->post_status !== 'auto-draft' && wp_is_post_revision($postId) === false) {
                $register('post', $postId);
            }
        }, 10, 2);

        foreach (['created_term', 'edited_term'] as $hook) {
            $wp->addAction($hook, static function (int $termId) use ($register): void {
                $register('term', $termId);
            });
        }

        $wp->addAction('deleted_post', static function (int $postId) use ($service): void {
            $service->forget('post', $postId);
        });
        $wp->addAction('delete_term', static function (int $termId) use ($service): void {
            $service->forget('term', $termId);
        });

        $container->get(EventDispatcherInterface::class)->listen(
            'language.deleted',
            static function (EventInterface $event) use ($service): void {
                if ($event instanceof LanguageDeleted) {
                    $service->forgetLanguage($event->code);
                }
            }
        );
    }
}
