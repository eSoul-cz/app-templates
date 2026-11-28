<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A project directory with pending writes. An addon is planned against it, so every error of the addon surfaces before the first byte
 * is written; {@see flush()} then writes what actually changed.
 */
final class AddonWorkspace
{
    /** @var array<string, array{content: string, executable: int}> relative path => pending content */
    private array $pending = [];

    private readonly Filesystem $fs;

    public function __construct(private readonly string $root) {
        $this->fs = new Filesystem();
    }

    /** Whether the file exists on disk, ignoring pending writes. */
    public function onDisk(string $relative): bool {
        return is_file($this->path($relative));
    }

    public function exists(string $relative): bool {
        return isset($this->pending[$relative]) || is_file($this->path($relative));
    }

    public function read(string $relative): string {
        if (isset($this->pending[$relative])) {
            return $this->pending[$relative]['content'];
        }

        $content = is_file($this->path($relative)) ? file_get_contents($this->path($relative)) : false;
        if ($content === false) {
            throw new TemplateException(sprintf('Cannot read %s in %s.', $relative, $this->root));
        }

        return $content;
    }

    /**
     * Plan a file. A path that conflicts with another planned path or with a file on disk (one is a file where the other needs a directory)
     * is refused here, so the error comes before the first write.
     *
     * @param int $executable executable permission bits (`0111` or 0) a new file gets; rewriting a planned file keeps the bits it already carries
     */
    public function write(string $relative, string $content, int $executable = 0): void {
        $path = $this->path($relative);
        if (is_dir($path)) {
            throw new TemplateException(sprintf('%s is a directory in %s, an addon cannot write a file there.', $relative, $this->root));
        }
        $this->assertNoConflict($relative);

        $this->pending[$relative] = ['content' => $content, 'executable' => $executable | ($this->pending[$relative]['executable'] ?? 0)];
    }

    /**
     * Write every pending file whose content differs from disk. An existing file keeps its permissions.
     *
     * @return list<string> relative paths that were written
     */
    public function flush(): array {
        $written = [];

        foreach ($this->pending as $relative => $file) {
            $path = $this->path($relative);
            $exists = is_file($path);
            if ($exists && file_get_contents($path) === $file['content']) {
                continue;
            }

            try {
                $this->fs->dumpFile($path, $file['content']);
                if ( ! $exists && $file['executable'] !== 0) {
                    $this->fs->chmod($path, (fileperms($path) & 0777) | $file['executable']);
                }
            } catch (IOException $e) {
                throw new TemplateException(sprintf(
                    'Could not write %s: %s. Already written: %s.',
                    $relative,
                    $e->getMessage(),
                    $written === [] ? 'nothing' : implode(', ', $written),
                ), 0, $e);
            }
            $written[] = $relative;
        }
        $this->pending = [];

        return $written;
    }

    private function assertNoConflict(string $relative): void {
        foreach (array_keys($this->pending) as $planned) {
            if (str_starts_with($relative, $planned . '/') || str_starts_with($planned, $relative . '/')) {
                throw new TemplateException(sprintf('%s conflicts with %s in %s: one is a file where the other needs a directory.', $relative, $planned, $this->root));
            }
        }

        $parent = dirname($relative);
        while ($parent !== '.') {
            if (is_file($this->root . '/' . $parent)) {
                throw new TemplateException(sprintf('%s is a file in %s, an addon cannot write %s below it.', $parent, $this->root, $relative));
            }
            $parent = dirname($parent);
        }
    }

    /** The absolute path of a project-relative path; refuses a path that leaves the project directory, also through a symlink. */
    private function path(string $relative): string {
        $segments = explode('/', $relative);
        if (
            $relative === ''
            || str_contains($relative, "\0")
            || str_starts_with($relative, '/')
            || preg_match('/^[A-Za-z]:/', $relative) === 1
            || array_intersect($segments, ['', '.', '..']) !== []
        ) {
            throw new TemplateException(sprintf('"%s" is not a path inside the project %s.', $relative, $this->root));
        }

        $path = $this->root . '/' . $relative;
        $root = realpath($this->root);
        if ($root === false) {
            return $path;
        }

        // The deepest part of the path that exists decides where a write lands; a symlink on the way (or at the end) may point out.
        $existing = $path;
        while ( ! is_link($existing) && ! file_exists($existing) && dirname($existing) !== $existing) {
            $existing = dirname($existing);
        }
        $real = realpath($existing);
        if ($real === false || ($real !== $root && ! str_starts_with($real, $root . DIRECTORY_SEPARATOR))) {
            throw new TemplateException(sprintf('%s resolves outside the project %s (a symlink or a dangling link on its path).', $relative, $this->root));
        }

        return $path;
    }
}
