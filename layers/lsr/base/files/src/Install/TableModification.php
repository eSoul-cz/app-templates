<?php

declare(strict_types=1);

namespace App\Install;

use Lsr\Db\Connection;

/**
 * Decides which `modifications` steps of a migration still have to run, so that `app:install` on an up-to-date
 * database runs none of them and logs no expected failures.
 */
final class TableModification
{
    private const array NOT_COLUMNS = ['INDEX', 'KEY', 'UNIQUE', 'PRIMARY', 'FULLTEXT', 'SPATIAL', 'CONSTRAINT', 'FOREIGN', 'CHECK', 'PARTITION'];

    /**
     * A version step runs only while the table's recorded version is lower; `always` runs every time.
     * NEON turns integer-like keys (`1:`) into ints, hence the cast.
     */
    public static function isPending(string $currentVersion, string|int $version): bool {
        $version = (string) $version;
        return $version === 'always' || version_compare($currentVersion, $version) < 0;
    }

    /** The column an `ADD [COLUMN] [IF NOT EXISTS] name …` step adds, or null for any other step. */
    public static function addedColumn(string $query): ?string {
        if (preg_match('/^\s*ADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?(?:`([^`]+)`|(\w+))\s/i', $query, $match) !== 1) {
            return null;
        }
        if ($match[1] !== '') {
            return $match[1];
        }
        return in_array(strtoupper($match[2]), self::NOT_COLUMNS, true) ? null : $match[2];
    }

    /** True when the step adds a column the table already has, so running it could only fail. */
    public static function isAlreadyApplied(Connection $connection, string $table, string $query): bool {
        $column = self::addedColumn($query);
        return $column !== null && $connection->query(
            'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
            $table,
            $column,
        )->fetchSingle() !== null;
    }
}
