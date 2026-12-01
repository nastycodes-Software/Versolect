<?php

/**
 * Stand-in for the parts of ACF that Versolect calls.
 */

declare(strict_types=1);

/** @return array<string, mixed>|false */
function acf_get_field(string $key): array|false
{
    return $GLOBALS['vl_test_acf'][$key] ?? false;
}

/** @return array<string, array<string, mixed>> */
function acf_get_options_pages(): array
{
    return ['theme' => ['post_id' => 'options']];
}
