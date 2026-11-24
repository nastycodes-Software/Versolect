<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Content\DateFormats;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Infrastructure\WordPress\LanguagePacks;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class LanguagesController extends Controller
{
    public function __construct(
        WordPressContextInterface $wp,
        private LanguageManager $languages,
        private LanguagePacks $packs,
        private DateFormats $formats
    ) {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $edit = [$this, 'canEdit'];
        $manage = [$this, 'canManage'];
        $fields = $this->fields();
        $code = ['code' => ['type' => 'string', 'required' => true]];
        $item = '/languages/(?P<code>[a-z0-9-]+)';

        // Fixed paths first: the first matching route wins.
        $this->route('/languages/default', 'POST', [$this, 'setDefault'], $manage, $code);
        $this->route('/languages/reorder', 'POST', [$this, 'reorder'], $manage, [
            'order' => [
                'type' => 'object',
                'required' => true,
                'additionalProperties' => ['type' => 'integer', 'minimum' => 0],
            ],
        ]);

        $this->route('/languages', 'GET', [$this, 'index'], $edit);
        $this->route('/languages', 'POST', [$this, 'store'], $manage, array_replace_recursive($fields, [
            'code' => ['required' => true],
            'locale' => ['required' => true],
            'nativeName' => ['required' => true],
        ]));
        $this->route($item, 'GET', [$this, 'show'], $edit);
        $this->route($item, 'PATCH', [$this, 'update'], $manage, $fields);
        $this->route("{$item}/formats", 'GET', [$this, 'formats'], $manage, [
            'date' => $fields['dateFormat'],
            'time' => $fields['timeFormat'],
        ]);
        $this->route($item, 'DELETE', [$this, 'destroy'], $manage);
    }

    public function index(): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => array_map(
            fn (Language $language): array => $this->describe($language),
            $this->languages->all()
        ));
    }

    public function store(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(
            fn (): array => $this->save($request, $this->languages->create(...)),
            201
        );
    }

    public function show(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $language = $this->languages->findByCode((string) $request['code']);

        return $language === null
            ? $this->notFound()
            : $this->respond(fn (): array => $this->describe($language));
    }

    public function update(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $language = $this->languages->findByCode((string) $request->get_url_params()['code']);

        return $language === null ? $this->notFound() : $this->respond(
            fn (): array => $this->save(
                $request,
                fn (array $data): Language => $this->languages->update($language->id, $data)
            )
        );
    }

    /**
     * Formats for dates and times to choose from.
     */
    public function formats(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $language = $this->languages->findByCode((string) $request->get_url_params()['code']);

        return $language === null ? $this->notFound() : $this->respond(
            fn (): array => $this->formats->choices($language, (string) $request['date'], (string) $request['time'])
        );
    }

    public function destroy(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $language = $this->languages->findByCode((string) $request['code']);

        return $language === null
            ? $this->notFound()
            : $this->respond(fn (): array => ['deleted' => $this->languages->delete($language->id)]);
    }

    public function setDefault(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->describe($this->languages->setDefault((string) $request['code'])));
    }

    public function reorder(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $this->languages->reorder((array) $request['order']);

            return ['reordered' => true];
        });
    }

    /**
     * @param callable(array<string, mixed>): Language $save
     * @return array<string, mixed>
     */
    private function save(WP_REST_Request $request, callable $save): array
    {
        $data = $this->input($request, array_keys($this->fields()));
        $language = $save(array_diff_key($data, DateFormats::FIELDS));
        $this->formats->save($language->code, $data);

        return $this->describe($language);
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(Language $language): array
    {
        return $language->toArray() + ['hasPack' => $this->packs->has($language->locale)]
            + $this->formats->of($language->code);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fields(): array
    {
        $text = static fn (int $max): array => [
            'type' => ['string', 'null'],
            'maxLength' => $max,
            'sanitize_callback' => static fn (mixed $v): ?string => $v === null ? null : sanitize_text_field((string) $v),
        ];
        $name = ['type' => 'string', 'minLength' => 1] + $text(100);

        return [
            'code' => ['type' => 'string', 'pattern' => '^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$', 'maxLength' => 20],
            'locale' => ['type' => 'string', 'pattern' => '^[a-z]{2,3}(_[A-Za-z0-9]{2,12})*$', 'maxLength' => 20],
            'nativeName' => $name,
            'englishName' => $text(100),
            'isDefault' => ['type' => 'boolean'],
            'isEnabled' => ['type' => 'boolean'],
            'isRtl' => ['type' => 'boolean'],
            'flag' => $text(255),
            'icon' => $text(100),
            'fallbackCode' => $text(20),
            'region' => $text(10),
            'order' => ['type' => 'integer', 'minimum' => 0],
            // Not sanitize_text_field(): the backslash in "j \d\e F" matters.
            'dateFormat' => ['type' => ['string', 'null'], 'maxLength' => 100],
            'timeFormat' => ['type' => ['string', 'null'], 'maxLength' => 100],
        ];
    }
}
