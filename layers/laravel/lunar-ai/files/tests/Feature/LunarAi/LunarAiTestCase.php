<?php

declare(strict_types=1);

namespace Tests\Feature\LunarAi;

use App\Domain\CQRS\LunarAi\ProductTexts;
use App\Infrastructure\Models\Staff;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Lunar\Models\Currency;
use Lunar\Models\Language;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductType;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use Spatie\Permission\Models\Permission;
use Tests\Feature\AiConnector\AiConnectorTestCase;

/** A shop with a language, a currency, a tax class and a product type, and a Lunar admin with a connected assistant. */
abstract class LunarAiTestCase extends AiConnectorTestCase
{
    /** A 1 x 1 px PNG. */
    protected const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected Staff $admin;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Language::factory()->create(['default' => true, 'code' => 'cs']);
        Currency::factory()->create(['default' => true, 'code' => 'CZK', 'decimal_places' => 2]);
        TaxClass::factory()->create(['default' => true]);
        ProductType::factory()->create();
        $this->admin = $this->staff(true);
        $this->token = $this->connectAssistant($this->admin);
    }

    protected function staff(bool $admin, ?string $permission = null): Staff
    {
        $staff = $this->makeUser(['is_admin' => $admin]);
        $permission !== null && $staff->givePermissionTo(Permission::findOrCreate($permission, 'staff'));

        return $staff instanceof Staff ? $staff : throw new \LogicException('Staff expected.');
    }

    protected function makeProduct(string $status = 'published', string $name = 'Batoh', string $sku = 'BAG-1', int $price = 100000, int $stock = 10): Product
    {
        $product = Product::factory()->create(['status' => $status, 'product_type_id' => ProductType::query()->value('id'), 'attribute_data' => collect()]);
        ProductTexts::write($product, 'name', $name);
        $product->save();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => $sku, 'stock' => $stock, 'tax_class_id' => TaxClass::query()->value('id')]);
        Price::query()->create(['priceable_type' => $variant->getMorphClass(), 'priceable_id' => $variant->id, 'currency_id' => Currency::query()->value('id'), 'price' => $price, 'min_quantity' => 1]);

        return $product->refresh();
    }

    /** @return array<string, mixed> */
    protected function structured(TestResponse $response): array
    {
        $response->assertOk();
        self::assertNotTrue($response->json('result.isError'), (string) $response->json('result.content.0.text'));

        return $response->json('result.structuredContent');
    }

    protected function assertToolError(TestResponse $response, string $contains): void
    {
        $response->assertOk();
        self::assertTrue($response->json('result.isError'), 'The tool should have been refused.');
        self::assertStringContainsString($contains, (string) $response->json('result.content.0.text'));
    }
}
