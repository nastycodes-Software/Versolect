<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Content\Health;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Problems that stop visitors or search engines from reaching a translation.
 */
final class HealthController extends Controller
{
    public function __construct(WordPressContextInterface $wp, private Health $health)
    {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $this->route('/health', 'GET', [$this, 'show'], [$this, 'canManage']);
        $this->route('/health/repair', 'POST', [$this, 'repair'], [$this, 'canManage'], [
            'id' => ['type' => 'string', 'required' => true],
        ]);
    }

    public function show(): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->describe());
    }

    public function repair(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => [
            'repaired' => $this->health->repair((string) $request['id']),
            'problems' => $this->describe(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function describe(): array
    {
        return array_map(static fn (array $problem): array => [
            'items' => array_map(static fn (array $item): array => $item + [
                'editUrl' => (string) match ($item['objectType']) {
                    'post' => get_edit_post_link($item['objectId'], 'raw'),
                    'term' => get_edit_term_link($item['objectId']),
                    default => '',
                },
            ], $problem['items']),
        ] + $problem, $this->health->report());
    }
}
