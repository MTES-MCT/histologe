<?php

namespace App\Command\Temp;

use App\Entity\Enum\RelanceType;
use App\Manager\RelanceStateRecalculator;
use App\Repository\Query\RelanceAuto\RelanceSuiviQuery;
use App\Repository\SignalementRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:initialize-relance-states',
    description: 'Initialise ou reconstruit les états persistants de relance à partir des suivis existants.',
)]
class InitializeRelanceStatesCommand extends Command
{
    private const int DEFAULT_BATCH_SIZE = 100;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SignalementRepository $signalementRepository,
        private readonly RelanceSuiviQuery $relanceSuiviQuery,
        private readonly RelanceStateRecalculator $recalculator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'batch-size',
            null,
            InputOption::VALUE_REQUIRED,
            'Nombre de signalements traités dans chaque lot.',
            self::DEFAULT_BATCH_SIZE,
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $batchSize = filter_var($input->getOption('batch-size'), \FILTER_VALIDATE_INT);
        if (false === $batchSize || $batchSize < 1) {
            $io->error('L’option --batch-size doit être un entier strictement positif.');

            return Command::FAILURE;
        }

        $startedAt = hrtime(true);
        try {
            $totalToProcess = $this->relanceSuiviQuery->countSignalementsToInitialize();
        } catch (\Throwable $exception) {
            $io->error(sprintf('Impossible de compter les signalements à traiter : %s', $exception->getMessage()));

            return Command::FAILURE;
        }

        $progressBar = $io->createProgressBar($totalToProcess);
        $progressBar->start();

        $treated = 0;
        $createdStates = 0;
        $recalculatedStates = 0;
        $skipped = 0;
        $typeCounts = array_fill_keys(
            array_map(static fn (RelanceType $type) => $type->value, RelanceType::cases()),
            0,
        );
        $lastSignalementId = 0;
        $currentSignalementId = null;
        $batchFirstSignalementId = null;

        try {
            while (true) {
                $signalementIds = $this->relanceSuiviQuery->findSignalementIdsToInitialize(
                    $lastSignalementId,
                    $batchSize,
                );
                if ([] === $signalementIds) {
                    break;
                }

                $batchFirstSignalementId = $signalementIds[0];
                $lastSignalementId = $signalementIds[array_key_last($signalementIds)];
                $signalementsById = [];
                foreach ($this->signalementRepository->findAllByIds($signalementIds) as $signalement) {
                    $id = $signalement->getId();
                    if (null !== $id) {
                        $signalementsById[$id] = $signalement;
                    }
                }

                $batchTreated = 0;
                $batchCreatedStates = 0;
                $batchRecalculatedStates = 0;
                $batchSkipped = 0;
                $batchTypeCounts = array_fill_keys(array_keys($typeCounts), 0);

                foreach ($signalementIds as $signalementId) {
                    $currentSignalementId = $signalementId;
                    $signalement = $signalementsById[$signalementId] ?? null;
                    if (null === $signalement) {
                        ++$batchSkipped;

                        continue;
                    }

                    $state = $this->recalculator->recalculate($signalement);
                    if (null === $state->getId()) {
                        ++$batchCreatedStates;
                    } else {
                        ++$batchRecalculatedStates;
                    }
                    ++$batchTreated;
                    ++$batchTypeCounts[$state->getNextRelanceType()->value];
                }

                $this->entityManager->flush();
                $this->entityManager->clear();

                $treated += $batchTreated;
                $createdStates += $batchCreatedStates;
                $recalculatedStates += $batchRecalculatedStates;
                $skipped += $batchSkipped;
                foreach ($batchTypeCounts as $type => $count) {
                    $typeCounts[$type] += $count;
                }
                $progressBar->advance(count($signalementIds));
                $currentSignalementId = null;
                $batchFirstSignalementId = null;
            }
        } catch (\Throwable $exception) {
            $progressBar->clear();
            if (null !== $currentSignalementId) {
                $location = sprintf('signalement #%d', $currentSignalementId);
            } elseif (null !== $batchFirstSignalementId) {
                $location = sprintf('lot commençant par le signalement #%d', $batchFirstSignalementId);
            } else {
                $location = 'la sélection';
            }
            $io->error(sprintf('Échec pendant le traitement de %s : %s', $location, $exception->getMessage()));
            $this->displayReport(
                $io,
                $totalToProcess,
                $treated,
                $createdStates,
                $recalculatedStates,
                $skipped,
                $typeCounts,
                $startedAt,
            );

            return Command::FAILURE;
        }

        $progressBar->finish();
        $io->newLine(2);
        $this->displayReport(
            $io,
            $totalToProcess,
            $treated,
            $createdStates,
            $recalculatedStates,
            $skipped,
            $typeCounts,
            $startedAt,
        );

        return Command::SUCCESS;
    }

    /**
     * @param array<string, int> $typeCounts
     */
    private function displayReport(
        SymfonyStyle $io,
        int $totalToProcess,
        int $treated,
        int $createdStates,
        int $recalculatedStates,
        int $skipped,
        array $typeCounts,
        int $startedAt,
    ): void {
        $io->section('Bilan de la reprise des états de relance');
        $io->table(
            ['Indicateur', 'Nombre'],
            [
                ['Signalements à traiter', $totalToProcess],
                ['Signalements traités', $treated],
                ['États créés', $createdStates],
                ['États existants recalculés', $recalculatedStates],
                ['Signalements ignorés (supprimés pendant le traitement)', $skipped],
                ['Durée', sprintf('%.2f s', (hrtime(true) - $startedAt) / 1_000_000_000)],
            ],
        );
        $io->table(
            ['Prochaine relance', 'Nombre'],
            array_map(static fn (RelanceType $type) => [$type->value, $typeCounts[$type->value]], RelanceType::cases()),
        );
    }
}
