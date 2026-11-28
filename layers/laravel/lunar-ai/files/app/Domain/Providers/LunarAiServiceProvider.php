<?php

declare(strict_types=1);

namespace App\Domain\Providers;

use App\Infrastructure\Filament\Pages\PendingChanges;
use App\Infrastructure\Mcp\Tools\Lunar\CreateProductDraftTool;
use App\Infrastructure\Mcp\Tools\Lunar\GetProductTool;
use App\Infrastructure\Mcp\Tools\Lunar\ListCollectionsTool;
use App\Infrastructure\Mcp\Tools\Lunar\ListPendingChangesTool;
use App\Infrastructure\Mcp\Tools\Lunar\ListProductsTool;
use App\Infrastructure\Mcp\Tools\Lunar\ProposePriceChangeTool;
use App\Infrastructure\Mcp\Tools\Lunar\ProposeProductChangeTool;
use App\Infrastructure\Mcp\Tools\Lunar\ProposeStockChangeTool;
use App\Infrastructure\Mcp\Tools\Lunar\UploadProductImageTool;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Lunar\Admin\Support\Facades\LunarPanel;

/**
 * Adds the catalogue tools to the AI connector (ConnectorServer reads the config key `ai-connector.tools`), the page of the
 * changes waiting for approval to the Lunar panel, and the three gates: who may read and who may propose through an assistant
 * (both: Lunar's permission `catalog:manage-products`, which an admin has) and who may approve (the same permission, always a person
 * in the panel). A project with finer roles redefines them with Gate::define() and everything obeys.
 */
final class LunarAiServiceProvider extends ServiceProvider
{
    public const string VIEW_ABILITY = 'view-lunar-catalogue';

    public const string EDIT_ABILITY = 'edit-lunar-catalogue';

    public const string APPROVE_ABILITY = 'approve-ai-pending-changes';

    private const string CATALOGUE_PERMISSION = 'catalog:manage-products';

    public function register(): void
    {
        config()->set('ai-connector.tools', [
            ...config()->array('ai-connector.tools', []),
            ListProductsTool::class,
            GetProductTool::class,
            ListCollectionsTool::class,
            CreateProductDraftTool::class,
            ProposeProductChangeTool::class,
            ProposePriceChangeTool::class,
            ProposeStockChangeTool::class,
            UploadProductImageTool::class,
            ListPendingChangesTool::class,
        ]);

        // Before Filament builds the routes of the panel (see AiConnectorLunarServiceProvider).
        Filament::getPanel(LunarPanel::getPanel()->getId())->pages([PendingChanges::class]);
    }

    public function boot(): void
    {
        foreach ([self::VIEW_ABILITY, self::EDIT_ABILITY, self::APPROVE_ABILITY] as $ability) {
            Gate::define($ability, static fn (Authenticatable $user): bool => Gate::forUser($user)->allows(self::CATALOGUE_PERMISSION));
        }
    }
}
