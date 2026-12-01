<?php

declare(strict_types=1);

namespace Issl\AnalyticsBundle\Command;

use Issl\AnalyticsBundle\Dashboard\AnalyticsRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deletes the rows older than the retention period: the bots alone would
 * grow the tables for ever. Run it from the app's scheduler, or a cron.
 */
#[AsCommand(name: 'issl:analytics:purge', description: 'Deletes the analytics rows older than the retention period.')]
final class PurgeAnalyticsCommand extends Command
{
    public function __construct(
        private readonly AnalyticsRepository $repository,
        private readonly ClockInterface $clock,
        private readonly int $retentionDays,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'The retention period, in days', $this->retentionDays);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $days = filter_var($input->getOption('days'), \FILTER_VALIDATE_INT);
        if (!\is_int($days) || $days < 1) {
            $io->error('--days must be a positive number of days.');

            return Command::FAILURE;
        }

        $before = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->sub(new \DateInterval(\sprintf('P%dD', $days)));
        $deleted = $this->repository->purgeOlderThan($before);
        $io->success(\sprintf('%d analytics row(s) older than %d days deleted.', $deleted, $days));

        return Command::SUCCESS;
    }
}
