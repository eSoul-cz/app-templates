<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Moves an installation from before the site model onto its site: site 1 gets the key CMS_SITE_KEY (default: the application
 * name, slugged) and one language, CMS_CONTENT_LOCALE (default: APP_LOCALE), whose home page is the old `is_home` page. It
 * gets the existing settings row, every page (with its `sort`), the publishes and the form submissions, and every
 * administrator becomes its member. Every page gets that language and a translation key of its own. On a clean database it
 * creates nothing: `php artisan cms:site:create <key>` does.
 *
 * Then `is_home` and `sort` leave `pages` (the home is a property of a site's language, the order one of the page on a site),
 * and a slug is no longer unique across the database but per site and language (checked by `PageContent`).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tables = ['pages', 'site_settings', 'publishes', 'form_submissions'];

        if (array_filter($tables, static fn (string $table): bool => DB::table($table)->exists()) !== []) {
            $this->createSiteOne();
        }

        Schema::table('site_settings', function (Blueprint $table): void {
            $table->foreignId('site_id')->nullable(false)->change();
            $table->string('locale', 12)->nullable(false)->change();
            $table->unique(['site_id', 'locale']);
        });

        Schema::table('publishes', function (Blueprint $table): void {
            $table->foreignId('site_id')->nullable(false)->change();
        });

        Schema::table('pages', function (Blueprint $table): void {
            $table->string('locale', 12)->nullable(false)->change();
            $table->uuid('translation_key')->nullable(false)->change();
            $table->unique(['translation_key', 'locale']);
            $table->dropUnique(['slug']);
            $table->index('slug');
        });

        Schema::table('pages', function (Blueprint $table): void {
            $table->dropColumn(['is_home', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table): void {
            $table->boolean('is_home')->default(false);
            $table->unsignedInteger('sort')->default(0);
        });

        // The first site's order and default home page go back to the pages; a page on no site keeps 0 and false.
        $site = DB::table('sites')->orderBy('id')->first();

        if ($site !== null) {
            DB::table('page_site')->where('site_id', $site->id)->orderBy('page_id')->each(static function (object $row): void {
                DB::table('pages')->where('id', $row->page_id)->update(['sort' => $row->sort]);
            });
            $home = DB::table('site_locales')->where('site_id', $site->id)->where('position', 0)->value('home_page_id');
            DB::table('pages')->where('id', $home)->update(['is_home' => true]);
        }

        Schema::table('pages', function (Blueprint $table): void {
            $table->dropUnique(['translation_key', 'locale']);
            $table->dropIndex(['slug']);
            $table->unique('slug');
            $table->string('locale', 12)->nullable()->change();
            $table->uuid('translation_key')->nullable()->change();
        });

        Schema::table('publishes', function (Blueprint $table): void {
            $table->foreignId('site_id')->nullable()->change();
        });

        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropUnique(['site_id', 'locale']);
            $table->foreignId('site_id')->nullable()->change();
            $table->string('locale', 12)->nullable()->change();
        });
    }

    private function createSiteOne(): void
    {
        $settings = DB::table('site_settings')->orderBy('id')->first();
        $origins = array_values(array_filter((array) config('cms.forms.allowed_origins', []), is_string(...)));
        $key = Str::limit(Str::slug((string) (config('cms.site_key') ?: config('app.name'))), 40, '') ?: 'site';
        $locale = $this->locale();
        $name = is_object($settings) && is_string($settings->site_name) && $settings->site_name !== '' ? $settings->site_name : (string) config('app.name');
        $now = now();

        $siteId = DB::table('sites')->insertGetId([
            'key' => $key,
            'name' => $name,
            // The site's origin was the first allowed form origin; without one the application's URL is a placeholder to correct in the admin.
            'url' => rtrim($origins[0] ?? (string) config('app.url'), '/'),
            'extra_origins' => count($origins) > 1 ? json_encode(array_slice($origins, 1), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('site_locales')->insert([
            'site_id' => $siteId,
            'locale' => $locale,
            'position' => 0,
            'home_page_id' => DB::table('pages')->where('is_home', true)->orderByRaw('deleted_at is not null')->orderBy('id')->value('id'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // `SiteSetting::current()` read the first row; any other row was never used.
        if (is_object($settings)) {
            DB::table('site_settings')->where('id', $settings->id)->update(['site_id' => $siteId, 'locale' => $locale]);
            DB::table('site_settings')->whereNull('site_id')->delete();
        } else {
            DB::table('site_settings')->insert(['site_id' => $siteId, 'locale' => $locale, 'site_name' => $name, 'created_at' => $now, 'updated_at' => $now]);
        }

        DB::table('pages')->orderBy('id')->select(['id', 'sort'])->chunk(500, static function ($pages) use ($siteId, $locale): void {
            DB::table('page_site')->insert($pages->map(static fn (object $page): array => [
                'page_id' => $page->id,
                'site_id' => $siteId,
                'sort' => $page->sort,
                'in_menu' => true,
            ])->all());

            foreach ($pages as $page) {
                DB::table('pages')->where('id', $page->id)->update(['locale' => $locale, 'translation_key' => (string) Str::uuid()]);
            }
        });

        DB::table('publishes')->update(['site_id' => $siteId]);
        DB::table('form_submissions')->update(['site_id' => $siteId]);

        DB::table('site_user')->insertUsing(
            ['site_id', 'user_id'],
            DB::table('users')->where('is_admin', true)->select([DB::raw((int) $siteId), 'id']),
        );
    }

    /** CMS_CONTENT_LOCALE, else APP_LOCALE, as a content language code (`en_US` becomes `en-us`). */
    private function locale(): string
    {
        $locale = strtolower(str_replace('_', '-', (string) (config('cms.content_locale') ?: config('app.locale'))));

        if (preg_match('/^[a-z]{2}(-[a-z]{2})?$/', $locale) !== 1) {
            throw new \RuntimeException("The content language \"{$locale}\" is not a language code (cs, en, de-at): set CMS_CONTENT_LOCALE.");
        }

        return $locale;
    }
};
