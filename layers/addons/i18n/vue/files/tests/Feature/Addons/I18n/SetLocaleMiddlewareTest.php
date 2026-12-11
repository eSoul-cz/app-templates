<?php

declare(strict_types=1);

namespace Tests\Feature\Addons\I18n;

use App\Infrastructure\Http\Middleware\HandleInertiaRequests;
use App\Infrastructure\Http\Middleware\SetLocale;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class SetLocaleMiddlewareTest extends TestCase
{
    use LocalizedPages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->localizedPages();

        // The pages of the project vary by variant; the tests only need Inertia's response, not a component file.
        config(['inertia.testing.ensure_pages_exist' => false]);

        Route::middleware('web')->group(static function (): void {
            Route::localized(static function (): void {
                Route::inertia('fixture/inertia', 'Welcome')->name('fixture.inertia');
            });
        });
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    public function test_the_middleware_runs_before_the_inertia_middleware(): void
    {
        $web = $this->app->make(Kernel::class)->getMiddlewareGroups()['web'];

        $locale = array_search(SetLocale::class, $web, true);
        $inertia = array_search(HandleInertiaRequests::class, $web, true);

        self::assertIsInt($locale);
        self::assertIsInt($inertia);
        self::assertLessThan($inertia, $locale);
    }

    public function test_the_shared_locale_prop_names_the_locale_of_the_url(): void
    {
        $this->get('/en/fixture/inertia')->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('Welcome')
                ->where('locale.catalog', 'en_US')
                ->where('locale.browser', 'en-US')
                ->where('locale.default', 'cs_CZ')
                ->has('locale.supported', 2)
                ->where('locale.supported.1', ['catalog' => 'en_US', 'browser' => 'en-US', 'segment' => 'en']),
        );

        $this->get('/fixture/inertia')->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('locale.catalog', 'cs_CZ')
                ->where('locale.browser', 'cs-CZ'),
        );
    }

    public function test_a_localized_page_lists_its_hreflang_alternates_with_absolute_urls(): void
    {
        $alternates = [
            ['hreflang' => 'cs-CZ', 'url' => url('/fixture/inertia')],
            ['hreflang' => 'en-US', 'url' => url('/en/fixture/inertia')],
            ['hreflang' => 'x-default', 'url' => url('/fixture/inertia')],
        ];

        $this->get('/fixture/inertia')->assertInertia(fn (AssertableInertia $page) => $page->where('locale.alternates', $alternates));
        $this->get('/en/fixture/inertia')->assertInertia(fn (AssertableInertia $page) => $page->where('locale.alternates', $alternates));
    }
}
