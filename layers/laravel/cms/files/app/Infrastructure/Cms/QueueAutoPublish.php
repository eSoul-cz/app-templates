<?php

declare(strict_types=1);

namespace App\Infrastructure\Cms;

use App\Application\Cms\CmsSettings;
use App\Application\Cms\SitesChanged;

/** Records a change in its site's burst and queues the site's {@see AutoPublishSite}, delayed by the debounce. */
final readonly class QueueAutoPublish
{
    public function handle(SitesChanged $event): void
    {
        foreach ($event->siteIds as $siteId) {
            AutoPublishBurst::record($siteId, $event->userId);

            // After the commit: the job must read the change, and a rolled back change publishes nothing.
            AutoPublishSite::dispatch($siteId)
                ->delay(now()->addSeconds(CmsSettings::autoPublishDebounceSeconds()))
                ->afterCommit();
        }
    }
}
