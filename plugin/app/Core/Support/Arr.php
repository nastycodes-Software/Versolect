<?php

declare(strict_types=1);

namespace Versolect\Core\Support;

final class Arr
{
    /**
     * Get a value from a nested array using "dot" notation.
     *
     * @param array<array-key, mixed> $array
     */
    public static function get(array $array, string $key, mixed $default = null): mixed
    {
        if ($key === '') {
            return $array;
        }

        foreach (explode('.', $key) as $segment) {
            if (!is_array($array) || !array_key_exists($segment, $array)) {
                return $default;
            }
            $array = $array[$segment];
        }

        return $array;
    }

    /**
     * Set a nested array value using "dot" notation.
     *
     * @param array<string, mixed> $array
     * @return array<string, mixed>
     */
    public static function set(array &$array, string $key, mixed $value): array
    {
        $segments = explode('.', $key);
        $current = &$array;

        foreach ($segments as $segment) {
            if (!isset($current[$segment]) || !is_array($current[$segment])) {
                $current[$segment] = [];
            }
            $current = &$current[$segment];
        }

        $current = $value;

        return $array;
    }

    /**
     * @param iterable<mixed> $items
     * @return array<int, mixed>
     */
    public static function collect(iterable $items): array
    {
        return is_array($items) ? $items : iterator_to_array($items);
    }

    /**
     * @param array<array-key, mixed> $array
     * @param list<array-key>         $keys
     * @return array<array-key, mixed>
     */
    public static function only(array $array, array $keys): array
    {
        return array_intersect_key($array, array_flip($keys));
    }

    /**
     * @param array<array-key, mixed> $array
     * @param list<array-key>         $keys
     * @return array<array-key, mixed>
     */
    public static function except(array $array, array $keys): array
    {
        return array_diff_key($array, array_flip($keys));
    }
}
