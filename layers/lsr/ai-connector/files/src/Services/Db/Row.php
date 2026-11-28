<?php

declare(strict_types=1);

namespace App\Services\Db;

use DateTimeImmutable;
use DateTimeZone;
use Dibi\Row as DibiRow;

/** Typed reads of database rows (Dibi returns `mixed`) and the one date format the schema uses (UTC `Y-m-d H:i:s`). */
final class Row
{
    public const string DATE_FORMAT = 'Y-m-d H:i:s';

    public static function string(mixed $row, string $column): string {
        $value = $row instanceof DibiRow ? $row[$column] : null;

        return is_scalar($value) ? (string) $value : '';
    }

    public static function nullableString(mixed $row, string $column): ?string {
        $value = $row instanceof DibiRow ? $row[$column] : null;

        return is_scalar($value) ? (string) $value : null;
    }

    public static function int(mixed $row, string $column): int {
        $value = $row instanceof DibiRow ? $row[$column] : null;

        return is_numeric($value) ? (int) $value : 0;
    }

    public static function date(mixed $row, string $column): DateTimeImmutable {
        return self::parse(self::string($row, $column));
    }

    public static function parse(string $value): DateTimeImmutable {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    public static function format(DateTimeImmutable $date): string {
        return $date->setTimezone(new DateTimeZone('UTC'))->format(self::DATE_FORMAT);
    }
}
