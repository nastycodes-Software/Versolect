<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Texts outside of posts and terms, such as the site title or widgets.
 */
final class StringsController extends Controller
{
    public function __construct(WordPressContextInterface $wp, private StringManager $strings)
    {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $manage = [$this, 'canManage'];
        $text = ['type' => 'string'];

        $this->route('/strings', 'GET', [$this, 'index'], $manage, [
            'search' => $text,
            'context' => $text,
            'lang' => $text,
            'status' => $text + ['enum' => StringManager::STATUSES],
            'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
            'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
        ]);
        $this->route('/strings/(?P<key>[a-f0-9]{32})', 'POST', [$this, 'update'], $manage, [
            'lang' => $text + ['required' => true],
            'value' => $text + ['required' => true],
        ]);
    }

    public function index(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $strings = $this->strings->find([
                'search' => $request['search'],
                'context' => $request['context'],
                'lang' => $request['lang'],
                'status' => $request['status'],
            ]);
            $size = (int) $request['per_page'];

            return [
                'items' => array_map(
                    static fn (array $string): array => ['translations' => (object) $string['translations']] + $string,
                    array_slice($strings, ((int) $request['page'] - 1) * $size, $size)
                ),
                'total' => count($strings),
                'contexts' => array_values(array_unique(array_column($this->strings->all(), 'context'))),
            ];
        });
    }

    public function update(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $string = $this->strings->save(
                (string) $request['key'],
                (string) $request['lang'],
                (string) $request['value']
            );

            return ['translations' => (object) $string['translations']] + $string;
        });
    }
}
