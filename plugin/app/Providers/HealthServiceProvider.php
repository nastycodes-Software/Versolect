<?php

declare(strict_types=1);

namespace Versolect\Providers;

use Versolect\Content\Health;
use Versolect\Core\Container\Container;
use Versolect\Core\Providers\ServiceProviderInterface;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Adds the check of the translations to Tools > Site Health.
 */
final class HealthServiceProvider implements ServiceProviderInterface
{
    private const TEST = 'versolect_translations';

    public function register(Container $container): void
    {
        $container->singleton(Health::class);
    }

    public function boot(Container $container): void
    {
        $container->get(WordPressContextInterface::class)->addFilter(
            'site_status_tests',
            static function (array $tests) use ($container): array {
                $tests['direct'][self::TEST] = [
                    'label' => __('Translations', 'versolect'),
                    'test' => static fn (): array => self::result($container->get(Health::class)->report()),
                ];

                return $tests;
            }
        );
    }

    /**
     * @param list<array{id: string, count: int, isSerious: bool, isRepairable: bool, items: list<array<string, mixed>>}> $report
     * @return array<string, mixed>
     */
    private static function result(array $report): array
    {
        $count = array_sum(array_column($report, 'count'));

        return [
            'label' => $count === 0
                ? __('Translations can be reached', 'versolect')
                : sprintf(
                    /* translators: %d: number of problems */
                    _n('%d problem with translations', '%d problems with translations', $count, 'versolect'),
                    $count
                ),
            'status' => $count === 0 ? 'good' : 'recommended',
            'badge' => ['label' => 'Versolect', 'color' => 'blue'],
            'description' => '<p>' . esc_html__(
                // phpcs:ignore Generic.Files.LineLength -- a translatable text must be one literal.
                'Versolect looks for addresses that are used twice, translations without an original, and languages that search engines do not understand.',
                'versolect'
            ) . '</p>',
            'actions' => $count === 0 ? '' : sprintf(
                '<p><a href="%s">%s</a></p>',
                esc_url(admin_url('admin.php?page=' . AdminUiServiceProvider::PAGE . '#/health')),
                esc_html__('Show the problems', 'versolect')
            ),
            'test' => self::TEST,
        ];
    }
}
