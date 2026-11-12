<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;

/**
 * Home pages of the other languages. WordPress lists only the default one.
 */
final class HomePagesSitemap extends \WP_Sitemaps_Provider
{
    public function __construct(private Router $router, private LanguageManager $languages)
    {
        $this->name = 'languages';
        $this->object_type = 'languages';
    }

    /**
     * @param int    $pageNumber
     * @param string $objectSubtype
     * @return list<array{loc: string}>
     */
    public function get_url_list($pageNumber, $objectSubtype = ''): array // phpcs:ignore PSR1.Methods.CamelCapsMethodName
    {
        return array_values(array_map(
            fn (Language $language): array => ['loc' => $this->router->home($language->code)],
            array_filter($this->languages->enabled(), static fn (Language $l): bool => !$l->isDefault)
        ));
    }

    /**
     * @param string $objectSubtype
     */
    public function get_max_num_pages($objectSubtype = ''): int // phpcs:ignore PSR1.Methods.CamelCapsMethodName
    {
        return count($this->languages->enabled()) > 1 ? 1 : 0;
    }
}
