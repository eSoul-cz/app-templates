<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Resources\SiteSettings;

use App\Application\Contract\Cms\PublicMediaStore;
use App\Infrastructure\Filament\CmsAdmin;
use App\Infrastructure\Filament\Resources\SiteSettings\Pages\EditSiteSetting;
use App\Infrastructure\Filament\Resources\SiteSettings\Pages\ListSiteSettings;
use App\Infrastructure\Models\SiteLocale;
use App\Infrastructure\Models\SiteSetting;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The settings of each site and language. In the `shared` site mode administrators edit the settings of every site; in the
 * `scoped` mode the members of a site edit its settings. An empty field of another language than the default falls back to
 * the default language's value. With one row the list opens it directly.
 */
final class SiteSettingResource extends Resource
{
    protected static ?string $model = SiteSetting::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'site settings';

    protected static ?string $pluralModelLabel = 'Site settings';

    public static function canAccess(): bool
    {
        return CmsAdmin::isScoped() || CmsAdmin::isAdministrator();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        $default = static fn (?SiteSetting $record, string $field): ?string => self::defaultValue($record, $field);

        return $schema->components([
            TextInput::make('site_name')
                ->required(static fn (?SiteSetting $record): bool => self::isDefault($record))
                ->maxLength(255)
                ->placeholder(static fn (?SiteSetting $record): ?string => $default($record, 'site_name'))
                // The column is not nullable: an empty name of another language falls back to the default one.
                ->dehydrateStateUsing(static fn (?string $state): string => $state ?? ''),
            Textarea::make('description')->rows(2)->maxLength(300)->helperText('Default meta description.')
                ->placeholder(static fn (?SiteSetting $record): ?string => $default($record, 'description')),
            TextInput::make('contact_email')->email()->maxLength(255)
                ->placeholder(static fn (?SiteSetting $record): ?string => $default($record, 'contact_email')),
            Textarea::make('form_recipients')
                ->label('Form recipients')
                ->rows(2)
                ->maxLength(1000)
                ->helperText('E-mail addresses (comma separated) that receive the submissions of this site\'s forms. Empty: the contact e-mail, else CMS_FORMS_RECIPIENTS.')
                ->visible(static fn (?SiteSetting $record): bool => self::isDefault($record)),
            Textarea::make('footer_text')->rows(2)->maxLength(500)
                ->placeholder(static fn (?SiteSetting $record): ?string => $default($record, 'footer_text')),
            FileUpload::make('og_image')
                ->label('Social image')
                ->helperText('Open Graph image used when sharing the site (1200 x 630 px recommended).')
                ->disk(PublicMediaStore::MEDIA_DISK)
                ->directory('images')
                ->visibility('public')
                ->image()
                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp', 'image/avif'])
                ->maxSize(10240),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('site.name')->label('Site')->sortable(),
                TextColumn::make('locale')->label('Language')->visible(static fn (): bool => CmsAdmin::isMultilingual()),
                TextColumn::make('site_name')->label('Site name')->placeholder('(default language)'),
            ])
            ->recordActions([EditAction::make()]);
    }

    /** @return Builder<SiteSetting> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<SiteSetting> $query */
        $query = parent::getEloquentQuery();
        $language = SiteLocale::query()->whereColumn('site_locales.site_id', 'site_settings.site_id')->whereColumn('site_locales.locale', 'site_settings.locale');

        // The languages the sites have (a removed language keeps its row, hidden), in their order.
        return CmsAdmin::scopeBySiteId($query)
            ->whereExists((clone $language)->getQuery())
            ->orderBy('site_id')
            ->orderBy((clone $language)->select('position')->limit(1))
            ->with('site');
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return [
            'index' => ListSiteSettings::route('/'),
            'edit' => EditSiteSetting::route('/{record}/edit'),
        ];
    }

    private static function isDefault(?SiteSetting $record): bool
    {
        return $record === null || $record->site->locales()->where('position', 0)->value('locale') === $record->locale;
    }

    private static function defaultValue(?SiteSetting $record, string $field): ?string
    {
        if ($record === null || self::isDefault($record)) {
            return null;
        }

        $default = SiteSetting::query()
            ->where('site_id', $record->site_id)
            ->whereIn('locale', $record->site->locales()->where('position', 0)->select('locale'))
            ->first();
        $value = $default?->getAttribute($field);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
