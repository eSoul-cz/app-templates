<?php

declare(strict_types=1);

namespace App\Infrastructure\Models;

use App\Domain\LunarAi\PendingChangeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Lunar\Models\Product;

/**
 * A change an assistant proposed to a product (texts, SEO, collections, prices, stock, images); the shop is unchanged until a
 * person applies it. `changes` keeps the old and the new value of every field, so the person sees what they approve.
 *
 * @property int $id
 * @property int $product_id
 * @property PendingChangeStatus $status
 * @property array<string, mixed> $changes
 * @property int $author_id
 * @property \Illuminate\Support\Carbon $created_at
 */
class AiPendingChange extends Model
{
    protected $table = 'ai_pending_changes';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => PendingChangeStatus::class, 'changes' => 'array', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Staff, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'author_id');
    }

    /** @return BelongsTo<Staff, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'decided_by_id');
    }

    /**
     * What the change does, one line per field with the old and the new value (shown in the panel and returned by list_pending_changes).
     *
     * @return list<string>
     */
    public function lines(): array
    {
        $lines = [];

        foreach (['texts', 'prices', 'stock'] as $group) {
            foreach ($this->entries($group) as $key => $entry) {
                $label = match ($group) {
                    'prices' => 'price of variant ' . $key,
                    'stock' => 'stock of variant ' . $key,
                    default => (string) $key,
                };
                $lines[] = $label . ': ' . $this->show($entry['old'] ?? null, $group, $entry) . ' -> ' . $this->show($entry['new'] ?? null, $group, $entry);
            }
        }

        $collections = $this->entries('collections');

        if (isset($collections['new'])) {
            $lines[] = 'collections: ' . json_encode($collections['old'] ?? []) . ' -> ' . json_encode($collections['new']);
        }

        $images = $this->changes['images'] ?? [];
        $count = is_array($images) ? count($images) : 0;

        if ($count > 0) {
            $lines[] = $count . ' image(s) to add';
        }

        return $lines;
    }

    /** @return array<array-key, array<string, mixed>> */
    public function entries(string $group): array
    {
        $entries = $this->changes[$group] ?? [];

        return is_array($entries) ? $entries : [];
    }

    /** @param  array<string, mixed>  $entry */
    private function show(mixed $value, string $group, array $entry): string
    {
        if ($group === 'prices' && is_int($value)) {
            $places = is_int($entry['decimal_places'] ?? null) ? $entry['decimal_places'] : 2;

            return number_format($value / (10 ** $places), $places, '.', ' ') . ' ' . (is_string($entry['currency'] ?? null) ? $entry['currency'] : '');
        }

        if ($value === null) {
            return '(empty)';
        }

        return is_scalar($value) ? mb_strimwidth((string) $value, 0, 120, '...') : '';
    }
}
