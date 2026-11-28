<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\LunarAi;

use App\Domain\CQRS\LunarAi\ProductTexts;
use App\Domain\LunarAi\InvalidProductChange;
use App\Domain\LunarAi\PendingChangeStatus;
use App\Infrastructure\Models\AiPendingChange;
use Esoul\Cqrs\Attributes\HandlesCommand;
use Esoul\Cqrs\Contracts\CommandHandlerInterface;
use Esoul\Cqrs\Contracts\CommandInterface;
use Illuminate\Database\ConnectionInterface;
use LogicException;
use Lunar\Models\Collection;
use Lunar\Models\Currency;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

#[HandlesCommand(ProposeProductChangeCommand::class)]
final readonly class ProposeProductChangeCommandHandler implements CommandHandlerInterface
{
    public const array TEXT_KEYS = ['name', 'description', 'meta_title', 'meta_description'];

    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return array{pending_change_id: int|null, changed: bool, lines: list<string>}
     *
     * @throws InvalidProductChange
     */
    public function handle(CommandInterface $command): array
    {
        if ( ! $command instanceof ProposeProductChangeCommand) {
            throw new LogicException('Unsupported command: ' . $command::class);
        }

        return $this->db->transaction(function () use ($command): array {
            $product = Product::query()->lockForUpdate()->find($command->productId) ?? throw new InvalidProductChange(['There is no product with this id.']);
            $pending = AiPendingChange::query()->where('product_id', $product->getKey())->where('status', PendingChangeStatus::Pending)->lockForUpdate()->first();
            $changes = $pending->changes ?? [];
            $problems = [];

            foreach ($command->texts as $key => $value) {
                $text = trim(strip_tags($value));
                $old = ProductTexts::read($product, $key);

                if ($key === 'name' && $text === '') {
                    $problems[] = 'The name cannot be empty.';
                } elseif (($old ?? '') === $text) {
                    unset($changes['texts'][$key]);
                } else {
                    $changes['texts'][$key] = ['old' => $old, 'new' => $text];
                }
            }

            if ($command->collectionIds !== null) {
                $new = array_values(array_unique($command->collectionIds));
                sort($new);
                $old = array_map(intval(...), $product->collections()->pluck('id')->all());
                sort($old);

                if (Collection::query()->whereIn('id', $new)->count() !== count($new)) {
                    $problems[] = 'A collection does not exist.';
                } elseif ($new === $old) {
                    unset($changes['collections']);
                } else {
                    $changes['collections'] = ['old' => $old, 'new' => $new];
                }
            }

            foreach ($command->prices as $proposal) {
                $variant = $this->variant($product, $proposal['variant_id'], $problems);
                $currency = isset($proposal['currency']) ? Currency::query()->where('code', strtoupper($proposal['currency']))->first() : Currency::getDefault();

                if ($proposal['price'] < 1) {
                    $problems[] = 'The price must be a whole number of minor units greater than zero.';
                } elseif ($currency === null) {
                    $problems[] = 'The currency does not exist in the shop.';
                } elseif ($variant !== null) {
                    $row = Price::query()->where('priceable_type', $variant->getMorphClass())->where('priceable_id', $variant->getKey())
                        ->where('currency_id', $currency->getKey())->whereNull('customer_group_id')->where('min_quantity', 1)->first();

                    if ($row === null) {
                        $problems[] = "Variant {$variant->getKey()} has no price in {$currency->code} to change.";

                        continue;
                    }

                    $key = $variant->getKey() . ':' . $currency->code;
                    $old = (int) $row->price->value;

                    if ($old === $proposal['price']) {
                        unset($changes['prices'][$key]);
                    } else {
                        $changes['prices'][$key] = ['variant_id' => (int) $variant->getKey(), 'currency' => $currency->code, 'decimal_places' => (int) $currency->decimal_places, 'old' => $old, 'new' => $proposal['price']];
                    }
                }
            }

            foreach ($command->stock as $proposal) {
                $variant = $this->variant($product, $proposal['variant_id'], $problems);

                if ($proposal['stock'] < 0) {
                    $problems[] = 'The stock must be zero or more.';
                } elseif ($variant !== null) {
                    $key = (string) $variant->getKey();

                    if ((int) $variant->stock === $proposal['stock']) {
                        unset($changes['stock'][$key]);
                    } else {
                        $changes['stock'][$key] = ['variant_id' => (int) $variant->getKey(), 'old' => (int) $variant->stock, 'new' => $proposal['stock']];
                    }
                }
            }

            if ($problems !== []) {
                throw new InvalidProductChange(array_values(array_unique($problems)));
            }

            $changes = array_filter($changes, static fn (mixed $group): bool => $group !== []);

            if ($changes === []) {
                $pending?->delete();

                return ['pending_change_id' => null, 'changed' => false, 'lines' => []];
            }

            $pending ??= new AiPendingChange(['product_id' => $product->getKey(), 'status' => PendingChangeStatus::Pending, 'author_id' => $command->authorId]);
            $pending->changes = $changes;
            $pending->save();

            return ['pending_change_id' => $pending->id, 'changed' => true, 'lines' => $pending->lines()];
        });
    }

    /** @param  list<string>  $problems */
    private function variant(Product $product, int $id, array &$problems): ?ProductVariant
    {
        $variant = $product->variants()->whereKey($id)->first();

        $variant === null && $problems[] = "Variant {$id} does not belong to this product.";

        return $variant;
    }
}
