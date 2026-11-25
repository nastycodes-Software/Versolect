<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Domains\Jobs\Contracts\JobQueueInterface;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * State of the work in the background.
 */
final class JobsController extends Controller
{
    public function __construct(
        WordPressContextInterface $wp,
        private JobQueueInterface $queue,
        private Scheduler $scheduler
    ) {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $manage = [$this, 'canManage'];
        $id = ['id' => ['type' => 'integer', 'minimum' => 1]];

        $this->route('/jobs', 'GET', [$this, 'index'], $manage);
        $this->route('/jobs/retry', 'POST', [$this, 'retry'], $manage, $id);
        $this->route('/jobs/failed', 'DELETE', [$this, 'discard'], $manage, $id);
    }

    public function index(): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->queue->counts() + ['errors' => $this->queue->failed()]);
    }

    public function retry(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(function () use ($request): array {
            $retried = $this->queue->retry($request['id']);
            $this->scheduler->resume();

            return ['retried' => $retried];
        });
    }

    public function discard(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => ['deleted' => $this->queue->discard($request['id'])]);
    }
}
