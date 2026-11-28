<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp\Tools\Lunar;

use App\Domain\AiConnector\ConnectorScope;
use App\Domain\LunarAi\InvalidProductChange;
use App\Infrastructure\Models\Staff;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Esoul\LaravelCqrs\Facades\QueryBus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use App\Domain\CQRS\Command\LunarAi\StoreProductImageCommand;
use App\Domain\CQRS\Command\LunarAi\StoreProductImageCommandHandler;

#[Name('upload_product_image')]
#[Title('Upload a product image')]
#[Description('Uploads an image (png, jpg, webp or avif, at most 10 MB and 8000 x 8000 px) from base64 content to a draft product, or, for a product in the shop, to its change waiting for approval; the image is added to the product only when a person approves. The content must be a real image whatever the file name says. It cannot fetch a URL.')]
#[IsDestructive(false)]
#[IsIdempotent]
final class UploadProductImageTool extends CatalogueTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->integer()->description('Id of the product, from list_products.')->required(),
            'filename' => $schema->string()->description('File name with its extension, for example front.jpg.')->required(),
            'content_base64' => $schema->string()->description('The image bytes, base64 encoded.')->required(),
        ];
    }

    protected function requiredScope(): ConnectorScope
    {
        return ConnectorScope::ContentWrite;
    }

    protected function execute(Request $request, Staff $user): Response|ResponseFactory
    {
        $this->authorizeEdit($user);

        if (($refused = $this->unknownArguments($request, ['product_id', 'filename', 'content_base64'])) instanceof Response) {
            return $refused;
        }

        $a = $request->validate([
            'product_id' => ['required', 'integer'],
            'filename' => ['required', 'string', 'max:255'],
            // Base64 is 4/3 of the bytes: refuse a huge string before it is decoded.
            'content_base64' => ['required', 'string', 'max:' . (int) ceil(StoreProductImageCommandHandler::MAX_BYTES * 4 / 3 + 4)],
        ], ['content_base64.max' => 'The image must be at most ' . (StoreProductImageCommandHandler::MAX_BYTES / 1024 / 1024) . ' MB.']);
        $contents = base64_decode((string) $a['content_base64'], true);

        if ($contents === false) {
            return $this->refused(['content_base64 is not valid base64.'], 'The image was not stored');
        }

        try {
            $stored = CommandBus::dispatch(new StoreProductImageCommand((int) $user->getKey(), (int) $a['product_id'], (string) $a['filename'], $contents));
        } catch (InvalidProductChange $invalid) {
            return $this->refused($invalid->problems, 'The image was not stored');
        }

        return Response::structured([...$stored, 'note' => $stored['attached_to'] === 'draft_product'
            ? 'Added to the draft product, which is not in the shop.'
            : 'Waits in the change for approval; it is added to the product when a person approves it.']);
    }
}
