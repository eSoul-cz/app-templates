<?php

declare(strict_types=1);

namespace Tests\Feature\Cms;

use App\Domain\Cms\SiteMode;
use App\Infrastructure\Models\Page;
use App\Infrastructure\Models\Site;
use App\Infrastructure\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InSiteMode;
use Tests\Support\PageFixtures;
use Tests\Support\Sites;
use Tests\TestCase;

/** The translation UX in the `scoped` site mode: a member sees nothing of the pages of another site (ADR-0011, ADR-0012). */
final class TranslationScopedTest extends TestCase
{
    use InSiteMode;

    #[Test]
    public function the_source_of_a_translation_on_another_site_is_not_shown(): void
    {
        $alpha = Sites::create('alpha', ['en', 'cs']);
        $beta = Sites::create('beta', ['en', 'cs']);
        $source = PageFixtures::page('about', 'Alpha only title', site: $alpha, blocks: [['type' => 'text', 'data' => ['body' => 'Alpha only text']]]);
        $czech = $this->translation($source, 'cs', $beta);
        $member = User::factory()->create();
        $member->sites()->attach($beta);

        $this->actingAs($member)->get("/admin/{$beta->key}/pages/{$czech->id}/edit")
            ->assertOk()
            ->assertDontSee('Alpha only title')
            ->assertDontSee('Alpha only text')
            ->assertDontSee('>Source<', false);
    }

    #[Test]
    public function the_source_on_the_same_site_is_shown(): void
    {
        $beta = Sites::create('beta', ['en', 'cs']);
        $source = PageFixtures::page('about', 'Beta title', site: $beta, blocks: [['type' => 'text', 'data' => ['body' => 'Beta text']]]);
        $czech = $this->translation($source, 'cs', $beta);
        $member = User::factory()->create();
        $member->sites()->attach($beta);

        $this->actingAs($member)->get("/admin/{$beta->key}/pages/{$czech->id}/edit")->assertOk()->assertSee('Beta title')->assertSee('Beta text');
    }

    #[Test]
    public function the_languages_column_does_not_count_pages_of_other_sites(): void
    {
        $alpha = Sites::create('alpha', ['en', 'cs']);
        $beta = Sites::create('beta', ['en', 'cs']);
        $source = PageFixtures::page('about', 'About', site: $beta);
        $this->translation($source, 'cs', $alpha);
        $member = User::factory()->create();
        $member->sites()->attach($beta);

        $this->actingAs($member)->get("/admin/{$beta->key}/pages")->assertOk()->assertSee('cs: falls back');
    }

    protected static function siteMode(): SiteMode
    {
        return SiteMode::Scoped;
    }

    private function translation(Page $source, string $locale, Site $site): Page
    {
        $translation = PageFixtures::page($source->slug, "Czech {$source->slug}", site: $site, locale: $locale);
        $translation->forceFill(['translation_key' => $source->translation_key])->saveQuietly();

        return $translation;
    }
}
