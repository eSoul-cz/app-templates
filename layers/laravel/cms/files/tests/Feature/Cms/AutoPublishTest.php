<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Application\Cms\CmsSettings;
use App\Application\Contract\Cms\PublicMediaStore;
use App\Domain\Cms\PublishStatus;
use App\Domain\Cms\PublishTrigger;
use App\Domain\Cms\RevisionSource;
use App\Domain\CQRS\Cms\CurrentPublish;
use App\Domain\CQRS\Command\Cms\SavePageCommand;
use App\Domain\CQRS\Query\Cms\ExportContentQuery;
use App\Infrastructure\Cms\AutoPublishBurst;
use App\Infrastructure\Cms\AutoPublishSite;
use App\Infrastructure\Cms\PublishNotifications;
use App\Infrastructure\Filament\Pages\PublishWebsite;
use App\Infrastructure\Filament\Resources\Pages\Pages\EditPage;
use App\Infrastructure\Models\Page;
use App\Infrastructure\Models\Publish;
use App\Infrastructure\Models\Site;
use App\Infrastructure\Models\User;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Esoul\LaravelCqrs\Facades\QueryBus;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\Support\SampleContent;
use Tests\Support\Sites;
use Tests\TestCase;

/** DEPLOY_SCHEME=auto (ADR-0010 Decision 9): every accepted change publishes its sites once the burst of changes settles. */
final class AutoPublishTest extends TestCase
{
    private const string PUBLISHER = 'http://publisher-example:8787/publishes';

    private Site $site;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        // The burst is measured in seconds: the clock moves only when a test travels.
        $this->freezeTime();
        Storage::fake(PublicMediaStore::MEDIA_DISK);
        config(['cms.deploy_scheme' => 'auto', 'cms.auto_publish.debounce_seconds' => 3, 'cms.auto_publish.max_wait_seconds' => 30]);
        $this->site = SampleContent::create();
        Sites::tokens(SampleContent::SITE_KEY);
        Sites::env(SampleContent::SITE_KEY, ['PUBLISHER_TOKEN' => 'publisher-secret']);
        $this->editor = User::factory()->create(['name' => 'Ada', 'is_admin' => true]);
        $this->actingAs($this->editor);
    }

    public function test_auto_with_jenkins_is_a_configuration_error(): void
    {
        config(['cms.build_trigger' => 'jenkins']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('DEPLOY_SCHEME=auto needs the publisher');

        CmsSettings::deployScheme();
    }

    public function test_a_change_queues_the_publish_of_its_site_after_the_debounce(): void
    {
        Queue::fake([AutoPublishSite::class]);

        $this->edit('About us, edited');

        Queue::assertPushed(AutoPublishSite::class, fn (AutoPublishSite $job): bool => $job->siteId === $this->site->id && $job->delay !== null);
        self::assertSame($this->editor->id, AutoPublishBurst::of($this->site->id)?->userId);
    }

    public function test_the_job_waits_while_the_burst_goes_on_but_not_longer_than_the_longest_wait(): void
    {
        Queue::fake([AutoPublishSite::class]);
        Http::fake([self::PUBLISHER => Http::response(['state' => 'queued'], 202)]);
        $this->edit('Edit 0');

        // An edit every 2 s keeps the burst going: the job waits for the debounce after the last one.
        foreach (range(1, 14) as $edit) {
            $this->travel(2)->seconds();
            $this->edit("Edit {$edit}");
        }

        $job = new AutoPublishSite($this->site->id)->withFakeQueueInteractions();
        $this->runJob($job);
        $job->assertReleased(3);
        self::assertSame(0, Publish::query()->count());

        // 30 s after the first edit it publishes, although the edits go on.
        $this->travel(2)->seconds();
        $this->edit('Edit 15');
        $job = new AutoPublishSite($this->site->id)->withFakeQueueInteractions();
        $this->runJob($job);
        $job->assertNotReleased();

        self::assertSame(1, Publish::query()->count());
    }

    public function test_a_settled_burst_publishes_with_the_trigger_auto_and_the_last_editor(): void
    {
        Queue::fake([AutoPublishSite::class]);
        $this->edit('About us, edited');
        $this->travel(4)->seconds();
        Http::fake([self::PUBLISHER => Http::response(['state' => 'queued'], 202)]);

        $this->runJob(new AutoPublishSite($this->site->id)->withFakeQueueInteractions());

        $publish = Publish::query()->sole();
        self::assertSame([PublishTrigger::Auto, $this->editor->id, PublishStatus::Queued], [$publish->trigger, $publish->user_id, $publish->status]);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::PUBLISHER && $request['trigger'] === 'auto');
        self::assertNull(AutoPublishBurst::of($this->site->id));
    }

    public function test_content_already_live_is_not_published_again(): void
    {
        Queue::fake([AutoPublishSite::class]);
        $hash = QueryBus::execute(new ExportContentQuery($this->site->id))->payload['contentHash'];
        Publish::query()->create(['site_id' => $this->site->id, 'status' => PublishStatus::Success, 'content_hash' => $hash, 'started_at' => now(), 'finished_at' => now()]);
        // A draft changes nothing the export shows.
        CommandBus::dispatch(new SavePageCommand(null, ['title' => 'Idea', 'slug' => 'unpublished-idea', 'is_published' => false, 'blocks' => []], RevisionSource::Admin, $this->editor));
        $this->travel(4)->seconds();
        Http::fake();

        $this->runJob(new AutoPublishSite($this->site->id)->withFakeQueueInteractions());

        Http::assertNothingSent();
        self::assertSame(1, Publish::query()->count());
    }

    public function test_content_with_export_problems_is_not_published_and_the_editor_is_told(): void
    {
        Queue::fake([AutoPublishSite::class]);
        // The home page taken offline: the site has no home page to publish.
        $home = $this->site->defaultLocale()->value('home_page_id');
        CommandBus::dispatch(new SavePageCommand(is_numeric($home) ? (int) $home : 0, ['is_published' => false], RevisionSource::Admin, $this->editor));
        $this->travel(4)->seconds();
        Http::fake();

        $this->runJob(new AutoPublishSite($this->site->id)->withFakeQueueInteractions());

        Http::assertNothingSent();
        self::assertSame(0, Publish::query()->count());
        self::assertSame('Example Site was not published', $this->editor->notifications()->sole()->data['title'] ?? null);
    }

    public function test_an_unreachable_publisher_is_tried_again_and_then_reported(): void
    {
        Queue::fake([AutoPublishSite::class]);
        $this->edit('About us, edited');
        $other = User::factory()->create(['is_admin' => true]);
        Http::fake([self::PUBLISHER => Http::failedConnection()]);

        foreach (AutoPublishSite::BACKOFF as $delay) {
            $this->travel($delay + 4)->seconds();
            $job = new AutoPublishSite($this->site->id)->withFakeQueueInteractions();
            $this->runJob($job);
            $job->assertReleased($delay);
        }

        $this->travel(301)->seconds();
        $this->runJob(new AutoPublishSite($this->site->id)->withFakeQueueInteractions());

        self::assertSame(4, Publish::query()->where('status', PublishStatus::Failed)->count());
        self::assertNull(AutoPublishBurst::of($this->site->id));
        self::assertSame('Publishing Example Site failed', $other->notifications()->sole()->data['title'] ?? null);
    }

    public function test_the_result_of_a_build_notifies_the_editor_and_a_failure_the_administrators(): void
    {
        $live = Publish::query()->create(['site_id' => $this->site->id, 'user_id' => $this->editor->id, 'status' => PublishStatus::Queued, 'trigger' => PublishTrigger::Auto, 'started_at' => now()]);
        $failed = Publish::query()->create(['site_id' => $this->site->id, 'user_id' => null, 'status' => PublishStatus::Queued, 'trigger' => PublishTrigger::Auto, 'started_at' => now()]);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->withToken(Sites::CALLBACK_TOKEN)->postJson("/cms-api/v1/publishes/{$live->id}/status", ['result' => 'SUCCESS', 'release' => 'r1'])->assertOk();
        $this->withToken(Sites::CALLBACK_TOKEN)->postJson("/cms-api/v1/publishes/{$failed->id}/status", ['result' => 'FAILURE', 'message' => 'astro build failed'])->assertOk();

        // The editor is an administrator too: the live notice of their change, and the failure of the start build.
        self::assertEqualsCanonicalizing(['Example Site is live', 'Publishing Example Site failed'], $this->editor->notifications()->get()->map(static fn ($notification): mixed => $notification->data['title'] ?? null)->all());
        self::assertSame('Publishing Example Site failed', $admin->notifications()->sole()->data['title'] ?? null);
    }

    public function test_the_publisher_reports_its_start_build(): void
    {
        $this->withToken(Sites::CALLBACK_TOKEN)
            ->postJson('/cms-api/v1/publishes', ['trigger' => 'start', 'result' => 'SUCCESS', 'contentHash' => 'sha256:abc', 'release' => 'r20261207T120000Z-abc1234', 'message' => 'Built at start.'])
            ->assertCreated()
            ->assertJsonStructure(['publishId']);
        $this->withToken(Sites::EXPORT_TOKEN)->postJson('/cms-api/v1/publishes', ['trigger' => 'start', 'result' => 'SUCCESS'])->assertUnauthorized();
        $this->withToken(Sites::CALLBACK_TOKEN)->postJson('/cms-api/v1/publishes', ['trigger' => 'manual', 'result' => 'SUCCESS'])->assertUnprocessable();

        $publish = Publish::query()->sole();
        self::assertSame([PublishTrigger::Start, PublishStatus::Success, 'r20261207T120000Z-abc1234', $this->site->id], [$publish->trigger, $publish->status, $publish->release, $publish->site_id]);
    }

    public function test_the_publish_page_shows_the_state_and_offers_only_rebuild_now(): void
    {
        Publish::query()->create(['site_id' => $this->site->id, 'status' => PublishStatus::Success, 'trigger' => PublishTrigger::Auto, 'release' => 'r1', 'started_at' => now(), 'finished_at' => now()]);

        Livewire::test(PublishWebsite::class)
            ->assertActionHidden('publish')
            ->assertActionVisible('rebuild')
            ->assertSee('Live since')
            ->assertSee('release r1');
    }

    public function test_saving_a_published_page_says_it_is_publishing(): void
    {
        Queue::fake([AutoPublishSite::class]);
        $page = Page::query()->where('slug', 'about')->sole();

        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
            ->fillForm(['title' => 'About us, edited'])
            ->call('save')
            ->assertNotified('Saved. Publishing…');
    }

    private function edit(string $title, bool $published = true): void
    {
        $page = Page::query()->where('slug', 'about')->sole();
        CommandBus::dispatch(new SavePageCommand($page->id, ['title' => $title, 'is_published' => $published], RevisionSource::Admin, $this->editor));
    }

    private function runJob(AutoPublishSite $job): void
    {
        $job->handle(app(CurrentPublish::class), app(PublishNotifications::class));
    }
}
