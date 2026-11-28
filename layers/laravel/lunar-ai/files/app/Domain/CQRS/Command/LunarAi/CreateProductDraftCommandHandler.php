<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\LunarAi;

use App\Domain\CQRS\LunarAi\ProductTexts;
use App\Domain\LunarAi\InvalidProductChange;
use Esoul\Cqrs\Attributes\HandlesCommand;
use Esoul\Cqrs\Contracts\CommandHandlerInterface;
use Esoul\Cqrs\Contracts\CommandInterface;
use Illuminate\Database\ConnectionInterface;
use LogicException;
use Lunar\Models\Collection;
use Lunar\Models\Currency;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductType;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;

#[HandlesCommand(CreateProductDraftCommand::class)]
final readonly class CreateProductDraftCommandHandler implements CommandHandlerInterface
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return array{product_id: int, variant_id: int}
     *
     * @throws InvalidProductChange
     */
    public function handle(CommandInterface $command): array
    {
        if ( ! $command instanceof CreateProductDraftCommand) {
            throw new LogicException('Unsupported command: ' . $command::class);
        }

        $name = trim(strip_tags($command->name));
        $problems = [];
        $type = ProductType::query()->orderBy('id')->first();
        $currency = Currency::getDefault();
        $taxClass = TaxClass::getDefault();
        $collectionIds = array_values(array_unique($command->collectionIds));

        $name === '' && $problems[] = 'The name is empty.';
        $command->price < 1 && $problems[] = 'The price must be a whole number of minor units greater than zero.';
        $command->stock < 0 && $problems[] = 'The stock must be zero or more.';
        $type === null && $problems[] = 'The shop has no product type yet; a person creates one in the admin first.';
        $currency === null && $problems[] = 'The shop has no default currency.';
        $taxClass === null && $problems[] = 'The shop has no default tax class.';
        ProductVariant::query()->where('sku', $command->sku)->exists() && $problems[] = "The SKU {$command->sku} is already used.";
        $collectionIds !== [] && Collection::query()->whereIn('id', $collectionIds)->count() !== count($collectionIds) && $problems[] = 'A collection does not exist.';

        if ($problems !== [] || $type === null || $currency === null || $taxClass === null) {
            throw new InvalidProductChange($problems);
        }

        return $this->db->transaction(function () use ($command, $name, $type, $currency, $taxClass, $collectionIds): array {
            // `draft` is what keeps it out of the shop: Product::status('published') is what a shop page lists.
            $product = new Product(['product_type_id' => $type->getKey(), 'status' => 'draft']);
            ProductTexts::write($product, 'name', $name);

            foreach (['description' => $command->description, 'meta_title' => $command->metaTitle, 'meta_description' => $command->metaDescription] as $key => $text) {
                if ($text !== null && trim(strip_tags($text)) !== '') {
                    ProductTexts::write($product, $key, trim(strip_tags($text)));
                }
            }

            $product->save();

            $variant = new ProductVariant(['sku' => $command->sku, 'stock' => $command->stock, 'purchasable' => 'always', 'tax_class_id' => $taxClass->getKey()]);
            $variant->product()->associate($product);
            $variant->save();

            $price = new Price(['currency_id' => $currency->getKey(), 'price' => $command->price, 'min_quantity' => 1, 'customer_group_id' => null]);
            $price->priceable()->associate($variant);
            $price->save();

            if ($collectionIds !== []) {
                $product->collections()->sync($collectionIds);
            }

            return ['product_id' => (int) $product->getKey(), 'variant_id' => (int) $variant->getKey()];
        });
    }
}
