<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Core\Plugin;
use Versolect\Domains\Jobs\Contracts\JobHandlerInterface;
use Versolect\Domains\Jobs\Contracts\JobQueueInterface;
use Versolect\Domains\Jobs\Services\Scheduler;
use Versolect\Domains\Jobs\Services\Worker;

final class JobTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        wp_clear_scheduled_hook(Scheduler::HOOK);
    }

    public function test_large_bulk_actions_run_in_the_background(): void
    {
        $author = $this->actAs('author');
        $foreign = $this->post(['post_author' => 1]);
        $ids = array_map(fn (): int => $this->post(['post_author' => $author]), range(1, 11));

        $url = apply_filters('handle_bulk_actions-edit-post', 'edit.php', 'versolect_translate_all', [...$ids, $foreign]);
        $this->assertSame('edit.php?versolect_queued=11', $url);
        $this->assertSame(['pending' => 11, 'running' => 0, 'failed' => 0], $this->queue()->counts());
        $this->assertEqualsWithDelta(time(), wp_next_scheduled(Scheduler::HOOK), 2);
        $this->assertSame(['en'], array_keys($this->content->getTranslations('post', $ids[0])));

        // Cron has no user. The job has the one who ordered it.
        wp_set_current_user(0);
        do_action(Scheduler::HOOK);
        $this->assertSame(0, get_current_user_id());
        $this->assertSame(['pending' => 0, 'running' => 0, 'failed' => 0], $this->queue()->counts());
        $this->assertFalse(wp_next_scheduled(Scheduler::HOOK));

        foreach ($ids as $id) {
            $this->assertSame(['en', 'de', 'fr'], array_keys($this->content->getTranslations('post', $id)));
        }

        $this->assertSame((string) $author, get_post(versolect_translation($ids[0], 'de'))->post_author);
    }

    public function test_rights_are_checked_when_the_job_runs(): void
    {
        $user = $this->actAs('editor');
        $id = $this->post(['post_author' => 1]);
        $order = fn (): int => $this->request('POST', '/content/bulk-translate', [
            'objectIds' => [$id],
            'targetLangs' => ['de'],
            'background' => true,
        ])->get_data()['data']['queued'];

        $this->assertSame(1, $order());
        get_userdata($user)->set_role('author');
        wp_set_current_user(0);
        $this->assertSame(['done' => 0, 'failed' => 1], $this->worker()->run(5));

        get_userdata($user)->set_role('editor');
        wp_set_current_user($user);
        $this->assertSame(1, $order());
        wp_set_current_user(0);
        $GLOBALS['wpdb']->delete($GLOBALS['wpdb']->users, ['ID' => $user]);
        clean_user_cache($user);
        $this->assertSame(['done' => 0, 'failed' => 1], $this->worker()->run(5));

        $this->assertSame(
            ['The user who ordered this no longer exists.', 'The user may not translate this.'],
            array_column($this->queue()->failed(), 'error')
        );
        $this->assertNull(versolect_translation($id, 'de'));
    }

    public function test_failures(): void
    {
        $handler = new class implements JobHandlerInterface {
            public int $calls = 0;

            public static function type(): string
            {
                return 'test';
            }

            public function handle(array $payload): void
            {
                $this->calls++;
                throw $payload['final'] ? new DomainException('Not possible.') : new \RuntimeException('Try later.');
            }
        };
        $worker = new Worker($this->queue(), [$handler]);
        $scheduler = Plugin::app()->container()->get(Scheduler::class);
        $scheduler->push('test', [['final' => true], ['final' => false]]);
        $scheduler->push('unknown', [[]]);

        $scheduler->run($worker);
        $this->assertSame(2, $handler->calls);
        $this->assertSame(['pending' => 1, 'running' => 0, 'failed' => 2], $this->queue()->counts());
        $this->assertEqualsWithDelta(time() + 60, wp_next_scheduled(Scheduler::HOOK), 3, 'waits before the second attempt');
        $this->assertNull($this->queue()->claim());

        $this->due();
        $worker->run(5);
        $this->due();
        $worker->run(5);
        $this->assertSame(4, $handler->calls);
        $this->assertSame(['pending' => 0, 'running' => 0, 'failed' => 3], $this->queue()->counts(), 'gives up after three attempts');

        $this->actAs('administrator');
        $state = $this->request('GET', '/jobs')->get_data()['data'];
        $this->assertSame([3, 'Try later.'], [$state['failed'], $state['errors'][1]['error']]);
        $this->assertSame(1, $this->request('POST', '/jobs/retry', ['id' => $state['errors'][1]['id']])->get_data()['data']['retried']);
        $this->assertEqualsWithDelta(time(), wp_next_scheduled(Scheduler::HOOK), 2);
        $this->assertSame(2, $this->request('DELETE', '/jobs/failed')->get_data()['data']['deleted']);
        $this->assertSame(['pending' => 1, 'running' => 0, 'failed' => 0], $this->queue()->counts());
        $this->actAs('editor');
        $this->assertSame(403, $this->request('GET', '/jobs')->get_status());
    }

    public function test_a_job_is_taken_once_and_again_after_its_worker_died(): void
    {
        $this->queue()->push('test', [['a' => 'ü "1" \\']]);
        $job = $this->queue()->claim();
        $this->assertSame([1, ['a' => 'ü "1" \\']], [$job->attempts, $job->payload]);
        $this->assertNull($this->queue()->claim());

        for ($attempt = 2; $attempt <= 4; $attempt++) {
            $this->due();
            $job = $this->queue()->claim();
            $this->assertSame($attempt, $job->attempts);
        }

        $this->due();
        $this->assertSame(['done' => 0, 'failed' => 1], $this->worker()->run(5));
        $this->assertSame('The job was interrupted several times.', $this->queue()->failed()[0]['error']);
    }

    public function test_sync_settings_are_applied_to_existing_translations(): void
    {
        $this->settings(['sync' => []]);
        $ids = $this->translated(['en' => 'vl-a', 'de' => 'vl-b']);
        $this->post();
        update_post_meta($ids['en'], 'price', '5');
        $this->assertSame('', get_post_meta($ids['de'], 'price', true));

        $this->settings(['sync' => ['meta']]);
        $this->actAs('administrator');
        $response = $this->request('POST', '/content/resync-all');
        $this->assertSame([202, 1], [$response->get_status(), $response->get_data()['data']['queued']]);
        $this->worker()->run(5);
        $this->assertSame('5', get_post_meta($ids['de'], 'price', true));

        $this->actAs('editor');
        $this->assertSame(403, $this->request('POST', '/content/resync-all')->get_status());
    }

    private function due(): void
    {
        $GLOBALS['wpdb']->query("UPDATE {$GLOBALS['wpdb']->prefix}versolect_jobs SET run_at = '2020-01-01 00:00:00' WHERE status <> 'failed'");
    }

    private function queue(): JobQueueInterface
    {
        return Plugin::app()->container()->get(JobQueueInterface::class);
    }

    private function worker(): Worker
    {
        return Plugin::app()->container()->get(Worker::class);
    }
}
