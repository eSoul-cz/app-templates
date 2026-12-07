<?php

declare(strict_types=1);

namespace App\Application\Cms;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Time of the last content change of each site, kept in the cache. Content reaches a site only through a publish, so
 * the admin shows pending changes. The model events of pages, settings and sites call `touch()` with the sites a change
 * may affect (a page's sites before and after the change, the site of a settings change). Whether a site really changed is
 * decided by the hash of its export against its last successful publish (`GetPublishOverviewQuery`). An empty cache (new
 * deploy, cleared cache) is estimated from the latest `updated_at` by the publish overview query.
 */
final class ContentChanges
{
    private const string CACHE_KEY = 'cms.content_changed_at.';

    public static function touch(int ...$siteIds): void
    {
        $now = now()->toIso8601String();

        foreach (array_unique($siteIds) as $siteId) {
            Cache::forever(self::CACHE_KEY . $siteId, $now);
        }
    }

    public static function cachedAt(int $siteId): ?CarbonImmutable
    {
        $cached = Cache::get(self::CACHE_KEY . $siteId);

        return is_string($cached) ? CarbonImmutable::parse($cached) : null;
    }
}
