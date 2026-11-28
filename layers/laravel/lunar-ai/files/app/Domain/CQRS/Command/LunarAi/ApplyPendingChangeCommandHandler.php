<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\LunarAi;

use App\Domain\CQRS\LunarAi\ProductTexts;
use App\Domain\LunarAi\InvalidProductChange;
use App\Domain\LunarAi\PendingChangeStatus;
use App\Domain\LunarAi\StalePendingChange;
use App\Domain\Providers\LunarAiServiceProvider;
use App\Infrastructure\Models\AiPendingChange;
use Esoul\Cqrs\Attributes\HandlesCommand;
use Esoul\Cqrs\Contracts\CommandHandlerInterface;
use Esoul\Cqrs\Contracts\CommandInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

#[HandlesCommand(ApplyPendingChangeCommand::class)]
final readonly class ApplyPendingChangeCommandHandler implements CommandHandlerInterface
{
    public function __construct(private ConnectionInterface $db, private Filesystems $disks) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidProductChange
     * @throws StalePendingChange
     */
    public function handle(CommandInterface $command): bool
    {
        if ( ! $command instanceof ApplyPendingChangeCommand) {
            throw new LogicException('Unsupported command: ' . $command::class);
        }

        if ( ! Gate::forUser($command->actingUser)->allows(LunarAiServiceProvider::APPROVE_ABILITY)) {
            throw new AuthorizationException('Only staff who manage the catalogue decide a change of an assistant.');
        }

        $paths = $this->db->transaction(function () use ($command): array {
            $change = AiPendingChange::query()->lockForUpdate()->find($command->changeId);

            if ($change === null || $change->status !== PendingChangeStatus::Pending) {
                throw new InvalidProductChange(['This change is not waiting for a decision.']);
            }

            $product = Product::query()->lockForUpdate()->find($change->product_id) ?? throw new InvalidProductChange(['The product no longer exists.']);
            $this->assertShopUnchanged($change, $product);

            foreach ($change->entries('texts') as $key => $entry) {
                ProductTexts::write($product, (string) $key, is_string($entry['new'] ?? null) ? $entry['new'] : '');
            }

            $product->save();

            $collections = $change->entries('collections');

            if (is_array($collections['new'] ?? null)) {
                $product->collections()->sync($collections['new']);
            }

            foreach ($change->entries('prices') as $entry) {
                $this->price($product, $entry)->update(['price' => $entry['new']]);
            }

            foreach ($change->entries('stock') as $entry) {
                ProductVariant::query()->whereKey($entry['variant_id'])->where('product_id', $product->getKey())->update(['stock' => $entry['new']]);
            }

            $paths = [];
            $images = $change->payload['images'] ?? [];

            foreach (is_array($images) ? $images : [] as $image) {
                $path = StoreProductImageCommandHandler::PENDING_DIRECTORY . '/' . (is_array($image) && is_string($image['name'] ?? null) ? $image['name'] : '');
                $product->addMedia($this->disks->disk('local')->path($path))->preservingOriginal()->toMediaCollection(config()->string('lunar.media.collection'));
                $paths[] = $path;
            }

            $change->forceFill(['status' => PendingChangeStatus::Applied, 'decided_by_id' => $command->actingUser->getAuthIdentifier(), 'decided_at' => now()])->save();

            return $paths;
        });

        $this->disks->disk('local')->delete($paths);

        return true;
    }

    /** The assistant saw the shop as it was; a price or stock that changed since is not overwritten by a stale number. */
    private function assertShopUnchanged(AiPendingChange $change, Product $product): void
    {
        $problems = [];

        foreach ($change->entries('prices') as $entry) {
            $live = $this->price($product, $entry)->price->value;

            $live !== $entry['old'] && $problems[] = "The price of variant {$entry['variant_id']} is now {$live}, the assistant saw {$entry['old']}.";
        }

        foreach ($change->entries('stock') as $entry) {
            $live = (int) ProductVariant::query()->whereKey($entry['variant_id'])->where('product_id', $product->getKey())->value('stock');

            $live !== $entry['old'] && $problems[] = "The stock of variant {$entry['variant_id']} is now {$live}, the assistant saw {$entry['old']}.";
        }

        if ($problems !== []) {
            throw new StalePendingChange([...$problems, 'Nothing was applied. Discard this change and ask the assistant to propose it again.']);
        }
    }

    /** @param  array<string, mixed>  $entry */
    private function price(Product $product, array $entry): Price
    {
        $variant = ProductVariant::query()->whereKey($entry['variant_id'])->where('product_id', $product->getKey())->first();
        $currencyId = \Lunar\Models\Currency::query()->where('code', $entry['currency'])->value('id');

        return ($variant === null || $currencyId === null ? null : Price::query()->where('priceable_type', $variant->getMorphClass())->where('priceable_id', $variant->getKey())
            ->where('currency_id', $currencyId)->whereNull('customer_group_id')->where('min_quantity', 1)->first())
            ?? throw new StalePendingChange(["The price of variant {$entry['variant_id']} no longer exists."]);
    }
}
