<?php

/**
 * Stand-in for the parts of Yoast SEO that Versolect calls, for tests and for
 * PHPStan. Signatures follow Yoast SEO 29.1.
 */

declare(strict_types=1);

class WPSEO_Taxonomy_Meta
{
    /**
     * As in Yoast SEO, fields that are not given are lost.
     *
     * @param int|string           $term_id
     * @param string               $taxonomy
     * @param array<string, mixed> $meta_values
     */
    public static function set_values($term_id, $taxonomy, array $meta_values): void
    {
        $all = get_option('wpseo_taxonomy_meta', []);
        $all[$taxonomy][$term_id] = array_filter($meta_values, static fn (mixed $value): bool => $value !== '');
        update_option('wpseo_taxonomy_meta', $all);
    }
}

class YoastIndexableHelper
{
    public int $resets = 0;

    public function reset_permalink_indexables(): void
    {
        $this->resets++;
    }
}

class YoastHelpers
{
    public ?YoastIndexableHelper $indexable = null;
}

class YoastMain
{
    public YoastHelpers $helpers;

    public function __construct()
    {
        $this->helpers = new YoastHelpers();
        $this->helpers->indexable = new YoastIndexableHelper();
    }
}

function YoastSEO(): YoastMain
{
    static $main = null;

    return $main ??= new YoastMain();
}
