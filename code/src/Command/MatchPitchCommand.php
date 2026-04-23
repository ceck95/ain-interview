<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\InvestorRepositoryInterface;
use App\Repository\PitchRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:match-pitch',
    description: 'Find investors whose preferences match a pitch.',
)]
final class MatchPitchCommand extends Command
{
    public function __construct(
        private readonly PitchRepositoryInterface $pitches,
        private readonly InvestorRepositoryInterface $investors,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('pitchId', InputArgument::REQUIRED, 'ID of the pitch to match against.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io  = new SymfonyStyle($input, $output);
        $raw = (string) $input->getArgument('pitchId');

        if (!ctype_digit($raw)) {
            $io->error('pitchId must be a positive integer.');

            return Command::INVALID;
        }

        $pitchId = (int) $raw;
        $pitch   = $this->pitches->find($pitchId);

        if ($pitch === null) {
            $io->error(sprintf('Pitch #%d not found.', $pitchId));

            return Command::FAILURE;
        }

        $matched = $this->investors->findMatchingPitch($pitch);

        $io->section(sprintf('Pitch #%d — %s', $pitch->id(), $pitch->title()));
        $io->writeln(sprintf(
            'industry=%s, funding=%d, location=%s',
            $pitch->industry(),
            $pitch->fundingAmount(),
            $pitch->location(),
        ));

        if ($matched === []) {
            $io->warning('No matching investors.');

            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($matched as $investor) {
            $rows[] = [$investor->id(), $investor->name(), $investor->email()];
        }

        $io->table(['ID', 'Name', 'Email'], $rows);
        $io->success(sprintf('%d matched investor(s).', count($matched)));

        return Command::SUCCESS;
    }
}
