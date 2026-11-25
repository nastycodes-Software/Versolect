<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Content\Access;
use Versolect\Content\ContentList;
use Versolect\Content\Coverage;
use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Jobs\Handlers\ResyncHandler;
use Versolect\Domains\Jobs\Handlers\TranslateHandler;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Translations of posts and terms. Every route checks access to each object
 * it touches.
 */
final class ContentController extends Controller
{
    private const MAX_BULK = 100;

    public function __construct(
        WordPressContextInterface $wp,
        private ContentTranslationService $content,
        private Coverage $coverage,
        private Access $access,
        private TranslationRepositoryInterface $repository,
        private Scheduler $scheduler,
        private ContentList $list
    ) {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $type = ['objectType' => ['type' => 'string', 'enum' => ['post', 'term'], 'default' => 'post']];
        $id = ['type' => 'integer', 'minimum' => 1, 'required' => true];
        $lang = ['type' => 'string', 'required' => true];
        $object = $type + ['objectId' => $id];
        $pair = $type + ['sourceId' => $id, 'targetId' => $id];
        $one = $this->requires('objectId');
        $both = $this->requires('sourceId', 'targetId');

        $optional = ['type' => 'string'];
        $this->route('/content', 'GET', [$this, 'index'], [$this, 'canEdit'], $type + [
            'subtype' => $optional,
            'lang' => $optional,
            'missing' => $optional,
            'drafts' => $optional,
            'outdated' => $optional,
            'originals' => ['type' => 'boolean', 'default' => false],
            'search' => $optional,
            'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
            'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
        ]);
        $this->route('/content/translations', 'GET', [$this, 'translations'], $one, $object);
        $this->route('/content/translate', 'POST', [$this, 'translate'], $one, $object + [
            'targetLang' => $lang,
            'copyContent' => ['type' => 'boolean'],
        ]);
        $this->route('/content/language', 'POST', [$this, 'language'], $one, $object + ['languageCode' => $lang]);
        $this->route('/content/link', 'POST', [$this, 'link'], $both, $pair + ['targetLang' => $lang]);
        $this->route('/content/link', 'DELETE', [$this, 'unlink'], $one, $object);
        $this->route('/content/mirror', 'POST', [$this, 'mirror'], $one, [
            'objectId' => $id,
            'mirror' => ['type' => 'boolean', 'required' => true],
        ]);
        $this->route('/content/sync', 'POST', [$this, 'sync'], $both, $pair);
        $this->route('/content/resync', 'POST', [$this, 'resync'], $one, $object);
        $this->route('/content/bulk-translate', 'POST', [$this, 'bulkTranslate'], [$this, 'canEdit'], $type + [
            'objectIds' => [
                'type' => 'array',
                'items' => ['type' => 'integer', 'minimum' => 1],
                'maxItems' => self::MAX_BULK,
                'required' => true,
            ],
            'targetLangs' => ['type' => 'array', 'items' => ['type' => 'string'], 'required' => true],
            'copyContent' => ['type' => 'boolean'],
            'background' => ['type' => 'boolean', 'default' => false],
        ]);
        $this->route('/content/resync-all', 'POST', [$this, 'resyncAll'], [$this, 'canManage']);
        $this->route('/content/statistics', 'GET', [$this, 'statistics'], [$this, 'canEdit']);
    }

    /**
     * Posts or terms with their translations, as far as the user may edit them.
     */
    public function index(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $type = (string) $request['objectType'];

        return $this->respond(function () use ($request, $type): array {
            $result = $this->list->find(
                $type,
                $this->input($request, ['subtype', 'lang', 'missing', 'drafts', 'outdated', 'originals', 'search']),
                (int) $request['page'],
                (int) $request['per_page'],
                true
            );

            return ['total' => $result['total'], 'items' => array_map(
                fn (array $item): array => $item + ['editUrl' => $this->editUrl($type, $item['objectId'])],
                $result['items']
            )];
        });
    }

    public function translations(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $type = (string) $request['objectType'];

        return $this->respond(fn (): object => (object) array_map(
            fn (array $member): array => $member + ['editUrl' => $this->editUrl($type, $member['objectId'])],
            $this->content->getTranslations($type, (int) $request['objectId'])
        ));
    }

    public function translate(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $type = (string) $request['objectType'];
        $id = (int) $request['objectId'];

        if (!$this->access->canCreateLike($type, $id)) {
            return $this->forbidden();
        }

        return $this->respond(fn (): array => $this->created(
            $type,
            $this->content->createTranslation($type, $id, (string) $request['targetLang'], $request['copyContent'])
        ), 201);
    }

    public function language(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $this->content->setLanguage(
                (string) $request['objectType'],
                (int) $request['objectId'],
                (string) $request['languageCode']
            );

            return ['set' => true];
        });
    }

    public function link(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->content->link(
            (string) $request['objectType'],
            (int) $request['sourceId'],
            (int) $request['targetId'],
            (string) $request['targetLang']
        )->toArray(), 201);
    }

    public function unlink(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $this->content->unlink((string) $request['objectType'], (int) $request['objectId']);

            return ['unlinked' => true];
        });
    }

    /**
     * The translation takes over the status of the original, so publishing it
     * needs the right to publish.
     */
    public function mirror(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request['objectId'];
        $original = $this->content->originalId('post', $id);

        if (
            $original !== null && (
                !$this->canEditObject('post', $original)
                || (
                    !in_array(get_post_status($original), ['draft', 'pending'], true)
                    && !$this->wp->currentUserCan('publish_post', $id)
                )
            )
        ) {
            return $this->forbidden();
        }

        return $this->respond(function () use ($id, $request): array {
            $this->content->setMirror($id, (bool) $request['mirror']);

            return ['mirror' => (bool) $request['mirror']];
        });
    }

    public function sync(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $this->content->sync(
                (string) $request['objectType'],
                (int) $request['sourceId'],
                (int) $request['targetId']
            );

            return ['synced' => true];
        });
    }

    public function resync(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $type = (string) $request['objectType'];
        $id = (int) $request['objectId'];

        foreach ($this->content->getTranslations($type, $id) as $member) {
            if (!$this->canEditObject($type, $member['objectId'])) {
                return $this->forbidden();
            }
        }

        return $this->respond(fn (): array => ['synced' => $this->content->resyncForObject($type, $id)]);
    }

    /**
     * Apply the synchronization settings to all existing translations.
     */
    public function resyncAll(): WP_REST_Response|WP_Error
    {
        return $this->respond(
            fn (): array => ['queued' => ResyncHandler::all($this->repository, $this->scheduler)],
            202
        );
    }

    public function bulkTranslate(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $type = (string) $request['objectType'];

        if ($request['background']) {
            $ids = array_values(array_filter(
                array_map('intval', (array) $request['objectIds']),
                fn (int $id): bool => $this->access->canTranslate($type, $id)
            ));
            $this->scheduler->push(TranslateHandler::type(), array_map(static fn (int $id): array => [
                'objectType' => $type,
                'objectId' => $id,
                'languages' => array_map('strval', (array) $request['targetLangs']),
                'copyContent' => $request['copyContent'],
            ], $ids));

            return $this->respond(static fn (): array => ['queued' => count($ids)], 202);
        }

        $results = [];

        foreach ((array) $request['objectIds'] as $id) {
            $id = (int) $id;
            $allowed = $this->access->canTranslate($type, $id);

            foreach ((array) $request['targetLangs'] as $lang) {
                $entry = ['objectId' => $id, 'targetLang' => (string) $lang];

                try {
                    $results[] = $entry + ($allowed
                        ? ['newId' => $this->content->createTranslation($type, $id, (string) $lang, $request['copyContent'])]
                        : ['error' => $this->forbidden()->get_error_message()]);
                } catch (DomainException $e) {
                    $results[] = $entry + ['error' => $e->getMessage()];
                }
            }
        }

        return $this->respond(static fn (): array => $results);
    }

    public function statistics(): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->coverage->report());
    }

    /**
     * Permission callback factory: edit rights for each named id parameter.
     */
    private function requires(string ...$params): callable
    {
        return function (WP_REST_Request $request) use ($params): bool|WP_Error {
            foreach ($params as $param) {
                if (!$this->canEditObject((string) ($request['objectType'] ?? 'post'), (int) $request[$param])) {
                    return $this->forbidden();
                }
            }

            return true;
        };
    }

    /**
     * @return array{objectId: int, editUrl: string}
     */
    private function created(string $objectType, int $objectId): array
    {
        return ['objectId' => $objectId, 'editUrl' => $this->editUrl($objectType, $objectId)];
    }

    /**
     * Empty when the user may not edit the object.
     */
    private function editUrl(string $objectType, int $objectId): string
    {
        return (string) (
            $objectType === 'term' ? get_edit_term_link($objectId) : get_edit_post_link($objectId, 'raw')
        );
    }
}
