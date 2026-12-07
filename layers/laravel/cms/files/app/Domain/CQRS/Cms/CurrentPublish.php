<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Cms;

use App\Application\Cms\CmsSettings;
use App\Domain\Cms\PublishStatus;
use App\Infrastructure\Models\Publish;

/** Which publish of a site is in progress and which one last reached it; shared by the publish queries and commands. */
final readonly class CurrentPublish
{
    /**
     * The latest publish of the site in progress (with the publisher several may be). The callback of the build is best
     * effort, so a publish without a result for longer than CMS_PUBLISH_TIMEOUT is marked failed when read; otherwise it
     * would stay in progress, and with Jenkins block the next publish, forever.
     */
    public function get(int $siteId): ?Publish
    {
        Publish::query()
            ->where('site_id', $siteId)
            ->whereIn('status', [PublishStatus::Queued, PublishStatus::Running])
            ->where('started_at', '<', now()->subMinutes(CmsSettings::publishTimeoutMinutes()))
            ->update([
                'status' => PublishStatus::Failed,
                'message' => 'Timed out: the build reported no result in time.',
                'finished_at' => now(),
            ]);

        return Publish::query()
            ->where('site_id', $siteId)
            ->whereIn('status', [PublishStatus::Queued, PublishStatus::Running])
            ->latest('id')
            ->first();
    }

    public function lastSuccessful(int $siteId): ?Publish
    {
        return Publish::query()->where('site_id', $siteId)->where('status', PublishStatus::Success)->latest('started_at')->latest('id')->first();
    }
}
