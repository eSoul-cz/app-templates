<?php

declare(strict_types=1);

namespace App\Infrastructure\Cms;

use App\Application\Contract\Cms\FormRecipients;
use App\Infrastructure\Models\SiteLocale;
use App\Infrastructure\Models\SiteSetting;
use Illuminate\Database\QueryException;

/**
 * Recipients of a site's submissions: the site's form recipients, else its contact e-mail, else `cms.forms.recipients`
 * (CMS_FORMS_RECIPIENTS), the fallback for a post whose site is not known.
 */
final readonly class ConfiguredFormRecipients implements FormRecipients
{
    public function all(?int $siteId): array
    {
        $settings = $this->settings($siteId);
        $recipients = $settings?->formRecipients() ?? [];

        if ($recipients !== []) {
            return $recipients;
        }

        $contact = $this->contactOf($settings);

        return $contact === null ? $this->configured() : [$contact];
    }

    public function contact(?int $siteId): ?string
    {
        return $this->contactOf($this->settings($siteId)) ?? $this->configured()[0] ?? null;
    }

    /** @return list<string> */
    private function configured(): array
    {
        $recipients = [];

        foreach (config()->array('cms.forms.recipients') as $recipient) {
            if (is_string($recipient) && $recipient !== '') {
                $recipients[] = $recipient;
            }
        }

        return $recipients;
    }

    private function contactOf(?SiteSetting $settings): ?string
    {
        $contact = $settings?->contact_email;

        return is_string($contact) && $contact !== '' ? $contact : null;
    }

    /**
     * The settings of the site's default language, which hold its contact and recipients. The form must keep working when
     * the database is down, so a failed read is "no settings".
     */
    private function settings(?int $siteId): ?SiteSetting
    {
        if ($siteId === null) {
            return null;
        }

        try {
            return SiteSetting::query()
                ->where('site_id', $siteId)
                ->whereIn('locale', SiteLocale::query()->select('locale')->where('site_id', $siteId)->where('position', 0))
                ->first();
        } catch (QueryException) {
            return null;
        }
    }
}
