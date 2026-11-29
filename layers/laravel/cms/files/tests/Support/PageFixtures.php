<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Cms\RevisionSource;
use App\Domain\CQRS\Command\Cms\SavePageCommand;
use App\Infrastructure\Models\Page;
use Esoul\LaravelCqrs\Facades\CommandBus;

/** Pages written through the admin's command, for the tests of revisions, proposals and queries. */
final class PageFixtures
{
    public const array BLOCKS = [['type' => 'text', 'data' => ['body' => 'Hello']]];

    /** @param  list<array<string, mixed>>  $blocks */
    public static function page(string $slug, string $title, bool $published = true, array $blocks = self::BLOCKS, bool $home = false): Page
    {
        $saved = CommandBus::dispatch(new SavePageCommand(null, [
            'title' => $title,
            'slug' => $slug,
            'description' => "About {$title}",
            'is_published' => $published,
            'is_home' => $home,
            'blocks' => $blocks,
        ], RevisionSource::Admin, null));

        return Page::query()->findOrFail($saved->pageId);
    }
}
