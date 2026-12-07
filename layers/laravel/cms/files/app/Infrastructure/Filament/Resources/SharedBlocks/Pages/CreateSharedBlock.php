<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Resources\SharedBlocks\Pages;

use App\Application\Cms\CmsSettings;
use App\Domain\Cms\InvalidSharedBlock;
use App\Domain\CQRS\Command\Cms\SaveSharedBlockCommand;
use App\Infrastructure\Filament\Resources\SharedBlocks\SharedBlockResource;
use App\Infrastructure\Models\SharedBlock;
use App\Infrastructure\Models\SiteLocale;
use App\Infrastructure\Models\User;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

final class CreateSharedBlock extends CreateRecord
{
    protected static string $resource = SharedBlockResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();
        // With one language the field is hidden: the block is in the default language of the sites.
        $data['locale'] ??= SiteLocale::query()->where('position', 0)->orderBy('site_id')->value('locale') ?? CmsSettings::contentLocale();

        try {
            $id = CommandBus::dispatch(new SaveSharedBlockCommand(null, $data, $user instanceof User ? $user : null));
        } catch (InvalidSharedBlock $invalid) {
            Notification::make()->danger()->title('The shared block is not valid')->body(implode("\n", $invalid->problems))->persistent()->send();

            throw new Halt();
        }

        return SharedBlock::query()->findOrFail($id);
    }
}
