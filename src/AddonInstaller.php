<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

use Symfony\Component\Filesystem\Path;

/**
 * What an addon needs after its files are in a project that has lock files: `composer update <packages> -W`, `pnpm install`
 * and `esoul-guidelines sync`. Composer updates the packages the merges added and the ones the addon asks for that the lock file does not
 * hold yet or `vendor/` lacks (Composer writes the lock before it installs, so a repeated run finishes an install that failed either way);
 * a package the project already has locked and installed is never updated.
 */
final readonly class AddonInstaller
{
    public function __construct(private CommandRunner $runner, private string $builderGuidelinesBin) {
    }

    /**
     * @return list<string> the commands that were run, for the report
     */
    public function install(string $project, AddonReport $report): array {
        // The process runs inside the project, so a path built from a relative `$project` would be wrong there.
        $project = Path::makeAbsolute($project, (string) getcwd());

        $ran = [];
        foreach ($this->plan($project, $report) as $command) {
            $this->runner->run($command, $project);
            $ran[] = implode(' ', $command);
        }

        return $ran;
    }

    /**
     * The commands `install()` would run, for a run with `--no-install` to list.
     *
     * @return list<string>
     */
    public function pending(string $project, AddonReport $report): array {
        $project = Path::makeAbsolute($project, (string) getcwd());

        return array_map(static fn (array $command): string => implode(' ', $command), $this->plan($project, $report));
    }

    /** @return list<list<string>> */
    private function plan(string $project, AddonReport $report): array {
        $commands = [];

        $packages = $this->composerPackages($project, $report);
        if ($packages !== [] && is_file($project . '/composer.lock')) {
            $commands[] = ['composer', 'update', ...$packages, '-W'];
        }
        if ($this->needsPnpm($project, $report)) {
            $commands[] = ['pnpm', 'install', '--no-frozen-lockfile'];
        }
        if (is_file($project . '/' . Builder::GUIDELINES_CONFIG)) {
            $own = $project . '/vendor/bin/esoul-guidelines';
            $commands[] = GuidelinesRenderer::syncCommand(is_file($own) ? $own : $this->builderGuidelinesBin);
        }

        return $commands;
    }

    /** @return list<string> */
    private function composerPackages(string $project, AddonReport $report): array {
        $locked = LockedPackages::composer($project . '/composer.lock');
        $installed = LockedPackages::composerInstalled($project . '/vendor/composer/installed.json');
        $missing = array_values(array_filter(
            $report->requestedComposer(),
            static fn (string $name): bool => $locked === null
                || ! in_array(strtolower($name), $locked, true)
                || ($installed !== null && ! in_array(strtolower($name), $installed, true)),
        ));

        return array_values(array_unique([...$report->addedPackages(), ...$missing]));
    }

    private function needsPnpm(string $project, AddonReport $report): bool {
        if ( ! is_file($project . '/pnpm-lock.yaml')) {
            return false;
        }
        if ($report->wrote('package.json') || $report->wrote('pnpm-workspace.yaml')) {
            return true;
        }

        $locked = LockedPackages::pnpm($project . '/pnpm-lock.yaml');
        $uninstalled = is_dir($project . '/node_modules')
            ? array_filter($report->requestedNpm(), static fn (string $name): bool => ! is_dir($project . '/node_modules/' . $name))
            : [];

        return $report->requestedNpm() !== [] && ($locked === null || array_diff($report->requestedNpm(), $locked) !== [] || $uninstalled !== []);
    }
}
