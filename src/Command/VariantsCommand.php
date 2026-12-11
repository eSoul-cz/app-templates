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

#[AsCommand(name: 'variants', description: 'List the variants that are checked and published, with the checks of their own CI')]
final class VariantsCommand extends Command
{
    public function __construct(private readonly string $root) {
        parent::__construct();
    }

    protected function configure(): void {
        $this->addOption(
            'json',
            null,
            InputOption::VALUE_NONE,
            'Print a JSON list of {"name", "package", "kind", ...} (the keys of `ci` that apply to the kind, and `extraPrepareCommands` of the addons the variant carries) instead of a table (the CI reads it)',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $io = new SymfonyStyle($input, $output);
        $catalog = new Catalog($this->root);
        $loader = new AddonLoader($catalog);

        try {
            /** @var list<array<string, mixed>> $variants */
            $variants = [];
            foreach ($catalog->variantNames() as $name) {
                $variant = $catalog->variant($name);
                if ($variant->checks === null) {
                    continue;
                }
                $entry = ['name' => $variant->name, 'package' => $variant->package] + $variant->checks->toArray();
                // An addon the variant always carries adds its compiles to every build of the variant, as it adds them to the project's Jenkinsfile.
                $prepare = [];
                foreach ($variant->addons as $addon) {
                    $prepare = [...$prepare, ...$loader->inRepository($addon)->prepareCommands];
                }
                if ($prepare !== []) {
                    $entry['extraPrepareCommands'] = array_values(array_unique($prepare));
                }
                $variants[] = $entry;
            }
        } catch (TemplateException $exception) {
            $io->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($input->getOption('json') === true) {
            $output->write(JsonMerger::encode($variants), false, OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        }

        $io->table(
            ['Variant', 'Package', 'Kind', 'Checks'],
            array_map(static function (array $variant): array {
                $details = $variant;
                unset($details['name'], $details['package'], $details['kind']);

                return [$variant['name'], $variant['package'], $variant['kind'], $details === [] ? '' : json_encode($details, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)];
            }, $variants),
        );

        return self::SUCCESS;
    }
}
