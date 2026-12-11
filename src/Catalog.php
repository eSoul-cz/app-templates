<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

use stdClass;
use Symfony\Component\Finder\Finder;

/** Reads `variants/*.json` and locates `layers/<name>` of the source repository. */
final readonly class Catalog
{
    public function __construct(public string $root) {
    }

    /** @return list<string> sorted variant names */
    public function variantNames(): array {
        $dir = $this->root . '/variants';
        if ( ! is_dir($dir)) {
            return [];
        }

        $names = [];
        foreach (new Finder()->files()->in($dir)->depth(0)->name('*.json') as $file) {
            $names[] = $file->getBasename('.json');
        }
        sort($names);

        return $names;
    }

    public function variant(string $name): Variant {
        $file = $this->root . '/variants/' . $name . '.json';
        if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $name) !== 1 || ! is_file($file)) {
            $available = $this->variantNames();
            throw new TemplateException(sprintf('Unknown variant "%s". Available: %s.', $name, $available === [] ? 'none' : implode(', ', $available)));
        }

        $data = JsonMerger::decode((string) file_get_contents($file), $file);
        if ( ! $data instanceof stdClass) {
            throw new TemplateException(sprintf('%s must contain a JSON object.', $file));
        }

        $variantName = self::requiredString($data, 'name', $file);
        $package = self::requiredString($data, 'package', $file);
        $description = self::requiredString($data, 'description', $file);
        if ($variantName !== $name) {
            throw new TemplateException(sprintf('%s: "name" is "%s" but the file is called "%s.json".', $file, $variantName, $name));
        }
        if ( ! isset($data->layers) || ! is_array($data->layers) || $data->layers === []) {
            throw new TemplateException(sprintf('%s: "layers" must be a non-empty list.', $file));
        }

        $entries = [];
        foreach ($data->layers as $index => $raw) {
            $entries[] = $this->entry($raw, sprintf('%s: layers[%d]', $file, $index));
        }

        return new Variant(
            $variantName,
            $package,
            $description,
            $entries,
            property_exists($data, 'ci') ? $this->checks($data->ci, $file) : null,
            $this->defaultAddons($data->defaultAddons ?? [], $file),
            $this->addons($data->addons ?? [], $file),
        );
    }

    /** @return list<string> */
    private function defaultAddons(mixed $raw, string $file): array {
        if ( ! is_array($raw) || ! array_is_list($raw)) {
            throw new TemplateException(sprintf('%s: "defaultAddons" must be a list of addon names.', $file));
        }

        $names = [];
        foreach ($raw as $name) {
            if ( ! is_string($name) || preg_match('/^[a-z0-9][a-z0-9-]*$/D', $name) !== 1) {
                throw new TemplateException(sprintf('%s: "defaultAddons" holds addon names (lowercase letters, digits and "-").', $file));
            }
            if (in_array($name, $names, true)) {
                throw new TemplateException(sprintf('%s: "defaultAddons" lists "%s" twice.', $file, $name));
            }
            $names[] = $name;
        }

        return $names;
    }

    /**
     * The `addons` key of a variant: addons of this repository (by name) that every build of the variant applies, so the variant always carries
     * them. Whether each exists and declares the variant is checked when the variant is built ({@see Builder::addonsFor()}).
     *
     * @return list<string>
     */
    private function addons(mixed $raw, string $file): array {
        if ( ! is_array($raw) || ! array_is_list($raw)) {
            throw new TemplateException(sprintf('%s: "addons" must be a list of addon names.', $file));
        }

        $names = [];
        foreach ($raw as $index => $name) {
            if ( ! is_string($name) || preg_match('/^[a-z0-9][a-z0-9-]*$/D', $name) !== 1 || in_array($name, $names, true)) {
                throw new TemplateException(sprintf('%s: addons[%d] must be the name of an addon of this repository, listed once.', $file, $index));
            }
            $names[] = $name;
        }

        return $names;
    }

    /** Absolute path of a layer directory; throws when the layer does not exist. */
    public function layerPath(string $layer): string {
        if ( ! self::isSafeRelativePath($layer)) {
            throw new TemplateException(sprintf('Invalid layer name "%s".', $layer));
        }

        $path = $this->root . '/layers/' . $layer;
        if ( ! is_dir($path)) {
            throw new TemplateException(sprintf('Unknown layer "%s" (expected directory layers/%s).', $layer, $layer));
        }

        return $path;
    }

    public static function isSafeRelativePath(string $path): bool {
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '\\')) {
            return false;
        }

        return ! in_array('..', explode('/', $path), true) && ! in_array('.', explode('/', $path), true);
    }

    /**
     * The `ci` key of a variant: what its own CI checks. The CI embeds the commands in `sh -c "..."` and the environment in `docker run -e KEY=value`,
     * so a value that would need quoting is refused here, where the manifest is written, and not when a build fails.
     */
    private function checks(mixed $raw, string $file): VariantChecks {
        $where = $file . ': "ci"';
        if ( ! $raw instanceof stdClass) {
            throw new TemplateException(sprintf('%s must be an object.', $where));
        }

        $kind = $raw->kind ?? null;
        if ( ! is_string($kind) || ! in_array($kind, VariantChecks::KINDS, true)) {
            throw new TemplateException(sprintf('%s.kind must be one of: %s.', $where, implode(', ', VariantChecks::KINDS)));
        }

        $allowed = match ($kind) {
            VariantChecks::LARAVEL => ['kind', 'js', 'wayfinder'],
            VariantChecks::ASTRO => ['kind', 'env', 'extra'],
            default => ['kind'],
        };
        foreach (array_keys(get_object_vars($raw)) as $key) {
            if ( ! in_array($key, $allowed, true)) {
                throw new TemplateException(sprintf('%s has the key "%s", which a "%s" variant does not take (allowed: %s).', $where, $key, $kind, implode(', ', $allowed)));
            }
        }

        if ($kind === VariantChecks::LARAVEL) {
            $js = $raw->js ?? null;
            if ( ! is_string($js) || ! in_array($js, VariantChecks::JS_CHECKS, true)) {
                throw new TemplateException(sprintf('%s.js must be one of: %s.', $where, implode(', ', VariantChecks::JS_CHECKS)));
            }
            $wayfinder = $raw->wayfinder ?? false;
            if ( ! is_bool($wayfinder)) {
                throw new TemplateException(sprintf('%s.wayfinder must be true or false.', $where));
            }

            return new VariantChecks($kind, wayfinder: $wayfinder, js: $js);
        }

        if ($kind === VariantChecks::ASTRO) {
            return new VariantChecks($kind, env: $this->environment($raw->env ?? new stdClass(), $where . '.env'), extra: $this->commands($raw->extra ?? [], $where . '.extra'));
        }

        return new VariantChecks($kind);
    }

    /** @return array<string, string> */
    private function environment(mixed $raw, string $where): array {
        if ( ! $raw instanceof stdClass) {
            throw new TemplateException(sprintf('%s must be an object of variable names and values.', $where));
        }

        $env = [];
        foreach (get_object_vars($raw) as $name => $value) {
            $name = (string) $name;
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
                throw new TemplateException(sprintf('%s: "%s" is not a variable name.', $where, $name));
            }
            if ( ! is_string($value) || preg_match('/^[A-Za-z0-9_.:\/@=+,-]*$/', $value) !== 1) {
                throw new TemplateException(sprintf('%s: the value of "%s" must be a string of letters, digits and "_.:/@=+,-" only.', $where, $name));
            }
            $env[$name] = $value;
        }

        return $env;
    }

    /** @return list<string> */
    private function commands(mixed $raw, string $where): array {
        if ( ! is_array($raw) || ! array_is_list($raw)) {
            throw new TemplateException(sprintf('%s must be a list of commands.', $where));
        }

        $commands = [];
        foreach ($raw as $index => $command) {
            if ( ! is_string($command) || trim($command) === '' || preg_match('/["$`]/', $command) === 1) {
                throw new TemplateException(sprintf('%s[%d] must be a non-empty command without a double quote, a dollar sign or a backtick.', $where, $index));
            }
            $commands[] = $command;
        }

        return $commands;
    }

    private function entry(mixed $raw, string $where): LayerEntry {
        if ( ! $raw instanceof stdClass || ! isset($raw->layer) || ! is_string($raw->layer)) {
            throw new TemplateException(sprintf('%s must be an object with a "layer" string.', $where));
        }

        $into = $raw->into ?? '';
        // `into` ends up unquoted in a composer script (`--working-dir=<into>`), so only shell-safe characters are allowed.
        if ( ! is_string($into) || ($into !== '' && ( ! self::isSafeRelativePath($into) || preg_match('#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*/?$#D', $into) !== 1))) {
            throw new TemplateException(sprintf('%s: "into" must be a relative path without "..", made of letters, digits, ".", "_" and "-".', $where));
        }

        $globs = self::globList($raw->exclude ?? []);
        if ($globs === null) {
            throw new TemplateException(sprintf('%s: "exclude" must be a list of glob strings.', $where));
        }

        return new LayerEntry($raw->layer, trim($into, '/'), $globs);
    }

    /** @return list<string>|null the globs, or null when the value is not an array of strings */
    private static function globList(mixed $value): ?array {
        if ( ! is_array($value)) {
            return null;
        }

        $globs = [];
        foreach ($value as $glob) {
            if ( ! is_string($glob)) {
                return null;
            }
            $globs[] = $glob;
        }

        return $globs;
    }

    private static function requiredString(stdClass $data, string $key, string $file): string {
        $value = $data->{$key} ?? null;
        if ( ! is_string($value) || $value === '') {
            throw new TemplateException(sprintf('%s: "%s" must be a non-empty string.', $file, $key));
        }

        return $value;
    }
}
