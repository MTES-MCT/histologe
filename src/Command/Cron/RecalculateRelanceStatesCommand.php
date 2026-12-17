<?php

namespace App\Command\Cron;

use App\Entity\Enum\RelanceType;
use App\Repository\Query\RelanceAuto\RelanceAutoUsagerQuery;
use App\Repository\SignalementRepository;
use App\Service\RelanceAuto\RelanceStateCalculator;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

#[AsCommand(
    name: 'app:recalculate-relance-states',
    description: 'Reconstruit les états persistants de relance à partir des suivis existants.',
)]
class RecalculateRelanceStatesCommand extends AbstractCronCommand
{
    private const int DEFAULT_BATCH_SIZE = 100;
    public const string LAST_CALCULATION_AT = 'relance_auto.last_calculation_at';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SignalementRepository $signalementRepository,
        private readonly RelanceAutoUsagerQuery $relanceAutoUsagerQuery,
        private readonly RelanceStateCalculator $relanceStateCalculator,
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
        private readonly ParameterBagInterface $parameterBag,
    ) {
        parent::__construct($this->parameterBag);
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

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $batchSize = (int) $input->getOption('batch-size');
        if ($batchSize <= 0) {
            $io->error('L’option --batch-size doit être un entier strictement positif.');

            return Command::FAILURE;
        }

        $startedAt = microtime(true);

        $countSignalement = $this->relanceAutoUsagerQuery->countSignalementsToRecalculate();
        $progressBar = $io->createProgressBar($countSignalement);
        $progressBar->start();

        $treated = 0;
        $createdStates = 0;
        $recalculatedStates = 0;
        $countsTotalByRelanceType = array_fill_keys(
            array_map(static fn (RelanceType $type) => $type->value, RelanceType::cases()),
            0,
        );
        $lastSignalementId = 0;
        try {
            while (true) {
                $signalementIds = $this->relanceAutoUsagerQuery->findSignalementIdsToRecalculate(
                    $lastSignalementId,
                    $batchSize,
                );
                if ([] === $signalementIds) {
                    break;
                }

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
                $countsBatchByRelanceType = array_fill_keys(array_keys($countsTotalByRelanceType), 0);
                foreach ($signalementIds as $signalementId) {
                    $signalement = $signalementsById[$signalementId] ?? null;
                    if (null === $signalement) {
                        continue;
                    }

                    $signalementRelanceState = $this->relanceStateCalculator->calculate($signalement);
                    if (null === $signalementRelanceState->getId()) {
                        ++$batchCreatedStates;
                    } else {
                        ++$batchRecalculatedStates;
                    }
                    ++$batchTreated;
                    ++$countsBatchByRelanceType[$signalementRelanceState->getNextRelanceType()->value];
                }

                $this->entityManager->flush();
                $this->entityManager->clear();

                $treated += $batchTreated;
                $createdStates += $batchCreatedStates;
                $recalculatedStates += $batchRecalculatedStates;
                foreach ($countsBatchByRelanceType as $type => $count) {
                    $countsTotalByRelanceType[$type] += $count;
                }
                $progressBar->advance(count($signalementIds));
            }
        } catch (\Throwable $exception) {
            $progressBar->clear();
            $errorMessage = sprintf('Échec pendant le traitement : %s', $exception->getMessage());
            $this->logger->error($errorMessage);
            $io->error($errorMessage);

            return Command::FAILURE;
        }

        $progressBar->finish();
        $io->newLine(2);
        $this->displayReport(
            $io,
            $countSignalement,
            $treated,
            $createdStates,
            $recalculatedStates,
            $countsTotalByRelanceType,
            $startedAt,
        );

        $cacheItem = $this->cache->getItem(self::LAST_CALCULATION_AT);
        $cacheItem->set(new \DateTimeImmutable());
        $cacheItem->expiresAfter(null);

        $this->cache->save($cacheItem);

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
        array $typeCounts,
        float $startedAt,
    ): void {
        $io->section('Bilan de la reprise des états de relance');
        $io->table(
            ['Indicateur', 'Nombre'],
            [
                ['Signalements à traiter', $totalToProcess],
                ['Signalements traités', $treated],
                ['États créés', $createdStates],
                ['États existants recalculés', $recalculatedStates],
                ['Durée', sprintf('%.2f s', microtime(true) - $startedAt)],
            ],
        );
        $io->table(
            ['Prochaine relance', 'Nombre'],
            array_map(static fn (RelanceType $type) => [$type->value, $typeCounts[$type->value]], RelanceType::cases()),
        );
    }
}
