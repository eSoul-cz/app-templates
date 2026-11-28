<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\LunarAi;

use App\Domain\LunarAi\InvalidProductChange;
use App\Domain\LunarAi\PendingChangeStatus;
use App\Infrastructure\Models\AiPendingChange;
use Esoul\Cqrs\Attributes\HandlesCommand;
use Esoul\Cqrs\Contracts\CommandHandlerInterface;
use Esoul\Cqrs\Contracts\CommandInterface;
use finfo;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\ConnectionInterface;
use LogicException;
use Lunar\Models\Product;

#[HandlesCommand(StoreProductImageCommand::class)]
final readonly class StoreProductImageCommandHandler implements CommandHandlerInterface
{
    /** The limits of the CMS image upload, so a client's assistant has one rule everywhere. */
    public const int MAX_BYTES = 10240 * 1024;

    public const int MAX_SIDE = 8000;

    /** Where the images of a pending change wait (a private disk: nothing here is served). */
    public const string PENDING_DIRECTORY = 'ai-pending-images';

    private const array EXTENSIONS = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'avif' => 'image/avif'];

    public function __construct(private Filesystems $disks, private ConnectionInterface $db) {}

    /**
     * @return array{attached_to: string, pending_change_id: int|null, mime: string, width: int, height: int, bytes: int}
     *
     * @throws InvalidProductChange
     */
    public function handle(CommandInterface $command): array
    {
        if ( ! $command instanceof StoreProductImageCommand) {
            throw new LogicException('Unsupported command: ' . $command::class);
        }

        $extension = strtolower(pathinfo($command->filename, PATHINFO_EXTENSION));
        $bytes = strlen($command->contents);

        match (true) {
            ! isset(self::EXTENSIONS[$extension]) => throw new InvalidProductChange(['The file name must end with .png, .jpg, .jpeg, .webp or .avif.']),
            $bytes === 0 => throw new InvalidProductChange(['The image is empty.']),
            $bytes > self::MAX_BYTES => throw new InvalidProductChange(['The image must be at most ' . (self::MAX_BYTES / 1024 / 1024) . ' MB.']),
            default => null,
        };

        // The type comes from the bytes, never from the file name or what the caller claims.
        $mime = (string) new finfo(FILEINFO_MIME_TYPE)->buffer($command->contents);
        $size = in_array($mime, self::EXTENSIONS, true) ? @getimagesizefromstring($command->contents) : false;

        if ($size === false) {
            throw new InvalidProductChange(['The content is not an image of an accepted type (png, jpeg, webp or avif).']);
        }

        [$width, $height] = $size;

        if ($width > self::MAX_SIDE || $height > self::MAX_SIDE) {
            throw new InvalidProductChange(["The image is {$width} x {$height} px; at most " . self::MAX_SIDE . ' x ' . self::MAX_SIDE . ' px is accepted.']);
        }

        $name = substr(hash('sha256', $command->contents), 0, 20) . '.' . (array_search($mime, self::EXTENSIONS, true) ?: $extension);

        return $this->db->transaction(function () use ($command, $name, $mime, $width, $height, $bytes): array {
            $product = Product::query()->lockForUpdate()->find($command->productId) ?? throw new InvalidProductChange(['There is no product with this id.']);
            $result = ['mime' => $mime, 'width' => $width, 'height' => $height, 'bytes' => $bytes];

            // A draft is not in the shop, so the image goes straight onto it; any other product only through its pending change.
            if ($product->status === 'draft') {
                $product->addMediaFromString($command->contents)->usingFileName($name)->toMediaCollection(config()->string('lunar.media.collection'));

                return ['attached_to' => 'draft_product', 'pending_change_id' => null, ...$result];
            }

            $this->disks->disk('local')->put(self::PENDING_DIRECTORY . '/' . $name, $command->contents);

            $pending = AiPendingChange::query()->where('product_id', $product->getKey())->where('status', PendingChangeStatus::Pending)->lockForUpdate()->first()
                ?? new AiPendingChange(['product_id' => $product->getKey(), 'status' => PendingChangeStatus::Pending, 'author_id' => $command->authorId, 'changes' => []]);
            $changes = $pending->changes;
            $changes['images'] = [...(is_array($changes['images'] ?? null) ? $changes['images'] : []), ['name' => $name, ...$result]];
            $pending->changes = $changes;
            $pending->save();

            return ['attached_to' => 'pending_change', 'pending_change_id' => $pending->id, ...$result];
        });
    }
}
