<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

use JsonException;

/** The packages a lock file of a project holds, so that an install step can tell which requested packages are still missing. */
final class LockedPackages
{
    private const array NPM_SECTIONS = ['dependencies', 'devDependencies', 'optionalDependencies'];

    /** @return list<string>|null lowercase names in `packages` and `packages-dev` of a `composer.lock`; null when it cannot be read */
    public static function composer(string $lockFile): ?array {
        $content = is_file($lockFile) ? file_get_contents($lockFile) : false;
        if ($content === false) {
            return null;
        }

        try {
            $lock = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if ( ! is_array($lock)) {
            return null;
        }

        $names = [];
        foreach (['packages', 'packages-dev'] as $section) {
            $packages = $lock[$section] ?? [];
            foreach (is_array($packages) ? $packages : [] as $package) {
                if (is_array($package) && is_string($package['name'] ?? null)) {
                    $names[] = strtolower($package['name']);
                }
            }
        }

        return $names;
    }

    /**
     * Lowercase names of the packages Composer installed into `vendor/` (`vendor/composer/installed.json`, Composer 2 `{"packages": [...]}`
     * or the older plain list).
     *
     * @return list<string>|null null when the file cannot be read, so the caller cannot tell what is installed
     */
    public static function composerInstalled(string $installedFile): ?array {
        $content = is_file($installedFile) ? file_get_contents($installedFile) : false;
        if ($content === false) {
            return null;
        }

        try {
            $installed = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        $packages = is_array($installed) && array_key_exists('packages', $installed) ? $installed['packages'] : $installed;
        if ( ! is_array($packages)) {
            return null;
        }

        $names = [];
        foreach ($packages as $package) {
            if (is_array($package) && is_string($package['name'] ?? null)) {
                $names[] = strtolower($package['name']);
            }
        }

        return $names;
    }

    /**
     * The direct dependencies of the root project in a `pnpm-lock.yaml`: the `.` importer of the current format, or the top-level sections of
     * the older one. Reads the few lines it needs, so no YAML parser is required.
     *
     * @return list<string>|null null when the file cannot be read
     */
    public static function pnpm(string $lockFile): ?array {
        $content = is_file($lockFile) ? file_get_contents($lockFile) : false;
        if ($content === false) {
            return null;
        }

        $importers = preg_match('/^importers:\s*$/m', $content) === 1;
        $names = [];
        $inImporters = false;
        $importer = null;
        $section = false;

        $lines = preg_split('/\R/', $content);
        foreach ($lines === false ? [] : $lines as $line) {
            if ($importers && ! $inImporters) {
                $inImporters = preg_match('/^importers:\s*$/', $line) === 1;
                continue;
            }

            if ($importers) {
                if (preg_match('/^\S/', $line) === 1) {
                    break;
                }
                if (preg_match('/^  (\S.*?):\s*$/', $line, $match) === 1) {
                    $importer = trim($match[1], '\'"');
                    $section = false;
                    continue;
                }
                if ($importer !== '.') {
                    continue;
                }
                $header = '/^    (\w+):\s*$/';
                $entry = '/^      (?:\'([^\']+)\'|"([^"]+)"|([^\s:\'"][^\s:]*)):(?:\s.*)?$/';
            } else {
                $header = '/^(\w+):\s*$/';
                $entry = '/^  (?:\'([^\']+)\'|"([^"]+)"|([^\s:\'"][^\s:]*)):(?:\s.*)?$/';
            }

            if (preg_match($header, $line, $match) === 1) {
                $section = in_array($match[1], self::NPM_SECTIONS, true);
            } elseif ($section && preg_match($entry, $line, $match) === 1) {
                $names[] = $match[1] . ($match[2] ?? '') . ($match[3] ?? '');
            }
        }

        return $names;
    }
}
