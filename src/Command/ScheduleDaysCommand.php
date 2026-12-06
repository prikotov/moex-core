<?php

declare(strict_types=1);

namespace Moex\Core\Command;

use Moex\Core\Helper\OutputFormatTrait;
use Moex\Core\Service\Schedule\ScheduleServiceInterface;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'schedule:days',
    description: 'Trading calendar of an engine for a date range (working days, sessions)',
)]
final class ScheduleDaysCommand extends Command
{
    use OutputFormatTrait;

    public function __construct(
        private readonly ScheduleServiceInterface $scheduleService,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('engine', 'e', InputOption::VALUE_OPTIONAL, 'Engine (stock, currency, futures)', 'stock')
            ->addOption('from', null, InputOption::VALUE_OPTIONAL, 'Start date (Y-m-d), default today')
            ->addOption('till', null, InputOption::VALUE_OPTIONAL, 'End date (Y-m-d), default +7 days');
        $this->addFormatOption();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var string $engine */
        $engine = $input->getOption('engine');
        /** @var string|null $from */
        $from = $input->getOption('from');
        /** @var string|null $till */
        $till = $input->getOption('till');
        $format = $this->getFormat($input);

        $result = $this->scheduleService->getWorkingDays($engine, $from, $till);

        if (!$result->success) {
            $output->writeln(sprintf('<error>Error: %s</error>', $result->error ?? 'unknown error'));
            return Command::FAILURE;
        }

        if ($format !== 'text') {
            $rows = array_map(static fn ($day): array => [
                $day->date,
                $day->isWorkDay === 1 ? 'yes' : 'no',
                $day->startTime ?? '',
                $day->stopTime ?? '',
                $day->source ?? '',
            ], $result->days);

            return $this->outputFormat(
                $output,
                $format,
                ['Date', 'WorkDay', 'Start', 'Stop', 'Source'],
                $rows,
                sprintf('Trading calendar %s %s–%s', $engine, $result->from, $result->till)
            );
        }

        $workDays = count(array_filter($result->days, static fn ($day): bool => $day->isWorkDay === 1));
        $output->writeln(
            sprintf('<info>Trading calendar for %s: %s – %s</info>', $engine, $result->from, $result->till)
        );
        $output->writeln(sprintf('Work days: %d of %d', $workDays, count($result->days)));
        if ($result->nextWorkDay !== null) {
            $output->writeln(sprintf(
                'Next work day: %s (%s - %s)',
                $result->nextWorkDay->date,
                $result->nextWorkDay->startTime ?? '',
                $result->nextWorkDay->stopTime ?? ''
            ));
        }
        $output->writeln('');
        $output->writeln(
            '<comment>Note: ISS marks weekends with an evening session as work days;'
            . ' for the main session check the day of week.</comment>'
        );

        return Command::SUCCESS;
    }
}
