<?php

declare(strict_types=1);

namespace Versolect\Content;

/**
 * What the current user may do with posts and terms.
 */
final class Access
{
    public function canEdit(string $objectType, int $id): bool
    {
        return $id > 0 && current_user_can($objectType === 'term' ? 'edit_term' : 'edit_post', $id);
    }

    /**
     * Whether the user may create translations of an object.
     */
    public function canTranslate(string $objectType, int $id): bool
    {
        return $this->canEdit($objectType, $id)
            && $this->canCreateLike($objectType, $id)
            && !($objectType === 'post' && get_post_status($id) === 'trash');
    }

    /**
     * Whether the user may create another object of the same type.
     */
    public function canCreateLike(string $objectType, int $id): bool
    {
        if ($objectType === 'term') {
            $term = get_term($id);
            $taxonomy = $term instanceof \WP_Term ? get_taxonomy($term->taxonomy) : false;

            return $taxonomy !== false && current_user_can($taxonomy->cap->edit_terms);
        }

        $postType = get_post_type_object((string) get_post_type($id));

        return $postType !== null && current_user_can($postType->cap->create_posts);
    }
}
