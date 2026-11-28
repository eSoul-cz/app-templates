<?php

declare(strict_types=1);

namespace Tests\Feature\LunarAi;

use App\Domain\CQRS\Command\LunarAi\ApplyPendingChangeCommand;
use App\Domain\CQRS\Command\LunarAi\DiscardPendingChangeCommand;
use App\Domain\CQRS\LunarAi\ProductTexts;
use App\Domain\LunarAi\StalePendingChange;
use App\Infrastructure\Models\AiPendingChange;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

final class LunarCatalogueToolsTest extends LunarAiTestCase
{
    public function test_a_product_is_listed_and_read_with_variants_price_and_stock(): void
    {
        $product = $this->makeProduct();

        $list = $this->structured($this->callTool($this->token, 'list_products', ['search' => 'BAG']));
        $this->assertSame([['id' => $product->id, 'name' => 'Batoh', 'status' => 'published', 'variants' => 1, 'has_pending_change' => false]], $list['items']);

        $detail = $this->structured($this->callTool($this->token, 'get_product', ['product_id' => $product->id]));
        $this->assertSame(['sku' => 'BAG-1', 'stock' => 10], ['sku' => $detail['variants'][0]['sku'], 'stock' => $detail['variants'][0]['stock']]);
        $this->assertSame([['currency' => 'CZK', 'minor_units' => 100000]], $detail['variants'][0]['prices']);
        $this->assertNull($detail['pending_change']);
        $this->assertToolError($this->callTool($this->token, 'get_product', ['product_id' => 9999]), 'no product');
    }

    public function test_a_new_product_is_a_draft_that_the_shop_does_not_list(): void
    {
        $published = $this->makeProduct();
        $created = $this->structured($this->callTool($this->token, 'create_product_draft', ['name' => 'Nová <b>bunda</b>', 'sku' => 'JACKET-1', 'price' => 259900, 'stock' => 3, 'meta_title' => 'Bunda']));

        $draft = Product::query()->findOrFail($created['product_id']);
        $this->assertSame('draft', $draft->status);
        $this->assertSame('Nová bunda', ProductTexts::read($draft, 'name'), 'HTML is removed.');
        $this->assertSame(259900, Price::query()->where('priceable_id', $created['variant_id'])->firstOrFail()->price->value);
        // The query a shop page uses: published products only.
        $this->assertSame([$published->id], Product::query()->status('published')->pluck('id')->all());
        $this->assertDatabaseMissing('ai_pending_changes', ['product_id' => $draft->id]);
    }

    public function test_a_draft_refuses_invalid_input_and_a_duplicate_sku(): void
    {
        $this->makeProduct();

        $this->assertToolError($this->callTool($this->token, 'create_product_draft', ['name' => 'N', 'sku' => 'N-1', 'price' => -5]), 'price');
        $this->assertToolError($this->callTool($this->token, 'create_product_draft', ['name' => 'N', 'sku' => 'N-1', 'price' => 0]), 'price');
        $this->assertToolError($this->callTool($this->token, 'create_product_draft', ['name' => 'N', 'sku' => 'BAG-1', 'price' => 10]), 'already used');
        $this->assertToolError($this->callTool($this->token, 'create_product_draft', ['name' => 'N', 'sku' => 'N-1', 'price' => 10, 'status' => 'published']), 'Not accepted: status');
        $this->assertSame(1, Product::query()->count());
    }

    public function test_a_change_of_a_published_product_price_and_stock_is_only_pending_and_the_shop_is_unchanged(): void
    {
        $product = $this->makeProduct();
        $variant = $product->variants()->firstOrFail();

        $this->structured($this->callTool($this->token, 'propose_product_change', ['product_id' => $product->id, 'name' => 'Velký batoh', 'description' => '<script>x</script>Pevný', 'meta_title' => 'SEO']));
        $this->structured($this->callTool($this->token, 'propose_price_change', ['product_id' => $product->id, 'prices' => [['variant_id' => $variant->id, 'price' => 90000]]]));
        $result = $this->structured($this->callTool($this->token, 'propose_stock_change', ['product_id' => $product->id, 'stock' => [['variant_id' => $variant->id, 'stock' => 4]]]));

        $this->assertTrue($result['changed']);
        $fresh = Product::query()->findOrFail($product->id);
        $this->assertSame('Batoh', ProductTexts::read($fresh, 'name'));
        $this->assertNull(ProductTexts::read($fresh, 'meta_title'));
        $this->assertSame(10, $variant->refresh()->stock);
        $this->assertSame(100000, Price::query()->where('priceable_id', $variant->id)->firstOrFail()->price->value);

        $this->assertSame(1, AiPendingChange::query()->count(), 'One pending change per product, further proposals merge into it.');
        $detail = $this->structured($this->callTool($this->token, 'get_product', ['product_id' => $product->id]));
        $this->assertContains('stock of variant ' . $variant->id . ': 10 -> 4', $detail['pending_change']['changes']);
        $this->assertContains('price of variant ' . $variant->id . ': 1 000.00 CZK -> 900.00 CZK', $detail['pending_change']['changes']);
        $this->assertSame($this->admin->first_name, explode(' ', $detail['pending_change']['author'])[0]);
        $this->assertCount(1, $this->structured($this->callTool($this->token, 'list_pending_changes'))['changes']);
    }

    public function test_proposals_refuse_invalid_values_a_foreign_variant_and_no_difference(): void
    {
        $product = $this->makeProduct();
        $other = $this->makeProduct(name: 'Jiný', sku: 'OTHER-1');
        $variant = $product->variants()->firstOrFail();
        $foreign = $other->variants()->firstOrFail();

        foreach ([0, -100, 10.5] as $price) {
            $this->assertToolError($this->callTool($this->token, 'propose_price_change', ['product_id' => $product->id, 'prices' => [['variant_id' => $variant->id, 'price' => $price]]]), 'price');
        }

        foreach ([-1, 1.5] as $stock) {
            $this->assertToolError($this->callTool($this->token, 'propose_stock_change', ['product_id' => $product->id, 'stock' => [['variant_id' => $variant->id, 'stock' => $stock]]]), 'stock');
        }

        $this->assertToolError($this->callTool($this->token, 'propose_stock_change', ['product_id' => $product->id, 'stock' => [['variant_id' => $foreign->id, 'stock' => 1]]]), 'does not belong');
        $this->assertToolError($this->callTool($this->token, 'propose_product_change', ['product_id' => $product->id]), 'at least one');
        $this->assertToolError($this->callTool($this->token, 'propose_product_change', ['product_id' => $product->id, 'status' => 'draft']), 'Not accepted: status');
        $same = $this->structured($this->callTool($this->token, 'propose_stock_change', ['product_id' => $product->id, 'stock' => [['variant_id' => $variant->id, 'stock' => 10]]]));
        $this->assertFalse($same['changed']);
        $this->assertSame(0, AiPendingChange::query()->count());
    }

    public function test_a_person_applies_a_change_and_the_approver_is_recorded(): void
    {
        $product = $this->makeProduct();
        $variant = $product->variants()->firstOrFail();
        $collection = \Lunar\Models\Collection::factory()->create();
        $this->callTool($this->token, 'propose_product_change', ['product_id' => $product->id, 'name' => 'Velký batoh', 'collection_ids' => [$collection->id]])->assertOk();
        $this->callTool($this->token, 'propose_price_change', ['product_id' => $product->id, 'prices' => [['variant_id' => $variant->id, 'price' => 90000]]])->assertOk();
        $this->callTool($this->token, 'propose_stock_change', ['product_id' => $product->id, 'stock' => [['variant_id' => $variant->id, 'stock' => 4]]])->assertOk();
        $change = AiPendingChange::query()->sole();
        $approver = $this->staff(false, 'catalog:manage-products');

        CommandBus::dispatch(new ApplyPendingChangeCommand($approver, $change->id));

        $this->assertSame('Velký batoh', ProductTexts::read(Product::query()->findOrFail($product->id), 'name'));
        $this->assertSame([$collection->id], $product->collections()->pluck('lunar_collections.id')->all());
        $this->assertSame(4, $variant->refresh()->stock);
        $this->assertSame(90000, Price::query()->where('priceable_id', $variant->id)->firstOrFail()->price->value);
        $change->refresh();
        $this->assertSame('applied', $change->status->value);
        $this->assertSame($approver->getKey(), $change->decided_by_id);
        $this->assertNotNull($change->decided_at);
        $this->assertSame([], $this->structured($this->callTool($this->token, 'list_pending_changes'))['changes']);
    }

    public function test_applying_refuses_a_price_or_stock_that_changed_since_the_proposal(): void
    {
        $product = $this->makeProduct();
        $variant = $product->variants()->firstOrFail();
        $this->callTool($this->token, 'propose_stock_change', ['product_id' => $product->id, 'stock' => [['variant_id' => $variant->id, 'stock' => 4]]])->assertOk();
        ProductVariant::query()->whereKey($variant->id)->update(['stock' => 7]);

        try {
            CommandBus::dispatch(new ApplyPendingChangeCommand($this->admin, AiPendingChange::query()->sole()->id));
            $this->fail('A stale change must not be applied.');
        } catch (StalePendingChange) {
            $this->assertSame(7, $variant->refresh()->stock);
            $this->assertSame('pending', AiPendingChange::query()->sole()->status->value);
        }
    }

    public function test_discarding_changes_nothing_and_a_staff_member_without_the_permission_may_not_decide(): void
    {
        $product = $this->makeProduct();
        $variant = $product->variants()->firstOrFail();
        $this->callTool($this->token, 'propose_stock_change', ['product_id' => $product->id, 'stock' => [['variant_id' => $variant->id, 'stock' => 4]]])->assertOk();
        $change = AiPendingChange::query()->sole();

        foreach ([ApplyPendingChangeCommand::class, DiscardPendingChangeCommand::class] as $command) {
            try {
                CommandBus::dispatch(new $command($this->staff(false, 'settings:core:manage'), $change->id));
                $this->fail('Only whoever manages the catalogue decides.');
            } catch (AuthorizationException) {
                $this->assertSame('pending', $change->refresh()->status->value);
            }
        }

        CommandBus::dispatch(new DiscardPendingChangeCommand($this->admin, $change->id));
        $this->assertSame('discarded', $change->refresh()->status->value);
        $this->assertSame(10, $variant->refresh()->stock);
    }

    public function test_an_image_goes_onto_a_draft_directly_and_onto_a_published_product_only_through_its_pending_change(): void
    {
        $draft = $this->makeProduct('draft', 'Koncept', 'DRAFT-1');
        $published = $this->makeProduct(sku: 'PUB-1');

        $onDraft = $this->structured($this->callTool($this->token, 'upload_product_image', ['product_id' => $draft->id, 'filename' => 'a.png', 'content_base64' => self::PNG]));
        $this->assertSame('draft_product', $onDraft['attached_to']);
        $this->assertSame(1, $draft->refresh()->media()->count());

        $onPublished = $this->structured($this->callTool($this->token, 'upload_product_image', ['product_id' => $published->id, 'filename' => 'a.png', 'content_base64' => self::PNG]));
        $this->assertSame('pending_change', $onPublished['attached_to']);
        $this->assertSame(0, $published->refresh()->media()->count(), 'Nothing is on the live product before approval.');
        $this->assertCount(1, Storage::disk('local')->files('ai-pending-images'));

        CommandBus::dispatch(new ApplyPendingChangeCommand($this->admin, $onPublished['pending_change_id']));
        $this->assertSame(1, $published->refresh()->media()->count());
        $this->assertSame([], Storage::disk('local')->files('ai-pending-images'));
    }

    public function test_an_upload_must_be_a_real_image_of_an_accepted_type(): void
    {
        $draft = $this->makeProduct('draft', 'Koncept', 'DRAFT-1');
        $upload = fn (string $name, string $bytes) => $this->callTool($this->token, 'upload_product_image', ['product_id' => $draft->id, 'filename' => $name, 'content_base64' => base64_encode($bytes)]);

        $this->assertToolError($upload('fake.png', 'not an image at all'), 'not an image');
        $this->assertToolError($upload('script.php', (string) base64_decode(self::PNG)), 'must end with');
        $this->assertToolError($this->callTool($this->token, 'upload_product_image', ['product_id' => $draft->id, 'filename' => 'a.png', 'content_base64' => '***']), 'not valid base64');
        $this->assertSame(0, $draft->refresh()->media()->count());
    }

    public function test_list_collections_returns_ids_and_names(): void
    {
        $collection = \Lunar\Models\Collection::factory()->create();

        $this->assertSame([$collection->id], array_column($this->structured($this->callTool($this->token, 'list_collections'))['collections'], 'id'));
    }
}
