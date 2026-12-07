<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Commands;

use App\Application\Contract\Cms\PublicMediaStore;
use App\Domain\Cms\PublishStatus;
use App\Infrastructure\Models\Publish;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Cleans /_cms/ (disk `cms-public`), the one media library of every site. Every export refreshes the mtime of the files it
 * references, so a file older than the start of a successful publish of a site was not used by any later build of that
 * site. The anchor of a site is its last successful publish older than `--days`, and the oldest anchor of the sites is the
 * limit: files that dropped out of every site by then are deleted. A page opened before a deploy keeps its images for at
 * least `--days` days, and the images of a deployed site are never deleted (it was built from an export made after its
 * publish). A site without such a publish limits nothing: its files were exported after the others' anchors. Scheduled
 * daily by CmsServiceProvider.
 */
final class PrunePublicMedia extends Command
{
    protected $signature = 'cms:prune-public-media {--days=7 : How long to keep files the site no longer references}';

    protected $description = 'Delete site media (/_cms/) that no recent build references.';

    public function handle(PublicMediaStore $media): int
    {
        $days = (int) $this->option('days');

        if ($days < 1) {
            $this->error('--days must be at least 1.');

            return self::FAILURE;
        }

        // The latest old enough successful publish of each site, then the oldest of them.
        $anchor = Publish::query()
            ->where('status', PublishStatus::Success)
            ->where('started_at', '<=', now()->subDays($days))
            ->groupBy('site_id')
            ->selectRaw('max(started_at) as anchor')
            ->pluck('anchor')
            ->map(static fn (mixed $anchor): ?CarbonImmutable => is_string($anchor) ? CarbonImmutable::parse($anchor) : null)
            ->filter()
            ->min();

        if ( ! $anchor instanceof CarbonImmutable) {
            $this->info("No successful publish older than {$days} days, nothing to prune.");

            return self::SUCCESS;
        }

        $deleted = $media->prune($anchor);
        $this->info("Deleted {$deleted} file(s) unused since {$anchor->toIso8601String()}.");

        return self::SUCCESS;
    }
}
