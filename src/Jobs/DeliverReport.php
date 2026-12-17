<?php

namespace Arhx\Improveme\Jobs;

use Arhx\Improveme\Reporting\ReportData;
use Arhx\Improveme\Reporting\ReportDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Delivers one report to one remote channel (Telegram, GitHub…) off the
 * request, so a slow or hanging API never keeps the user waiting.
 *
 * Only the channel key is serialised — credentials are read from config when
 * the job runs, so tokens never land in the queue payload. One job per channel
 * keeps them independent: a GitHub outage does not delay Telegram.
 */
class DeliverReport implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    // Channels log and swallow their own transport errors, so a retry would
    // never trigger anyway; one attempt keeps a broken channel from looping.
    public int $tries = 1;

    // Channel HTTP timeouts are 15–20 s; leave headroom before the worker kills us.
    public int $timeout = 60;

    public function __construct(public string $channel, public ReportData $report) {}

    public function handle(): void
    {
        (new ReportDispatcher(config('improveme', [])))->deliver($this->channel, $this->report);
    }
}
