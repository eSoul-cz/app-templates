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
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

final class CreateSharedBlock extends CreateRecord
{
    /** The shared block this one translates (`?translate=<id>&language=<code>`, from "Translate to …"): nothing is saved before the form is. */
    #[Locked]
    #[Url(as: 'translate')]
    public ?int $translateSource = null;

    #[Locked]
    #[Url(as: 'language')]
    public ?string $translateLanguage = null;

    protected static string $resource = SharedBlockResource::class;

    protected function fillForm(): void
    {
        $this->callHook('beforeFill');

        // Without a source the form takes its defaults (fill(null)); an array, even empty, skips them.
        $source = $this->source();
        $this->form->fill($source === null ? null : array_filter([
            'name' => $source->name,
            'locale' => $this->translateLanguage,
            'blocks' => $source->blocks ?? [],
        ], static fn (mixed $value): bool => $value !== null));

        $this->callHook('afterFill');
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();
        // With one language the field is hidden: the block is in the default language of the sites.
        // The new variant joins the translations of the source: saving restores a deleted variant of that language.
        $source = $this->source();

        if ($source !== null) {
            $data['translation_key'] = $source->translation_key;
        }

        $data['locale'] ??= SiteLocale::query()->where('position', 0)->orderBy('site_id')->value('locale') ?? CmsSettings::contentLocale();

        try {
            $id = CommandBus::dispatch(new SaveSharedBlockCommand(null, $data, $user instanceof User ? $user : null));
        } catch (InvalidSharedBlock $invalid) {
            Notification::make()->danger()->title('The shared block is not valid')->body(implode("\n", $invalid->problems))->persistent()->send();

            throw new Halt();
        }

        return SharedBlock::query()->findOrFail($id);
    }

    private function source(): ?SharedBlock
    {
        return $this->translateSource === null ? null : SharedBlock::query()->find($this->translateSource);
    }
}
