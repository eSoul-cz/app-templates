<?php

declare(strict_types=1);

namespace App\Domain\CQRS\LunarAi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Language;

/** Reads and writes a text of a Lunar model's attribute_data in the default language (other languages stay as they are). */
final class ProductTexts
{
    public static function read(Model $model, string $key): ?string
    {
        $data = $model->getAttribute('attribute_data');
        $value = $data instanceof Collection ? $data->get($key) : null;

        if ($value instanceof TranslatedText) {
            $items = $value->getValue();
            $item = $items->get(self::language()) ?? $items->first();
            $value = $item;
        }

        return $value instanceof Text && is_scalar($value->getValue()) ? (string) $value->getValue() : null;
    }

    public static function write(Model $model, string $key, string $text): void
    {
        $data = $model->getAttribute('attribute_data');
        $data = $data instanceof Collection ? $data : new Collection();
        $current = $data->get($key);
        $items = $current instanceof TranslatedText ? $current->getValue() : new Collection();
        $items->put(self::language(), new Text($text));
        $data->put($key, new TranslatedText($items));
        $model->setAttribute('attribute_data', $data);
    }

    private static function language(): string
    {
        return Language::getDefault()?->code ?? app()->getLocale();
    }
}
