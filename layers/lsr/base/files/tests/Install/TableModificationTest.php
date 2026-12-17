<?php

declare(strict_types=1);

namespace Tests\Install;

use App\Install\TableModification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TableModificationTest extends TestCase
{
    /** @return iterable<string, array{string, string|int, bool}> */
    public static function versions(): iterable {
        yield 'the version the table already has' => ['0.1.0', '0.1.0', false];
        yield 'an older version' => ['0.2', '0.1', false];
        yield 'a newer version' => ['0.1', '0.2', true];
        yield 'a fresh table' => ['0.0', '0.1.0', true];
        yield 'always' => ['9.9', 'always', true];
        yield 'an integer NEON key, applied' => ['1', 1, false];
        yield 'an integer NEON key, pending' => ['0.0', 1, true];
    }

    #[Test]
    #[DataProvider('versions')]
    public function a_step_runs_only_while_the_table_version_is_lower(string $current, string|int $version, bool $pending): void {
        self::assertSame($pending, TableModification::isPending($current, $version));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function queries(): iterable {
        yield 'quoted column' => ['ADD `deleted_at` datetime DEFAULT NULL', 'deleted_at'];
        yield 'with COLUMN and position' => ['ADD COLUMN `id_parent` int(11) unsigned DEFAULT NULL AFTER `id_user_type`', 'id_parent'];
        yield 'bare name' => ['add note text NULL', 'note'];
        yield 'IF NOT EXISTS' => ['ADD COLUMN IF NOT EXISTS `x` int', 'x'];
        yield 'quoted keyword-like name' => ['ADD `key` varchar(10)', 'key'];
        yield 'index' => ['ADD INDEX `by_x` (`x`)', null];
        yield 'unique key' => ['ADD UNIQUE KEY `u` (`x`)', null];
        yield 'foreign key' => ['ADD CONSTRAINT `fk` FOREIGN KEY (`x`) REFERENCES `t` (`id`)', null];
        yield 'drop' => ['DROP COLUMN `x`', null];
        yield 'modify' => ['MODIFY `x` bigint', null];
    }

    #[Test]
    #[DataProvider('queries')]
    public function only_column_additions_are_checked_against_the_schema(string $query, ?string $column): void {
        self::assertSame($column, TableModification::addedColumn($query));
    }
}
