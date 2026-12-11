<?php

declare(strict_types=1);

namespace ESoul\AppTemplates\Command;

use ESoul\AppTemplates\AddonLoader;
use ESoul\AppTemplates\Catalog;
use ESoul\AppTemplates\JsonMerger;
use ESoul\AppTemplates\TemplateException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'addons', description: 'List the addons of this repository and the variants each declares')]
final class AddonsCommand extends Command
{
    public function __construct(private readonly string $root) {
        parent::__construct();
    }

    protected function configure(): void {
        $this->addOption(
            'json',
            null,
            InputOption::VALUE_NONE,
            'Print a JSON list of {"name", "description", "variants": [variant, ...], "defaultFor": [variant, ...], "conflicts": [addon, ...], "carriedBy"?: [variant, ...], "ci"?: {"extraPrepareCommands": [...]}} instead of a table (the CI reads it; `defaultFor` are the variants whose build applies the addon unless asked otherwise, `defaultAddons` of variants/<name>.json; `carriedBy` are the declared variants that always carry it, the "addons" key)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $io = new SymfonyStyle($input, $output);
        $catalog = new Catalog($this->root);
        $loader = new AddonLoader($catalog);

        try {
            /** @var array<string, list<string>> $carriedBy addon => the variants that always carry it */
            $carriedBy = [];
            foreach ($catalog->variantNames() as $variant) {
                foreach ($catalog->variant($variant)->addons as $name) {
                    $carriedBy[$name][] = $variant;
                }
            }

            /** @var list<array{name: string, description: string, variants: list<string>, defaultFor: list<string>, conflicts: list<string>, carriedBy?: list<string>, ci?: array{extraPrepareCommands: list<string>}}> $addons */
            $addons = [];
            foreach ($loader->names() as $name) {
                $addon = $loader->inRepository($name);
                $defaultFor = [];
                foreach (array_keys($addon->variants) as $variant) {
                    if (in_array($addon->name, $catalog->variant($variant)->defaultAddons, true)) {
                        $defaultFor[] = $variant;
                    }
                }
                $entry = [
                    'name' => $addon->name,
                    'description' => $addon->description,
                    'variants' => array_keys($addon->variants),
                    'defaultFor' => $defaultFor,
                    'conflicts' => $addon->conflicts,
                ];
                if (isset($carriedBy[$name])) {
                    $entry['carriedBy'] = $carriedBy[$name];
                }
                if ($addon->prepareCommands !== []) {
                    $entry['ci'] = ['extraPrepareCommands' => $addon->prepareCommands];
                }
                $addons[] = $entry;
            }
        } catch (TemplateException $exception) {
            $io->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($input->getOption('json') === true) {
            $output->write(JsonMerger::encode($addons), false, OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        }

        $io->table(
            ['Addon', 'Variants', 'Default for', 'Conflicts with', 'Description'],
            array_map(static fn ($addon): array => [
                $addon['name'],
                implode(', ', array_map(static fn (string $variant): string => in_array($variant, $addon['carriedBy'] ?? [], true) ? $variant . ' (always)' : $variant, $addon['variants'])),
                implode(', ', $addon['defaultFor']),
                implode(', ', $addon['conflicts']),
                $addon['description'],
            ], $addons),
        );

        return self::SUCCESS;
    }
}
