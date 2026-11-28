<?php

declare(strict_types=1);

namespace Tests\Feature\LunarAi;

use App\Infrastructure\Models\AiToolCall;
use PHPUnit\Framework\Attributes\DataProvider;

final class LunarToolsAccessTest extends LunarAiTestCase
{
    private const array READ = ['list_products', 'get_product', 'list_collections', 'list_pending_changes'];

    private const array WRITE = ['create_product_draft', 'propose_product_change', 'propose_price_change', 'propose_stock_change', 'upload_product_image'];

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function tools(): iterable
    {
        yield 'list_products' => ['list_products', []];
        yield 'get_product' => ['get_product', ['product_id' => 1]];
        yield 'list_collections' => ['list_collections', []];
        yield 'list_pending_changes' => ['list_pending_changes', []];
        yield 'create_product_draft' => ['create_product_draft', ['name' => 'N', 'sku' => 'N-1', 'price' => 100]];
        yield 'propose_product_change' => ['propose_product_change', ['product_id' => 1, 'name' => 'X']];
        yield 'propose_price_change' => ['propose_price_change', ['product_id' => 1, 'prices' => [['variant_id' => 1, 'price' => 100]]]];
        yield 'propose_stock_change' => ['propose_stock_change', ['product_id' => 1, 'stock' => [['variant_id' => 1, 'stock' => 1]]]];
        yield 'upload_product_image' => ['upload_product_image', ['product_id' => 1, 'filename' => 'a.png', 'content_base64' => 'AAAA']];
    }

    public function test_the_connector_lists_the_catalogue_tools_and_no_tool_for_approval_orders_customers_or_settings(): void
    {
        $names = array_column($this->mcp($this->token, 'tools/list')->assertOk()->json('result.tools'), 'name');

        $this->assertEqualsCanonicalizing(['whoami', ...self::READ, ...self::WRITE], $names);
        $this->assertSame([], preg_grep('/apply|approve|publish|delete|remove|order|customer|cart|discount|payment|shipping|setting|staff/', $names));
    }

    public function test_tools_carry_mcp_annotations(): void
    {
        $tools = array_column($this->mcp($this->token, 'tools/list')->json('result.tools'), null, 'name');

        foreach (self::READ as $name) {
            $this->assertTrue($tools[$name]['annotations']['readOnlyHint'], $name);
        }

        foreach (self::WRITE as $name) {
            $this->assertFalse($tools[$name]['annotations']['destructiveHint'], $name);
        }
    }

    /** @param  array<string, mixed>  $arguments */
    #[DataProvider('tools')]
    public function test_a_tool_needs_its_scope(string $tool, array $arguments): void
    {
        $needed = in_array($tool, self::READ, true) ? 'content:read' : 'content:write';
        $other = $needed === 'content:read' ? 'content:write' : 'content:read';

        $this->assertToolError($this->callTool($this->connectAssistant($this->admin, [$other]), $tool, $arguments), $needed);
    }

    /** @param  array<string, mixed>  $arguments */
    #[DataProvider('tools')]
    public function test_a_tool_asks_the_catalogue_permission_of_the_staff_member(string $tool, array $arguments): void
    {
        // May connect (has a permission) but not manage the catalogue.
        $token = $this->connectAssistant($this->staff(false, 'settings:core:manage'));

        $this->assertToolError($this->callTool($token, $tool, $arguments), 'not allowed');
        $this->assertSame('denied', AiToolCall::query()->where('tool', $tool)->latest('id')->value('status'));
    }

    /** @param  array<string, mixed>  $arguments */
    #[DataProvider('tools')]
    public function test_a_staff_member_with_the_catalogue_permission_may_use_the_tool_without_being_admin(string $tool, array $arguments): void
    {
        $this->makeProduct();
        $token = $this->connectAssistant($this->staff(false, 'catalog:manage-products'));
        $response = $this->callTool($token, $tool, $arguments);

        $response->assertOk();
        self::assertStringNotContainsString('not allowed', (string) $response->json('result.content.0.text'));
    }

    public function test_a_tool_call_is_audited(): void
    {
        $this->callTool($this->token, 'list_products')->assertOk();

        $this->assertDatabaseHas('ai_tool_calls', ['tool' => 'list_products', 'status' => 'succeeded']);
    }
}
