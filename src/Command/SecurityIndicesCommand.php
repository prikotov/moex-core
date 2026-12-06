<?php

declare(strict_types=1);

namespace Moex\Core\Command;

use Moex\Core\Helper\OutputFormatTrait;
use Moex\Core\Service\Security\SecurityServiceInterface;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'security:indices',
    description: 'Get security indices from MOEX ISS',
)]
final class SecurityIndicesCommand extends Command
{
    use OutputFormatTrait;

    public function __construct(
        private readonly SecurityServiceInterface $securityService,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('security', InputArgument::REQUIRED, 'Security ticker')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Include excluded indices (till in the past)')
            ->addOption('format', 'f', InputOption::VALUE_OPTIONAL, 'Output format: table, json, csv, md', 'table');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var string $security */
        $security = $input->getArgument('security');
        $all = (bool)$input->getOption('all');
        $format = $this->getFormat($input);

        // По умолчанию ISS оставляет только действующие индексы (only_actual=1).
        $result = $this->securityService->getIndices($security, onlyActual: !$all);

        if (!$result->success) {
            $output->writeln(sprintf('<error>%s</error>', $result->error ?? 'Unknown error'));
            return Command::FAILURE;
        }

        if ($format !== 'table') {
            $rows = array_map(fn($idx) => [
                $idx->secid,
                $idx->shortName,
                $idx->from,
                $idx->till ?? '',
                $idx->currentValue !== null ? number_format($idx->currentValue, 2) : '',
                $idx->lastChangePrc !== null ? number_format($idx->lastChangePrc, 2) : '',
                $idx->lastChange !== null ? number_format($idx->lastChange, 2) : '',
            ], $result->indices);

            if ($all) {
                $rows = array_map(fn($row, $idx) => [...$row, $idx->isActive ? 'yes' : 'no'], $rows, $result->indices);
            }

            return $this->outputFormat(
                $output,
                $format,
                $all
                    ? ['Ticker', 'Name', 'From', 'Till', 'Value', 'Change%', 'Change', 'Active']
                    : ['Ticker', 'Name', 'From', 'Till', 'Value', 'Change%', 'Change'],
                $rows,
                sprintf('Indices for %s', $security)
            );
        }

        $output->writeln(sprintf('<info>Indices for %s</info>', $security));
        if ($result->asOf !== null) {
            $output->writeln(sprintf('Calculated as of %s', $result->asOf));
        }
        $output->writeln('');

        foreach ($result->indices as $idx) {
            $output->writeln(sprintf(
                '<comment>%s (%s)</comment>%s',
                $idx->shortName,
                $idx->secid,
                $idx->isActive === false ? ' <fg=red>[excluded]</>' : ''
            ));
            $output->writeln(sprintf('  From: %s', $idx->from));
            if ($idx->till !== null) {
                $output->writeln(sprintf('  Till: %s', $idx->till));
            }
            if ($idx->currentValue !== null) {
                $output->writeln(sprintf('  Current Value: %.2f', $idx->currentValue));
            }
            if ($idx->lastChangePrc !== null) {
                $output->writeln(sprintf('  Last Change %%: %.2f', $idx->lastChangePrc));
            }
            if ($idx->lastChange !== null) {
                $output->writeln(sprintf('  Last Change: %.2f', $idx->lastChange));
            }
            $output->writeln('');
        }

        return Command::SUCCESS;
    }
}
