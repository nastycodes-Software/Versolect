<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Domains\Settings\Entities\Settings;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class SettingsController extends Controller
{
    public function __construct(
        WordPressContextInterface $wp,
        private SettingsManager $settings
    ) {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $this->route('/settings', 'GET', [$this, 'show'], [$this, 'canManage']);
        $this->route('/settings', 'PATCH', [$this, 'update'], [$this, 'canManage'], Settings::schema());
    }

    public function show(): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->settings->get()->toArray());
    }

    public function update(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(
            fn (): array => $this->settings->update($this->input($request, array_keys(Settings::schema())))->toArray()
        );
    }
}
