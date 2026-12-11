<?php

declare(strict_types=1);

namespace App\Infrastructure\Localization;

use App\Domain\Localization\Locale;
use App\Domain\Localization\SupportedLocales;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * The shared Inertia prop `locale`: the locale of the page in the three spellings, the default, the supported locales (for the language
 * switch) and the `hreflang` alternates of a localized page. The frontend follows this prop and never decides the locale itself.
 */
final readonly class LocaleProps
{
    public function __construct(private SupportedLocales $locales, private LocalizedRoutes $routes) {}

    /**
     * @return array{
     *     catalog: string,
     *     browser: string,
     *     default: string,
     *     supported: list<array{catalog: string, browser: string, segment: string}>,
     *     alternates: list<array{hreflang: string, url: string}>
     * }
     */
    public function for(Request $request): array
    {
        $current = $this->routes->current();
        $route = $request->route();

        return [
            'catalog' => $current->code,
            'browser' => $current->bcp47,
            'default' => $this->locales->default->code,
            'supported' => array_map(
                static fn (Locale $locale): array => ['catalog' => $locale->code, 'browser' => $locale->bcp47, 'segment' => $locale->segment],
                $this->locales->all,
            ),
            'alternates' => $route instanceof Route ? $this->routes->alternates($route) : [],
        ];
    }
}
