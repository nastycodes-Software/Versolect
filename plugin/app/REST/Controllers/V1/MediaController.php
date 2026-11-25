<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Media\Contracts\MediaManagerInterface;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST access to per-language media metadata (alt, title, caption, description).
 */
final class MediaController extends Controller
{
    public function __construct(
        WordPressContextInterface $wp,
        private MediaManagerInterface $media,
        private LanguageManager $languages
    ) {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $lang = ['lang' => [
            'type' => 'string',
            'required' => true,
            'validate_callback' => fn (mixed $value): bool => is_string($value)
                && $this->languages->findByCode($value) !== null,
        ]];
        $plain = ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'];
        $rich = ['type' => 'string', 'sanitize_callback' => 'wp_kses_post'];
        $permission = [$this, 'canEditAttachment'];
        $path = '/media/(?P<id>\d+)/translations';

        $this->route($path, 'GET', [$this, 'show'], $permission, $lang);
        $this->route($path, 'POST', [$this, 'update'], $permission, $lang + [
            'alt' => $plain,
            'title' => $plain,
            'caption' => $rich,
            'description' => $rich,
        ]);
    }

    public function canEditAttachment(WP_REST_Request $request): bool|WP_Error
    {
        $id = (int) $request['id'];

        return (get_post_type($id) === 'attachment' && $this->canEditObject('post', $id)) ?: $this->forbidden();
    }

    public function show(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->media->all((int) $request['id'], (string) $request['lang']));
    }

    public function update(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $id = (int) $request['id'];
            $lang = (string) $request['lang'];
            $this->media->save($id, $lang, $this->input($request, ['alt', 'title', 'caption', 'description']));

            return $this->media->all($id, $lang);
        });
    }
}
