<?php

namespace Arhx\Improveme\Tests\Unit;

use Arhx\Improveme\Jobs\DeliverReport;
use Arhx\Improveme\Reporting\ReportData;
use Arhx\Improveme\Reporting\ReportDispatcher;
use Arhx\Improveme\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;

class QueuedDeliveryTest extends TestCase
{
    private string $logPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logPath = storage_path('logs/improveme-queue-test.log');
        if (is_file($this->logPath)) {
            unlink($this->logPath);
        }
    }

    private function config(bool $queue, array $queueExtra = []): array
    {
        return [
            'queue' => ['enabled' => $queue] + $queueExtra,
            'channels' => [
                'log' => ['enabled' => true, 'path' => $this->logPath],
                'telegram' => ['enabled' => true, 'token' => '1:t', 'chat_id' => 5],
                'github' => ['enabled' => true, 'token' => 'ghp_x', 'repo' => 'o/r'],
            ],
        ];
    }

    private function report(): ReportData
    {
        return new ReportData(
            type: 'idea',
            message: 'queue me',
            raw: ['message' => 'queue me', 'screenshot' => 'data:image/png;base64,'.str_repeat('A', 1000)],
        );
    }

    public function test_remote_channels_are_queued_and_log_writes_inline(): void
    {
        Queue::fake();
        Http::fake();

        (new ReportDispatcher($this->config(true, ['connection' => 'redis', 'name' => 'feedback'])))
            ->dispatch($this->report());

        Http::assertNothingSent();
        $this->assertFileExists($this->logPath);

        Queue::assertPushed(DeliverReport::class, 2);
        foreach (['telegram', 'github'] as $key) {
            Queue::assertPushed(DeliverReport::class, fn (DeliverReport $job) => $job->channel === $key
                && $job->connection === 'redis'
                && $job->queue === 'feedback');
        }
        Queue::assertNotPushed(DeliverReport::class, fn (DeliverReport $job) => $job->channel === 'log');
    }

    public function test_queued_payload_drops_the_base64_screenshot_but_keeps_the_original(): void
    {
        Queue::fake();
        Http::fake();
        $report = $this->report();

        (new ReportDispatcher($this->config(true)))->dispatch($report);

        Queue::assertPushed(DeliverReport::class, fn (DeliverReport $job) => ! array_key_exists('screenshot', $job->report->raw)
            && $job->report->raw['message'] === 'queue me'
            && ! str_contains(serialize($job), str_repeat('A', 1000)));
        $this->assertArrayHasKey('screenshot', $report->raw);
    }

    public function test_without_queue_everything_is_delivered_inline(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['ok' => true])]);

        (new ReportDispatcher($this->config(false)))->dispatch($this->report());

        Queue::assertNothingPushed();
        Http::assertSentCount(2);
    }

    public function test_disabled_channels_are_not_queued(): void
    {
        Queue::fake();
        $config = $this->config(true);
        $config['channels']['github']['enabled'] = false;

        (new ReportDispatcher($config))->dispatch($this->report());

        Queue::assertPushed(DeliverReport::class, 1);
        Queue::assertPushed(DeliverReport::class, fn (DeliverReport $job) => $job->channel === 'telegram');
    }

    public function test_job_delivers_to_its_channel_using_current_config(): void
    {
        config()->set('improveme.channels.github', ['enabled' => true, 'token' => 'ghp_x', 'repo' => 'o/r']);
        Http::fake(['api.github.com/*' => Http::response(['number' => 1], 201)]);

        (new DeliverReport('github', $this->report()))->handle();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.github.com/repos/o/r/issues'
            && str_contains($r['title'], 'queue me'));
    }

    public function test_job_skips_a_channel_switched_off_after_queueing(): void
    {
        config()->set('improveme.channels.github.enabled', false);
        Http::fake();

        (new DeliverReport('github', $this->report()))->handle();

        Http::assertNothingSent();
    }

    public function test_job_with_unknown_channel_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DeliverReport('nope', $this->report()))->handle();
    }
}
