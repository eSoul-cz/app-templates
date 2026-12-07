<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Domain\Cms\RevisionSource;
use App\Domain\CQRS\Command\Cms\SavePageCommand;
use App\Infrastructure\Filament\Resources\Pages\Pages\EditPage;
use App\Infrastructure\Filament\Resources\Pages\Pages\ListPages;
use App\Infrastructure\Filament\Resources\SharedBlocks\Pages\EditSharedBlock;
use App\Infrastructure\Filament\Resources\SiteSettings\Pages\EditSiteSetting;
use App\Infrastructure\Filament\Translations\Translations;
use App\Infrastructure\Filament\Translations\TranslationState;
use App\Infrastructure\Models\Page;
use App\Infrastructure\Models\SharedBlock;
use App\Infrastructure\Models\Site;
use App\Infrastructure\Models\SiteSetting;
use App\Infrastructure\Models\User;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Livewire\Livewire;
use Tests\Support\PageFixtures;
use Tests\Support\Sites;
use Tests\TestCase;

/** The translation UX of the admin (ADR-0012 Decision 5): switcher, Translate to …, source panel, status, settings tabs. */
final class TranslationAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_with_one_language_the_page_has_no_language_switcher(): void
    {
        $page = PageFixtures::page('about', 'About');

        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
            ->assertActionDoesNotExist('language_en')
            ->assertDontSee('Translate to');
        $this->get('/admin/pages')->assertOk()->assertDontSee('en: translated');
    }

    public function test_translate_to_creates_an_unpublished_copy_in_the_language_and_opens_it(): void
    {
        $site = Sites::create('main', ['en', 'cs']);
        $page = PageFixtures::page('about', 'About', site: $site, sort: 4);

        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
            ->assertActionExists('language_en')
            ->assertActionHasLabel('language_cs', 'Translate to Czech (falls back)')
            ->callAction('language_cs')
            ->assertRedirect();

        $translation = Page::query()->where('locale', 'cs')->sole();
        self::assertSame($page->translation_key, $translation->translation_key);
        self::assertSame(['About', 'about', false], [$translation->title, $translation->slug, $translation->is_published]);
        self::assertSame($page->blocks, $translation->blocks);
        self::assertSame([$site->id], $translation->siteIds());
        self::assertSame(4, $translation->sites()->firstOrFail()->placementSort());
    }

    public function test_a_language_with_a_page_of_the_slug_gets_a_suffixed_slug(): void
    {
        $site = Sites::create('main', ['en', 'cs']);
        $page = PageFixtures::page('about', 'About', site: $site);
        PageFixtures::page('about', 'O nás', site: $site, locale: 'cs');

        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])->callAction('language_cs');

        self::assertSame('about-cs', Page::query()->where('locale', 'cs')->where('translation_key', $page->translation_key)->sole()->slug);
    }

    public function test_the_states_of_a_page_in_the_languages_of_its_site(): void
    {
        $site = Sites::create('main', ['en', 'cs', 'de']);
        $source = PageFixtures::page('about', 'About', site: $site);
        $czech = $this->translation($source, 'cs', $site);

        self::assertSame(
            ['en' => TranslationState::Translated, 'cs' => TranslationState::Translated, 'de' => TranslationState::FallsBack],
            Translations::of($source)->states(),
        );

        $this->travel(1)->hours();
        CommandBus::dispatch(new SavePageCommand($source->id, ['title' => 'About us'], RevisionSource::Admin, null));
        CommandBus::dispatch(new SavePageCommand($source->id, ['offer_in_other_locales' => false], RevisionSource::Admin, null));

        self::assertSame(
            ['en' => TranslationState::Translated, 'cs' => TranslationState::Outdated, 'de' => TranslationState::NotOffered],
            Translations::of($czech->refresh())->states(),
        );

        $orphan = PageFixtures::page('jen-cesky', 'Jen česky', site: $site, locale: 'cs');
        self::assertSame(TranslationState::Missing, Translations::of($orphan)->state('de'));
    }

    public function test_the_page_list_shows_the_states_and_filters_the_pages_that_need_a_translation(): void
    {
        $site = Sites::create('main', ['en', 'cs']);
        $fallsBack = PageFixtures::page('contact', 'Contact', site: $site);
        $outdated = PageFixtures::page('about', 'About', site: $site);
        $this->translation($outdated, 'cs', $site);
        $done = PageFixtures::page('team', 'Team', site: $site);
        $this->translation($done, 'cs', $site);
        $this->travel(1)->hours();
        CommandBus::dispatch(new SavePageCommand($outdated->id, ['title' => 'About us'], RevisionSource::Admin, null));

        $this->get('/admin/pages')->assertOk()->assertSee('cs: falls back')->assertSee('cs: outdated');

        Livewire::test(ListPages::class)
            ->filterTable('needs_translation', 'cs')
            ->assertCanSeeTableRecords([$fallsBack, $outdated->refresh()])
            ->assertCanNotSeeTableRecords([$done]);
    }

    public function test_a_translation_shows_its_source_beside_the_form(): void
    {
        $site = Sites::create('main', ['en', 'cs']);
        $source = PageFixtures::page('about', 'About', site: $site, blocks: [['type' => 'text', 'data' => ['body' => 'We bake bread.']]]);
        $czech = $this->translation($source, 'cs', $site);

        Livewire::test(EditPage::class, ['record' => $czech->getRouteKey()])->assertSee('Source')->assertSee('We bake bread.');
        Livewire::test(EditPage::class, ['record' => $source->getRouteKey()])->assertDontSee('We bake bread.', false);
    }

    public function test_a_shared_block_is_translated_from_its_switcher(): void
    {
        Sites::create('main', ['en', 'cs']);
        $block = SharedBlock::query()->create(['name' => 'Contact', 'locale' => 'en', 'blocks' => [['type' => 'text', 'data' => ['body' => 'Call us.']]]]);

        Livewire::test(EditSharedBlock::class, ['record' => $block->getRouteKey()])
            ->assertActionHasLabel('language_cs', 'Translate to Czech (falls back)')
            ->callAction('language_cs')
            ->assertRedirect();

        $czech = SharedBlock::query()->where('locale', 'cs')->sole();
        self::assertSame([$block->translation_key, $block->blocks], [$czech->translation_key, $czech->blocks]);
        $this->get('/admin/shared-blocks')->assertOk()->assertSee('cs: translated');
    }

    public function test_the_settings_have_a_tab_per_language_saved_to_its_row(): void
    {
        $site = Sites::create('main', ['en', 'cs']);
        $default = SiteSetting::query()->where('site_id', $site->id)->where('locale', 'en')->sole();
        $default->update(['site_name' => 'Bakery', 'footer_text' => 'Fresh every day']);

        Livewire::test(EditSiteSetting::class, ['record' => $default->getRouteKey()])
            ->assertSee('Czech')
            ->assertSee('Fresh every day')
            ->fillForm(['site_name' => 'Bakery Ltd', 'locales' => ['cs' => ['site_name' => 'Pekárna', 'footer_text' => null]]])
            ->call('save')
            ->assertHasNoFormErrors();

        self::assertSame('Bakery Ltd', $default->refresh()->site_name);
        $czech = SiteSetting::query()->where('site_id', $site->id)->where('locale', 'cs')->sole();
        self::assertSame(['Pekárna', null], [$czech->site_name, $czech->footer_text]);
    }

    private function translation(Page $source, string $locale, Site $site): Page
    {
        $translation = PageFixtures::page($source->slug, "{$source->title} ({$locale})", site: $site, locale: $locale);
        $translation->forceFill(['translation_key' => $source->translation_key])->saveQuietly();

        return $translation;
    }
}
