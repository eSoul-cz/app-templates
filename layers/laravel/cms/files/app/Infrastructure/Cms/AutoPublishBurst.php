<?php

declare(strict_types=1);

namespace App\Infrastructure\Cms;

use App\Application\Cms\CmsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The pending changes of a site with `DEPLOY_SCHEME=auto`, in the cache: the time of the first and the last change of the
 * burst, who made the last one, and how often starting its publish failed. A change after a quiet `CMS_AUTO_PUBLISH_DEBOUNCE`
 * starts a new burst.
 */
final class AutoPublishBurst
{
    private const string CACHE_KEY = 'cms.auto_publish.';

    public function __construct(
        public readonly CarbonImmutable $first,
        public readonly CarbonImmutable $last,
        public readonly ?int $userId,
        public readonly int $failures = 0,
    ) {}

    public static function record(int $siteId, ?int $userId): void
    {
        $now = CarbonImmutable::now();
        $burst = self::of($siteId);
        $continues = $burst !== null && $burst->last->greaterThan($now->subSeconds(CmsSettings::autoPublishDebounceSeconds()));

        self::put($siteId, $continues
            ? new self($burst->first, $now, $userId ?? $burst->userId, $burst->failures)
            : new self($now, $now, $userId ?? $burst?->userId));
    }

    public static function of(int $siteId): ?self
    {
        $state = Cache::get(self::CACHE_KEY . $siteId);

        if ( ! is_array($state) || ! is_string($state['first'] ?? null) || ! is_string($state['last'] ?? null)) {
            return null;
        }

        return new self(
            CarbonImmutable::parse($state['first']),
            CarbonImmutable::parse($state['last']),
            is_int($state['user'] ?? null) ? $state['user'] : null,
            is_int($state['failures'] ?? null) ? $state['failures'] : 0,
        );
    }

    public static function failedOnce(int $siteId, self $burst): int
    {
        $failures = $burst->failures + 1;
        self::put($siteId, new self($burst->first, $burst->last, $burst->userId, $failures));

        return $failures;
    }

    /**
     * Ends the burst, unless a change came after `$burst` was read: that change starts a new burst from now (the wait for
     * the settling and the longest wait count from this moment, not from the first change of the old one), which the next
     * job publishes.
     */
    public static function settle(int $siteId, self $burst): void
    {
        $current = self::of($siteId);

        if ($current === null) {
            return;
        }

        if ($current->last->equalTo($burst->last)) {
            Cache::forget(self::CACHE_KEY . $siteId);

            return;
        }

        self::put($siteId, new self(CarbonImmutable::now(), $current->last, $current->userId));
    }

    /** Still settling: the last change is younger than the debounce and the first younger than the longest wait. */
    public function settling(): bool
    {
        $now = CarbonImmutable::now();

        return $this->last->greaterThan($now->subSeconds(CmsSettings::autoPublishDebounceSeconds()))
            && $this->first->greaterThan($now->subSeconds(CmsSettings::autoPublishMaxWaitSeconds()));
    }

    /** Seconds until the burst may have settled, at least 1. */
    public function secondsToSettle(): int
    {
        $settles = $this->last->addSeconds(CmsSettings::autoPublishDebounceSeconds());

        return max(1, (int) ceil(CarbonImmutable::now()->diffInSeconds($settles, false)));
    }

    private static function put(int $siteId, self $burst): void
    {
        Cache::put(self::CACHE_KEY . $siteId, [
            'first' => $burst->first->format('Y-m-d\TH:i:s.uP'),
            'last' => $burst->last->format('Y-m-d\TH:i:s.uP'),
            'user' => $burst->userId,
            'failures' => $burst->failures,
        ], now()->addDay());
    }
}
