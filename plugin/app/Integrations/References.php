<?php

declare(strict_types=1);

namespace Versolect\Integrations;

use Versolect\Content\BlockReferences;
use Versolect\Content\ContentReferences;

/**
 * Replaces ids and links in the data of other plugins by those of translations.
 * What has no published translation stays as it is.
 */
final class References
{
    public function __construct(private BlockReferences $blocks, private ContentReferences $content)
    {
    }

    /**
     * @param 'post'|'term' $type
     * @param mixed         $value One id or a list of them, as numbers or strings.
     */
    public function ids(string $type, mixed $value, string $language): mixed
    {
        $ids = array_values(array_filter((array) $value, 'is_numeric'));

        if ($ids === []) {
            return $value;
        }

        $list = array_map('intval', $ids);
        $translations = $this->blocks->find(
            $type === 'post' ? ['post' => $list, 'term' => []] : ['post' => [], 'term' => $list],
            $language
        )[$type];
        $map = static function (mixed $id) use ($translations): mixed {
            $new = is_numeric($id) ? $translations[(int) $id] ?? null : null;

            // Plugins compare them with the type they stored.
            return $new === null ? $id : (is_string($id) ? (string) $new : $new);
        };

        return is_array($value) ? array_map($map, $value) : $map($value);
    }

    public function link(string $url, string $language): string
    {
        return $url === '' ? '' : $this->content->link($url, $language);
    }

    public function html(string $html, string $language): string
    {
        return $this->content->translate($html, $language);
    }
}
