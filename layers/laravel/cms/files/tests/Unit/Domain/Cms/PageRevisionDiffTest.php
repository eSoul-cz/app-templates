<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Cms;

use App\Domain\Cms\Diff\DiffLine;
use App\Domain\Cms\Diff\DiffOp;
use App\Domain\Cms\Diff\PageRevisionDiff;
use PHPUnit\Framework\TestCase;

final class PageRevisionDiffTest extends TestCase
{
    public function test_only_the_fields_that_differ_are_listed(): void
    {
        $live = ['title' => 'About', 'slug' => 'about', 'description' => null, 'blocks' => [['type' => 'text', 'data' => ['body' => 'Hello']]]];

        self::assertSame([], PageRevisionDiff::between($live, $live));

        $changes = PageRevisionDiff::between($live, ['title' => 'About us', 'description' => 'Who we are'] + $live);

        self::assertSame(['title', 'description'], array_map(static fn ($change): string => $change->field, $changes));
        self::assertSame(['Title', 'Description'], array_map(static fn ($change): string => $change->label, $changes));
        self::assertSame([[DiffOp::Removed, 'About'], [DiffOp::Added, 'About us']], self::pairs($changes[0]->lines));
        self::assertSame([[DiffOp::Added, 'Who we are']], self::pairs($changes[1]->lines), 'null is no text');
    }

    public function test_blocks_are_compared_line_by_line(): void
    {
        $live = ['blocks' => [
            ['type' => 'heading', 'data' => ['level' => '2', 'text' => 'Title']],
            ['type' => 'text', 'data' => ['body' => "One.\n\nTwo."]],
        ]];
        $proposed = ['blocks' => [
            ['type' => 'heading', 'data' => ['level' => '2', 'text' => 'Title']],
            ['type' => 'text', 'data' => ['body' => "One.\n\nThree."]],
            ['type' => 'text', 'data' => ['body' => 'Four.', 'caption' => null]],
        ]];

        $changes = PageRevisionDiff::between($live, $proposed);

        self::assertCount(1, $changes);
        self::assertSame('Content', $changes[0]->label);
        self::assertSame([
            [DiffOp::Same, '1. heading'],
            [DiffOp::Same, '    level: 2'],
            [DiffOp::Same, '    text: Title'],
            [DiffOp::Same, '2. text'],
            [DiffOp::Same, '    body: One.'],
            [DiffOp::Same, '          '],
            [DiffOp::Removed, '          Two.'],
            [DiffOp::Added, '          Three.'],
            [DiffOp::Added, '3. text'],
            [DiffOp::Added, '    body: Four.'],
        ], self::pairs($changes[0]->lines));
    }

    public function test_compare_handles_empty_sides(): void
    {
        self::assertSame([], PageRevisionDiff::compare([], []));
        self::assertSame([[DiffOp::Added, 'a']], self::pairs(PageRevisionDiff::compare([], ['a'])));
        self::assertSame([[DiffOp::Removed, 'a']], self::pairs(PageRevisionDiff::compare(['a'], [])));
    }

    /**
     * @param  list<DiffLine>  $lines
     * @return list<array{0: DiffOp, 1: string}>
     */
    private static function pairs(array $lines): array
    {
        return array_map(static fn (DiffLine $line): array => [$line->op, $line->text], $lines);
    }
}
