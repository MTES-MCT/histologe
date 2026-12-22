<?php

namespace App\Command\Temp;

use App\Entity\Arrete;
use App\Entity\Enum\ArreteCreationSource;
use App\Repository\ArreteRepository;
use App\Service\Import\Arrete\ArreteImportRow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:fix-arrete-imported-dates',
    description: 'Corrige les dates des arrêtés importés avec une année sur 2 chiffres (ex: 0026 au lieu de 2026)',
)]
class FixArreteImportedDatesCommand extends Command
{
    public function __construct(
        private readonly ArreteRepository $arreteRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'dry-run',
            null,
            InputOption::VALUE_NONE,
            'If set, the command will not persist changes to the database'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        /** @var Arrete[] $arretes */
        $arretes = $this->arreteRepository->createQueryBuilder('a')
            ->where('a.arreteCreationSource = :source')
            ->andWhere('YEAR(a.dateArrete) < 100 OR (a.dateMainLevee IS NOT NULL AND YEAR(a.dateMainLevee) < 100)')
            ->setParameter('source', ArreteCreationSource::IMPORT)
            ->getQuery()
            ->getResult();

        $io->info(sprintf('%d arrêtés importés avec une date erronée.', count($arretes)));

        $fixed = [];
        $duplicates = [];
        foreach ($arretes as $arrete) {
            $dateArrete = self::fixYear($arrete->getDateArrete());
            $dateMainLevee = $arrete->getDateMainLevee() ? self::fixYear($arrete->getDateMainLevee()) : null;

            $existingArrete = $this->arreteRepository->findOneByCriteria(
                $dateArrete,
                $arrete->getArreteType(),
                $arrete->getIdentifiantParcellaire(),
                $arrete->getAddress(),
                $dateMainLevee,
                $arrete->getSyndic(),
            );

            if (null !== $existingArrete && $existingArrete->getId() !== $arrete->getId()) {
                $duplicates[] = [
                    $arrete->getId(),
                    $existingArrete->getId(),
                    $arrete->getAddress()->getFull(),
                    $dateArrete->format(ArreteImportRow::DATE_FORMAT),
                ];
                continue;
            }

            $fixed[] = [
                $arrete->getId(),
                $arrete->getAddress()->getFull(),
                $arrete->getDateArrete()->format(ArreteImportRow::DATE_FORMAT),
                $dateArrete->format(ArreteImportRow::DATE_FORMAT),
                $arrete->getDateMainLevee()?->format(ArreteImportRow::DATE_FORMAT) ?? '-',
                $dateMainLevee?->format(ArreteImportRow::DATE_FORMAT) ?? '-',
            ];

            if (!$dryRun) {
                $arrete->setDateArrete($dateArrete);
                $arrete->setDateMainLevee($dateMainLevee);
            }
        }

        if (!empty($fixed)) {
            $io->section('Arrêtés corrigés');
            $io->table(
                ['id', 'adresse', 'date arrêté (avant)', 'date arrêté (après)', 'mainlevée (avant)', 'mainlevée (après)'],
                $fixed
            );
        }

        if (!empty($duplicates)) {
            $io->section('Arrêtés ignorés (doublon déjà existant avec la date corrigée, à traiter manuellement)');
            $io->table(
                ['id arrêté erroné', 'id arrêté existant', 'adresse', 'date arrêté corrigée'],
                $duplicates
            );
        }

        if ($dryRun) {
            $io->warning(sprintf('Dry-run : %d arrêtés seraient corrigés, %d doublons ignorés.', count($fixed), count($duplicates)));

            return Command::SUCCESS;
        }

        $this->entityManager->flush();
        $io->success(sprintf('%d arrêtés corrigés, %d doublons ignorés.', count($fixed), count($duplicates)));

        return Command::SUCCESS;
    }

    /**
     * Same pivot as PHP's "y" format: 00-69 => 20xx, 70-99 => 19xx.
     */
    private static function fixYear(\DateTimeImmutable $date): \DateTimeImmutable
    {
        $year = (int) $date->format('Y');
        if ($year >= 100) {
            return $date;
        }

        return $date->setDate($year < 70 ? 2000 + $year : 1900 + $year, (int) $date->format('m'), (int) $date->format('d'));
    }
}
