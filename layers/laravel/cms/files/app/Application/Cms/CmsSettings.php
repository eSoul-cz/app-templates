<?php

declare(strict_types=1);

namespace App\Application\Cms;

use App\Domain\Cms\BuildTriggerKind;
use App\Domain\Cms\ContentLocale;
use App\Domain\Cms\SiteMode;
use LogicException;

/** The CMS configuration that more than one layer reads, checked once. */
final class CmsSettings
{
    /** `CMS_SITE_MODE`; an unknown value is a configuration error, never a silent default. */
    public static function siteMode(): SiteMode
    {
        $value = config('cms.site_mode');
        $mode = is_string($value) ? SiteMode::tryFrom(strtolower(trim($value))) : null;

        if ($mode === null) {
            throw new LogicException('CMS_SITE_MODE must be "shared" or "scoped".');
        }

        return $mode;
    }

    /** `CMS_BUILD_TRIGGER`; an unknown value is a configuration error, never a silent default. */
    public static function buildTrigger(): BuildTriggerKind
    {
        $value = config('cms.build_trigger');
        $trigger = is_string($value) ? BuildTriggerKind::tryFrom(strtolower(trim($value))) : null;

        if ($trigger === null) {
            throw new LogicException('CMS_BUILD_TRIGGER must be "publisher" or "jenkins".');
        }

        return $trigger;
    }

    /**
     * `CMS_PUBLISH_TIMEOUT` in minutes. An invalid limit (0, "abc") would end every new publish at once and allow overlapping
     * ones: a configuration error is better than a silent default.
     */
    public static function publishTimeoutMinutes(): int
    {
        $minutes = filter_var(config('cms.publish_timeout_minutes'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($minutes === false) {
            throw new LogicException('CMS_PUBLISH_TIMEOUT must be a positive integer (minutes).');
        }

        return $minutes;
    }

    /** `CMS_CONTENT_LOCALE`, else `APP_LOCALE`: the default language of a new site. */
    public static function contentLocale(): string
    {
        $value = config('cms.content_locale') ?: config('app.locale');
        $locale = ContentLocale::normalise(is_string($value) ? $value : '');

        if ( ! ContentLocale::isValid($locale)) {
            throw new LogicException("The content language \"{$locale}\" is not a language code (cs, en, de-at): set CMS_CONTENT_LOCALE.");
        }

        return $locale;
    }
}
