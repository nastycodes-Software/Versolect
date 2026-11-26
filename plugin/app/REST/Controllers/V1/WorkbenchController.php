<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Domains\Exchange\Entities\Unit;
use Versolect\Domains\Exchange\Services\Importer;
use Versolect\Domains\Exchange\Services\Workbench;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The texts of one post or term next to their translation. The rights are
 * checked for the original and the translation.
 */
final class WorkbenchController extends Controller
{
    public function __construct(WordPressContextInterface $wp, private Workbench $workbench)
    {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $object = [
            'objectType' => ['type' => 'string', 'enum' => ['post', 'term'], 'default' => 'post'],
            'objectId' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
            'lang' => ['type' => 'string', 'required' => true],
        ];
        $permission = fn (WP_REST_Request $request): bool|WP_Error
            => $this->canEditObject((string) $request['objectType'], (int) $request['objectId']) ?: $this->forbidden();

        $this->route('/content/texts', 'GET', [$this, 'show'], $permission, $object);
        $this->route('/content/texts', 'POST', [$this, 'save'], $permission, $object + [
            'texts' => ['type' => 'object', 'required' => true, 'additionalProperties' => ['type' => 'string']],
            'status' => ['type' => 'string', 'enum' => Importer::STATUSES],
        ]);
    }

    public function show(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->describe($request));
    }

    public function save(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->workbench->save(
            (string) $request['objectType'],
            (int) $request['objectId'],
            (string) $request['lang'],
            array_map('strval', (array) $request['texts']),
            $request['status']
        ) + $this->describe($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(WP_REST_Request $request): array
    {
        $type = (string) $request['objectType'];
        ['item' => $item, 'units' => $units] = $this->workbench->open(
            $type,
            (int) $request['objectId'],
            (string) $request['lang']
        );
        $edit = static fn (int $id): string
            => (string) ($type === 'term' ? get_edit_term_link($id) : get_edit_post_link($id, 'raw'));

        return [
            'objectType' => $type,
            'objectId' => $item->id,
            'title' => html_entity_decode($item->title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'sourceLang' => $item->sourceLang,
            'targetLang' => $item->targetLang,
            'targetId' => $item->targetId,
            'status' => $type === 'post' && $item->targetId !== null ? (string) get_post_status($item->targetId) : '',
            'canPublish' => $type === 'post' && $this->wp->currentUserCan('publish_post', $item->targetId ?? $item->id),
            'isMirror' => $item->isMirror,
            'sourceEditUrl' => $edit($item->id),
            'targetEditUrl' => $item->targetId === null ? '' : $edit($item->targetId),
            'targetUrl' => $item->targetId === null ? '' : self::link($type, $item->targetId),
            'units' => array_map(static fn (Unit $unit): array => [
                'id' => $unit->id,
                'field' => $unit->note,
                'source' => $unit->source,
                'target' => $unit->target,
                'state' => $unit->state,
                'codes' => array_map(
                    static fn (int $id, array $code): array => ['id' => $id, 'name' => $code['name']],
                    array_keys($unit->codes),
                    $unit->codes
                ),
            ], $units),
        ];
    }

    /**
     * Drafts open as a preview.
     */
    private static function link(string $type, int $id): string
    {
        $link = $type === 'term'
            ? get_term_link($id)
            : (get_post_status($id) === 'publish' ? get_permalink($id) : get_preview_post_link($id));

        return is_string($link) ? $link : '';
    }
}
