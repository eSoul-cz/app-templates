<?php

declare(strict_types=1);

namespace App\Infrastructure\Cms;

use App\Domain\Cms\PublishBlocked;
use App\Domain\Cms\PublishStatus;
use App\Domain\Cms\PublishTrigger;
use App\Domain\CQRS\Cms\CurrentPublish;
use App\Domain\CQRS\Command\Cms\StartPublishCommand;
use App\Domain\CQRS\Query\Cms\ExportContentQuery;
use App\Infrastructure\Models\Site;
use App\Infrastructure\Models\User;
use DateTimeInterface;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Esoul\LaravelCqrs\Facades\QueryBus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Publishes a site after a burst of content changes, with `DEPLOY_SCHEME=auto` (ADR-0010 Decision 9). One job per site is
 * queued at a time; it waits while the burst goes on (the last change younger than CMS_AUTO_PUBLISH_DEBOUNCE, the first
 * younger than CMS_AUTO_PUBLISH_MAX_WAIT), then:
 *
 * - content with export problems is not published: the editor is told why, the site stays on its last release;
 * - content with the hash of the last successful publish is not published again;
 * - otherwise it starts a publish with the trigger `auto` and the last editor as its user. When the publisher cannot be
 *   reached it tries again after 10 s, 60 s and 5 min, then the editor and the administrators are told.
 */
final class AutoPublishSite implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** The waits before the next tries to start a publish the publisher did not accept. */
    public const array BACKOFF = [10, 60, 300];

    public function __construct(public readonly int $siteId) {}

    public function uniqueId(): string
    {
        return (string) $this->siteId;
    }

    /** Waiting for a burst to settle releases the job many times: the attempts are bounded by time, not by count. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(15);
    }

    public function handle(CurrentPublish $publishes, PublishNotifications $notifications): void
    {
        $burst = AutoPublishBurst::of($this->siteId);

        if ($burst === null) {
            return;
        }

        if ($burst->failures === 0 && $burst->settling()) {
            $this->release($burst->secondsToSettle());

            return;
        }

        $site = Site::query()->find($this->siteId);
        $user = $burst->userId === null ? null : User::query()->find($burst->userId);

        if ( ! $site instanceof Site) {
            AutoPublishBurst::settle($this->siteId, $burst);

            return;
        }

        $export = QueryBus::execute(new ExportContentQuery($site->id));

        if ($export->problems !== []) {
            AutoPublishBurst::settle($site->id, $burst);
            $notifications->notPublished($site, $user, $export->problems);

            return;
        }

        if ($publishes->lastSuccessful($site->id)?->content_hash === ($export->payload['contentHash'] ?? null)) {
            AutoPublishBurst::settle($site->id, $burst);

            return;
        }

        try {
            $outcome = CommandBus::dispatch(new StartPublishCommand($user, $site->id, PublishTrigger::Auto));
        } catch (PublishBlocked $blocked) {
            AutoPublishBurst::settle($site->id, $burst);
            $notifications->notPublished($site, $user, $blocked->problems);

            return;
        }

        if ($outcome->status !== PublishStatus::Failed) {
            AutoPublishBurst::settle($site->id, $burst);

            return;
        }

        $failures = AutoPublishBurst::failedOnce($site->id, $burst);

        if ($failures <= count(self::BACKOFF)) {
            $this->release(self::BACKOFF[$failures - 1]);

            return;
        }

        AutoPublishBurst::settle($site->id, $burst);
        $notifications->failedToStart($site, $user, $outcome->message);
    }
}
