<?php

namespace App\Command\Temp;

use App\Entity\Commune;
use App\Repository\CommuneRepository;
use App\Service\Commune\CommuneRenamer;
use App\Service\Gouv\Geo\GeoCommuneService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:fix-communes-names',
    description: 'Aligne le nom des communes sur le nom officiel du COG (compatible BAN), et propage aux adresses'
)]
class FixCommunesNamesCommand extends Command
{
    public function __construct(
        private readonly CommuneRepository $communeRepository,
        private readonly CommuneRenamer $communeRenamer,
        private readonly GeoCommuneService $geoCommuneService,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche les corrections sans les enregistrer')
            ->addOption('territory', null, InputOption::VALUE_REQUIRED, 'Limiter aux territoires indiqués (zips séparés par des virgules, ex : 01,14)')
            ->addOption(
                'addresses',
                null,
                InputOption::VALUE_REQUIRED,
                'Propagation aux adresses du même code INSEE : "none" (aucune), "old-name" (ville égale à l\'ancien nom), "all" (ville différente du nouveau nom, comme l\'écran d\'édition)',
                CommuneRenamer::ADDRESSES_OLD_NAME
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $addressesMode = $input->getOption('addresses');
        if (!\in_array($addressesMode, CommuneRenamer::ADDRESSES_MODES, true)) {
            $io->error('Valeur invalide pour --addresses : none, old-name ou all');

            return Command::INVALID;
        }

        $zips = $input->getOption('territory') ? array_map('trim', explode(',', $input->getOption('territory'))) : [];
        $qb = $this->communeRepository->createQueryBuilder('c')
            ->innerJoin('c.territory', 't')
            ->where('c.communeMergedInto IS NULL')
            ->orderBy('c.codeInsee')
            ->addOrderBy('c.codePostal');
        if (!empty($zips)) {
            $qb->andWhere('t.zip IN (:zips)')->setParameter('zips', $zips);
        }
        /** @var array<Commune> $communes */
        $communes = $qb->getQuery()->getResult();

        $rows = [];
        $notInCog = [];
        $nbAddresses = 0;
        foreach ($communes as $commune) {
            $cogName = $this->geoCommuneService->getName($commune->getCodeInsee());
            if (null === $cogName) {
                $notInCog[] = \sprintf('%s (%s - %s)', $commune->getNom(true), $commune->getCodeInsee(), $commune->getCodePostal());
                continue;
            }
            $oldName = $commune->getNom(true);
            if ($oldName === $cogName) {
                continue;
            }

            $nbUpdatedAddresses = $this->communeRenamer->rename($commune, $cogName, $addressesMode);
            $nbAddresses += $nbUpdatedAddresses;

            $rows[] = [$commune->getTerritory()->getZip(), $commune->getCodeInsee(), $commune->getCodePostal(), $oldName, $cogName, $nbUpdatedAddresses];
        }

        $io->table(['Territoire', 'Code INSEE', 'Code postal', 'Ancien nom', 'Nouveau nom (COG)', 'Adresses modifiées'], $rows);
        if (!empty($notInCog)) {
            $io->warning(\sprintf("%d commune(s) non fusionnée(s) absente(s) du COG, non modifiée(s) :\n%s", \count($notInCog), implode("\n", $notInCog)));
        }

        if ($dryRun) {
            $io->note(\sprintf('Dry run : %d commune(s) et %d adresse(s) seraient modifiées.', \count($rows), $nbAddresses));

            return Command::SUCCESS;
        }

        $this->entityManager->flush();
        $io->success(\sprintf('%d commune(s) et %d adresse(s) modifiées.', \count($rows), $nbAddresses));

        return Command::SUCCESS;
    }
}
