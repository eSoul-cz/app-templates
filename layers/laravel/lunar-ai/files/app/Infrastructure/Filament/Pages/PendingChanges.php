<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Pages;

use App\Domain\CQRS\Command\LunarAi\ApplyPendingChangeCommand;
use App\Domain\CQRS\Command\LunarAi\DiscardPendingChangeCommand;
use App\Domain\CQRS\LunarAi\ProductTexts;
use App\Domain\LunarAi\InvalidProductChange;
use App\Domain\LunarAi\PendingChangeStatus;
use App\Domain\LunarAi\StalePendingChange;
use App\Domain\Providers\LunarAiServiceProvider;
use App\Infrastructure\Models\AiPendingChange;
use BackedEnum;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

/**
 * "Změny od asistenta ke schválení": what an assistant proposed to the catalogue, with the old and the new values. Apply and Discard
 * only present the commands; who may decide, the transaction, the stale check and the record of the approver are the commands'.
 */
final class PendingChanges extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 89;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'ai-pending-changes';
    }

    public static function getNavigationLabel(): string
    {
        return 'Změny od asistenta ke schválení';
    }

    public function getTitle(): string
    {
        return 'Změny od asistenta ke schválení';
    }

    public static function canAccess(): bool
    {
        $user = auth()->guard('staff')->user();

        return $user !== null && Gate::forUser($user)->allows(LunarAiServiceProvider::APPROVE_ABILITY);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AiPendingChange::query()->with(['product', 'author', 'decidedBy']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('product_id')->label('Produkt')->state(fn (AiPendingChange $record): string => (ProductTexts::read($record->product ?? throw new \LogicException('No product.'), 'name') ?? '') . ' (#' . $record->product_id . ')'),
                TextColumn::make('changes')->label('Změny (stará -> nová hodnota)')->state(fn (AiPendingChange $record): array => $record->lines())->listWithLineBreaks()->bulleted(),
                TextColumn::make('author.name')->label('Navrhl (účet asistenta)')->state(fn (AiPendingChange $record): string => (string) $record->author?->getAttribute('name')),
                TextColumn::make('status')->label('Stav')->badge(),
                TextColumn::make('created_at')->label('Vytvořeno')->dateTime('Y-m-d H:i'),
                TextColumn::make('decidedBy')->label('Rozhodl')->state(fn (AiPendingChange $record): ?string => $record->decidedBy?->getAttribute('name')),
            ])
            ->filters([SelectFilter::make('status')->label('Stav')->options(array_column(PendingChangeStatus::cases(), 'value', 'value'))->default(PendingChangeStatus::Pending->value)])
            ->recordActions([
                Action::make('apply')->label('Schválit')->icon(Heroicon::OutlinedCheck)->color('success')->requiresConfirmation()
                    ->visible(fn (AiPendingChange $record): bool => $record->status === PendingChangeStatus::Pending)
                    ->action(fn (AiPendingChange $record) => $this->decide(new ApplyPendingChangeCommand($this->user(), $record->id), 'Změna byla schválena a použita.')),
                Action::make('discard')->label('Zahodit')->icon(Heroicon::OutlinedXCircle)->color('danger')->requiresConfirmation()
                    ->visible(fn (AiPendingChange $record): bool => $record->status === PendingChangeStatus::Pending)
                    ->action(fn (AiPendingChange $record) => $this->decide(new DiscardPendingChangeCommand($this->user(), $record->id), 'Změna byla zahozena.')),
            ])
            ->emptyStateHeading('Žádné změny od asistenta');
    }

    private function decide(ApplyPendingChangeCommand|DiscardPendingChangeCommand $command, string $done): void
    {
        try {
            CommandBus::dispatch($command);
        } catch (StalePendingChange|InvalidProductChange $problem) {
            Notification::make()->danger()->title('Změna nebyla provedena')->body(implode(' ', $problem->problems))->send();

            return;
        }

        Notification::make()->success()->title($done)->send();
    }

    private function user(): \Illuminate\Contracts\Auth\Authenticatable
    {
        return auth()->guard('staff')->user() ?? abort(403);
    }
}
