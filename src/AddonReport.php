<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

/** What applying one addon changed in a project, by path. */
final class AddonReport
{
    /** @var list<array{kind: ChangeKind, path: string, detail: string}> */
    private array $entries = [];

    /** @var array<string, true> paths that were written (created, merged, appended or inserted into) */
    private array $written = [];

    /** @var list<string> Composer packages the merges added to `require` and `require-dev` of the root `composer.json` */
    private array $addedPackages = [];

    /** @var list<string> Composer packages the addon's `composer.json` merges ask for, whether or not the project had them already */
    private array $requestedComposer = [];

    /** @var list<string> npm packages the addon's `package.json` merges ask for, whether or not the project had them already */
    private array $requestedNpm = [];

    public function add(ChangeKind $kind, string $path, string $detail = ''): void {
        $this->entries[] = ['kind' => $kind, 'path' => $path, 'detail' => $detail];

        if ($kind !== ChangeKind::Kept && $kind !== ChangeKind::Skipped) {
            $this->written[$path] = true;
        }
    }

    /** @param list<string> $packages */
    public function addPackages(array $packages): void {
        $this->addedPackages = array_values(array_unique([...$this->addedPackages, ...$packages]));
    }

    /** @return list<string> the files that received an insert in this run (not the skipped blocks), in report order */
    public function insertedFiles(): array {
        return array_values(array_unique(array_map(static fn (array $entry): string => $entry['path'], $this->entries(ChangeKind::Inserted))));
    }

    /**
     * Packages the addon asks for. A run that finds them already in `composer.json` or `package.json` (a repeated run) adds nothing, so the
     * install step uses these, not only {@see addPackages()}, to find what an earlier failed install left out.
     *
     * @param list<string> $composer
     * @param list<string> $npm
     */
    public function requestPackages(array $composer, array $npm): void {
        $this->requestedComposer = array_values(array_unique([...$this->requestedComposer, ...$composer]));
        $this->requestedNpm = array_values(array_unique([...$this->requestedNpm, ...$npm]));
    }

    /** @return list<string> */
    public function requestedComposer(): array {
        return $this->requestedComposer;
    }

    /** @return list<string> */
    public function requestedNpm(): array {
        return $this->requestedNpm;
    }

    /** @return list<array{kind: ChangeKind, path: string, detail: string}> */
    public function entries(ChangeKind $kind): array {
        return array_values(array_filter($this->entries, static fn (array $entry): bool => $entry['kind'] === $kind));
    }

    public function wrote(string $path): bool {
        return isset($this->written[$path]);
    }

    /** @return list<string> */
    public function addedPackages(): array {
        return $this->addedPackages;
    }

    public function changedAnything(): bool {
        return $this->written !== [];
    }
}
