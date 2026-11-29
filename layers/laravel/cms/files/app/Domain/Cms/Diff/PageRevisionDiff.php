<?php

declare(strict_types=1);

namespace App\Domain\Cms\Diff;

/** The difference between the live content of a page and a proposal, field by field, as lines a person can read in the admin. */
final class PageRevisionDiff
{
    /** The fields a proposal may change and their labels. */
    public const array FIELDS = [
        'title' => 'Title',
        'slug' => 'Slug',
        'description' => 'Description',
        'blocks' => 'Content',
    ];

    /**
     * @param  array<string, mixed>  $live  `title`, `slug`, `description`, `blocks` of the page
     * @param  array<string, mixed>  $proposed  the same keys of the proposal
     * @return list<FieldChange> only the fields that differ
     */
    public static function between(array $live, array $proposed): array
    {
        $changes = [];

        foreach (self::FIELDS as $field => $label) {
            $before = self::lines($field, $live[$field] ?? null);
            $after = self::lines($field, $proposed[$field] ?? null);

            if ($before !== $after) {
                $changes[] = new FieldChange($field, $label, self::compare($before, $after));
            }
        }

        return $changes;
    }

    /**
     * The line diff of two texts (longest common subsequence, so a moved block shows as removed and added).
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return list<DiffLine>
     */
    public static function compare(array $before, array $after): array
    {
        $rows = count($before);
        $columns = count($after);
        // $common[$i][$j]: length of the longest common subsequence of the tails from $i and $j.
        $common = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));

        for ($i = $rows - 1; $i >= 0; $i--) {
            for ($j = $columns - 1; $j >= 0; $j--) {
                $common[$i][$j] = $before[$i] === $after[$j]
                    ? $common[$i + 1][$j + 1] + 1
                    : max($common[$i + 1][$j], $common[$i][$j + 1]);
            }
        }

        $lines = [];
        $i = 0;
        $j = 0;

        while ($i < $rows && $j < $columns) {
            if ($before[$i] === $after[$j]) {
                $lines[] = new DiffLine(DiffOp::Same, $before[$i]);
                $i++;
                $j++;
            } elseif ($common[$i + 1][$j] >= $common[$i][$j + 1]) {
                $lines[] = new DiffLine(DiffOp::Removed, $before[$i++]);
            } else {
                $lines[] = new DiffLine(DiffOp::Added, $after[$j++]);
            }
        }

        for (; $i < $rows; $i++) {
            $lines[] = new DiffLine(DiffOp::Removed, $before[$i]);
        }

        for (; $j < $columns; $j++) {
            $lines[] = new DiffLine(DiffOp::Added, $after[$j]);
        }

        return $lines;
    }

    /** @return list<string> */
    private static function lines(string $field, mixed $value): array
    {
        if ($field === 'blocks') {
            return self::blockLines($value);
        }

        return $value === null || $value === '' ? [] : self::split(is_scalar($value) ? (string) $value : '');
    }

    /**
     * One header line per block (`1. heading`) and a line per field, a multi-line value on several lines.
     *
     * @return list<string>
     */
    private static function blockLines(mixed $blocks): array
    {
        if ( ! is_array($blocks)) {
            return [];
        }

        $lines = [];

        foreach (array_values($blocks) as $index => $block) {
            $type = is_array($block) && is_string($block['type'] ?? null) ? $block['type'] : '?';
            $lines[] = ($index + 1) . '. ' . $type;

            foreach (is_array($block) && is_array($block['data'] ?? null) ? $block['data'] : [] as $name => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                foreach (self::split(is_scalar($value) ? (string) $value : (string) json_encode($value)) as $position => $line) {
                    $lines[] = '    ' . ($position === 0 ? "{$name}: " : str_repeat(' ', strlen("{$name}: "))) . $line;
                }
            }
        }

        return $lines;
    }

    /** @return list<string> */
    private static function split(string $text): array
    {
        return explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
    }
}
