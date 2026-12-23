<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

/** The `append/` operation of a layer: add the lines of a file that the target does not have yet. */
final class LineAppend
{
    /**
     * A non-blank line already present in `$existing` is skipped; blank lines keep section spacing but are never stacked, and the
     * result neither starts nor ends with a blank line.
     *
     * In a YAML file (`$path` ends in `.yaml` or `.yml`), a top-level key the target already has (`overrides:`) keeps the indented
     * lines that follow it in the source, and the comments right before them, inside that key's block of the target instead of at
     * the end of the file, so an entry never lands under another key.
     *
     * @param int $added set to the number of non-blank lines that were appended
     */
    public static function append(string $existing, string $source, int &$added = 0, string $path = ''): string {
        $added = 0;
        $yaml = (bool) preg_match('/\.ya?ml$/', $path);
        $lines = $existing === '' ? [] : self::splitLines(rtrim($existing, "\r\n"));
        $present = array_fill_keys(array_map(rtrim(...), $lines), true);
        // Where the indented lines of a present top-level key go (null: the end of the file), and the comments waiting for the
        // line after them to say where they belong.
        $insertAt = null;
        $comments = [];

        foreach (self::splitLines(rtrim($source, "\r\n")) as $line) {
            $line = rtrim($line);

            if ($line === '') {
                foreach ($comments as $comment) {
                    self::emit($lines, $present, $added, $insertAt, $comment, false);
                }
                $comments = [];
                $insertAt = null;
                // Keep section spacing but never stack blank lines or start a file with one.
                if ($lines !== [] && end($lines) !== '') {
                    $lines[] = '';
                }
                continue;
            }

            if ($yaml && str_starts_with($line, '#')) {
                if ( ! isset($present[$line])) {
                    $comments[] = $line;
                }
                continue;
            }

            $indented = $yaml && preg_match('/^\s/', $line) === 1;
            if ($yaml && ! $indented) {
                $insertAt = isset($present[$line]) && self::isKey($line) ? self::blockEnd($lines, $line) : null;
            }

            foreach ($comments as $comment) {
                self::emit($lines, $present, $added, $insertAt, $comment, $indented || $insertAt !== null);
            }
            $comments = [];

            if (isset($present[$line])) {
                continue;
            }

            self::emit($lines, $present, $added, $insertAt, $line, $indented);
        }

        foreach ($comments as $comment) {
            self::emit($lines, $present, $added, $insertAt, $comment, false);
        }

        while ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }

        return $lines === [] ? '' : implode("\n", $lines) . "\n";
    }

    /** @return list<string> */
    public static function splitLines(string $text): array {
        $lines = preg_split('/\R/', $text);

        return $lines === false ? [] : $lines;
    }

    /**
     * Add `$line` at the end of the file, or inside the current key's block (`$insertAt`) when `$inBlock`.
     *
     * @param list<string>        $lines
     * @param array<string, true> $present
     */
    private static function emit(array &$lines, array &$present, int &$added, ?int &$insertAt, string $line, bool $inBlock): void {
        if ($inBlock && $insertAt !== null) {
            array_splice($lines, $insertAt, 0, [$line]);
            $insertAt++;
        } else {
            $lines[] = $line;
        }
        $present[$line] = true;
        $added++;
    }

    /** A top-level YAML key that opens a block (`overrides:`), not a scalar (`minimumReleaseAge: 1440`). */
    private static function isKey(string $line): bool {
        return preg_match('/^[^\s#][^:]*:$/', $line) === 1;
    }

    /**
     * The index after the last indented line of the block that `$key` opens in `$lines`: comments and blank lines inside the block
     * are passed over, the first other top-level line ends it.
     *
     * @param list<string> $lines
     */
    private static function blockEnd(array $lines, string $key): int {
        $start = array_search($key, array_map(rtrim(...), $lines), true);
        $end = (int) $start + 1;

        for ($i = $end, $count = count($lines); $i < $count; $i++) {
            $line = rtrim($lines[$i]);
            if (preg_match('/^\s+\S/', $line) === 1) {
                $end = $i + 1;
            } elseif ($line !== '' && ! str_starts_with($line, '#')) {
                break;
            }
        }

        return $end;
    }
}
