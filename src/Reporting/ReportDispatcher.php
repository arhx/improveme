<?php

namespace Arhx\Improveme\Reporting;

use Arhx\Improveme\Jobs\DeliverReport;
use Arhx\Improveme\Reporting\Channels\Channel;
use Arhx\Improveme\Reporting\Channels\GitHubIssueChannel;
use Arhx\Improveme\Reporting\Channels\LogChannel;
use Arhx\Improveme\Reporting\Channels\TelegramChannel;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use InvalidArgumentException;

/**
 * Builds the configured channels and fans a report out to every enabled one.
 * The log channel is always present; Telegram and GitHub join only when
 * configured.
 *
 * With `queue.enabled` the log channel still writes inline (so a report is
 * never lost, even with no worker running), while every remote channel is
 * handed to a DeliverReport job — the HTTP round-trips leave the request.
 */
class ReportDispatcher
{
    /** Channels that never leave the request: local, fast, the safety net. */
    private const INLINE = ['log'];

    public function __construct(private array $config) {}

    public function dispatch(ReportData $report): void
    {
        $queued = null;

        foreach ($this->channelMap() as $key => $channel) {
            if (! $channel->enabled()) {
                continue;
            }

            if (! $this->queued() || in_array($key, self::INLINE, true)) {
                $channel->send($report);

                continue;
            }

            $queued ??= $this->forQueue($report);
            $this->queue(new DeliverReport($key, $queued));
        }
    }

    /** Deliver to a single channel by key — what a queued job runs. */
    public function deliver(string $key, ReportData $report): void
    {
        $channel = $this->channelMap()[$key]
            ?? throw new InvalidArgumentException("improveme: unknown channel [{$key}]");

        // The channel may have been switched off between queueing and running.
        if ($channel->enabled()) {
            $channel->send($report);
        }
    }

    /** @return Channel[] */
    public function channels(): array
    {
        return array_values($this->channelMap());
    }

    /** @return array<string, Channel> keyed by config key */
    public function channelMap(): array
    {
        $channels = $this->config['channels'] ?? [];

        return [
            'log' => new LogChannel($channels['log'] ?? []),
            'telegram' => new TelegramChannel($channels['telegram'] ?? []),
            'github' => new GitHubIssueChannel($channels['github'] ?? []),
        ];
    }

    private function queued(): bool
    {
        return (bool) ($this->config['queue']['enabled'] ?? false);
    }

    private function queue(DeliverReport $job): void
    {
        $queue = $this->config['queue'] ?? [];
        if (! empty($queue['connection'])) {
            $job->onConnection($queue['connection']);
        }
        if (! empty($queue['name'])) {
            $job->onQueue($queue['name']);
        }

        app(Bus::class)->dispatch($job);
    }

    /**
     * The raw payload still holds the screenshot as a base64 data URL — often
     * hundreds of KB. It is already on disk (screenshotPath), so keep it out
     * of the queue payload.
     */
    private function forQueue(ReportData $report): ReportData
    {
        if (! is_array($report->raw) || ! array_key_exists('screenshot', $report->raw)) {
            return $report;
        }

        $copy = clone $report;
        unset($copy->raw['screenshot']);

        return $copy;
    }
}
