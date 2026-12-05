<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Content\AiDrafts;
use Versolect\Domains\MachineTranslation\Contracts\LanguageModelInterface;
use Versolect\Domains\MachineTranslation\Entities\Guidance;
use Versolect\Domains\MachineTranslation\Exceptions\ModelException;
use Versolect\Domains\MachineTranslation\Repositories\GuidanceRepositoryInterface;
use Versolect\Domains\MachineTranslation\Services\Assistant;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Translation with a language model. It only ever suggests texts or writes drafts.
 */
final class AiController extends Controller
{
    /** Texts in one request. More would take longer than servers wait. */
    private const MAX_TEXTS = 40;
    private const MAX_POSTS = 100;

    public function __construct(
        WordPressContextInterface $wp,
        private LanguageModelInterface $model,
        private GuidanceRepositoryInterface $guidance,
        private Assistant $assistant,
        private AiDrafts $drafts,
        private SettingsManager $settings
    ) {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $lang = ['lang' => ['type' => 'string', 'required' => true]];
        $list = static fn (string $type, int $max): array => [
            'type' => 'array',
            'items' => $type === 'integer' ? ['type' => $type, 'minimum' => 1] : ['type' => $type],
            'minItems' => 1,
            'maxItems' => $max,
            'required' => true,
        ];

        $this->route('/ai', 'GET', [$this, 'show'], [$this, 'canManage']);
        $this->route('/ai/guidance', 'GET', [$this, 'showGuidance'], [$this, 'canManage']);
        $this->route('/ai/guidance', 'PATCH', [$this, 'updateGuidance'], [$this, 'canManage'], Guidance::schema());
        $this->route(
            '/ai/texts',
            'POST',
            [$this, 'texts'],
            fn (WP_REST_Request $request): bool|WP_Error
                => $this->canEditObject((string) $request['objectType'], (int) $request['objectId']) ?: $this->forbidden(),
            $lang + [
                'objectType' => ['type' => 'string', 'enum' => ['post', 'term'], 'default' => 'post'],
                'objectId' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                'units' => $list('string', self::MAX_TEXTS),
            ]
        );
        $this->route('/ai/strings/(?P<key>[a-f0-9]{32})', 'POST', [$this, 'string'], [$this, 'canManage'], $lang);
        $this->route('/ai/drafts', 'POST', [$this, 'drafts'], [$this, 'canEdit'], [
            'objectIds' => $list('integer', self::MAX_POSTS),
            'targetLangs' => ['type' => 'array', 'items' => ['type' => 'string'], 'default' => []],
        ]);
    }

    /**
     * What is connected. Can take a moment, because providers are asked.
     */
    public function show(): WP_REST_Response|WP_Error
    {
        return $this->respond(function (): array {
            $state = $this->model->state();

            return [
                'isEnabled' => $this->settings->get()->aiTranslation,
                'state' => $state,
                'providers' => $this->model->providers(),
                'connectorsUrl' => $state === LanguageModelInterface::UNSUPPORTED ? '' : admin_url('options-connectors.php'),
            ];
        });
    }

    public function showGuidance(): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => self::describe($this->guidance->load()));
    }

    public function updateGuidance(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $changes = $this->input($request, array_keys(Guidance::schema()));
            $guidance = Guidance::fromArray($changes + $this->guidance->load()->toArray());
            $this->guidance->save($guidance);

            return self::describe($guidance);
        });
    }

    public function texts(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->ask(function () use ($request): array {
            $result = $this->assistant->suggest(
                (string) $request['objectType'],
                (int) $request['objectId'],
                (string) $request['lang'],
                array_values(array_map('strval', (array) $request['units']))
            );

            return ['texts' => (object) $result['texts']] + $result;
        });
    }

    public function string(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->ask(fn (): array => [
            'value' => $this->assistant->suggestString((string) $request['key'], (string) $request['lang']),
        ]);
    }

    public function drafts(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => ['queued' => $this->drafts->order(
            array_values(array_map('intval', (array) $request['objectIds'])),
            array_values(array_map('strval', (array) $request['targetLangs']))
        )], 202);
    }

    /**
     * @param callable(): mixed $operation
     */
    private function ask(callable $operation): WP_REST_Response|WP_Error
    {
        try {
            return $this->respond($operation);
        } catch (ModelException $e) {
            // Messages of a provider can tell about its account.
            $message = $this->wp->currentUserCan('manage_options')
                ? $e->getMessage()
                : __('The language model did not answer. Try again later, or ask an administrator.', 'versolect');

            return new WP_Error('versolect_ai_failed', $message, ['status' => $e->isTemporary ? 503 : 502]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function describe(Guidance $guidance): array
    {
        // Empty lists must stay objects in JSON.
        return [
            'tones' => (object) $guidance->tones,
            'glossary' => array_map(
                static fn (array $entry): array => ['translations' => (object) $entry['translations']] + $entry,
                $guidance->glossary
            ),
        ] + $guidance->toArray();
    }
}
