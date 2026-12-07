<?php

declare(strict_types=1);

namespace App\Application\Cms;

use App\Domain\Cms\DeployScheme;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Time of the last content change of each site, kept in the cache. Content reaches a site only through a publish, so
 * the admin shows pending changes. The model events of pages, settings and sites call `touch()` with the sites a change
 * may affect (a page's sites before and after the change, the site of a settings change). Whether a site really changed is
 * decided by the hash of its export against its last successful publish (`GetPublishOverviewQuery`). An empty cache (new
 * deploy, cleared cache) is estimated from the latest `updated_at` by the publish overview query.
 *
 * With `DEPLOY_SCHEME=auto` it also announces {@see SitesChanged}: this is the one place every accepted change passes, the
 * admin's and the AI connector's alike, so automatic publishing hooks in here (ADR-0010 Decision 9).
 */
final class ContentChanges
{
    private const string CACHE_KEY = 'cms.content_changed_at.';

    public static function touch(int ...$siteIds): void
    {
        $now = now()->toIso8601String();
        $siteIds = array_values(array_unique($siteIds));

        foreach ($siteIds as $siteId) {
            Cache::forever(self::CACHE_KEY . $siteId, $now);
        }

        if ($siteIds !== [] && CmsSettings::deployScheme() === DeployScheme::Auto) {
            $user = auth()->id();
            event(new SitesChanged($siteIds, is_int($user) ? $user : null));
        }
    }

    public static function cachedAt(int $siteId): ?CarbonImmutable
    {
        $cached = Cache::get(self::CACHE_KEY . $siteId);

        return is_string($cached) ? CarbonImmutable::parse($cached) : null;
    }
}
