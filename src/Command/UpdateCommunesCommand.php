<?php

namespace App\Command;

use App\Entity\Commune;
use App\Factory\CommuneFactory;
use App\Repository\CommuneRepository;
use App\Service\Commune\CommuneRenamer;
use App\Service\Gouv\Geo\GeoCommuneService;
use App\Service\Import\CsvParser;
use App\Service\Signalement\ZipcodeProvider;
use App\Utils\Address\ImportCommune;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

#[AsCommand(
    name: 'app:update-communes',
    description: 'Update communes from csv file'
)]
class UpdateCommunesCommand extends Command
{
    private SymfonyStyle $io;

    /**
     * @param array<Commune> $communes
     * @param array<mixed>   $csvData
     */
    public function __construct(
        private readonly ParameterBagInterface $params,
        private readonly EntityManagerInterface $entityManager,
        private readonly CsvParser $csvParser,
        private readonly CommuneFactory $communeFactory,
        private readonly ZipcodeProvider $zipcodeProvider,
        private readonly CommuneRepository $communeRepository,
        private readonly GeoCommuneService $geoCommuneService,
        private readonly CommuneRenamer $communeRenamer,
        private array $communes = [],
        private array $csvData = [],
    ) {
        parent::__construct();
    }

    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        $this->io = new SymfonyStyle($input, $output);
        $list = $this->communeRepository->findAll();
        foreach ($list as $commune) {
            $this->communes[$commune->getCodePostal().'-'.$commune->getCodeInsee()] = $commune;
        }
        $this->csvData = $this->csvParser->parse($this->params->get('kernel.project_dir').ImportCommune::COMMUNE_LIST_CSV_PATH);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $nbUpdate = 0;
        $nbInsert = 0;
        $nbDelete = 0;

        foreach ($this->csvData as $rowData) {
            $itemCodeCommune = $rowData[ImportCommune::INDEX_CSV_CODE_COMMUNE];
            $itemCodePostal = $rowData[ImportCommune::INDEX_CSV_CODE_POSTAL];
            $itemNomCommune = $rowData[ImportCommune::INDEX_CSV_NOM_COMMUNE];

            // Le nom enregistré est celui du COG (compatible BAN), le nom du csv n'est utilisé qu'en dernier recours à l'insertion
            $cogNomCommune = $this->geoCommuneService->getName($itemCodeCommune);

            $keyCommune = $itemCodePostal.'-'.$itemCodeCommune;
            if (isset($this->communes[$keyCommune])) {
                if (null !== $cogNomCommune && $this->communes[$keyCommune]->getNom(true) !== $cogNomCommune) {
                    $this->communeRenamer->rename($this->communes[$keyCommune], $cogNomCommune);
                    ++$nbUpdate;
                }
                unset($this->communes[$keyCommune]);
                continue;
            }

            $territory = $this->zipcodeProvider->getTerritoryByInseeCode($itemCodeCommune);
            if (null === $territory) {
                $this->io->error(\sprintf('Territory not found for INSEE code %s in commune %s', $itemCodeCommune, $itemNomCommune));
                continue;
            }

            if (null === $cogNomCommune) {
                $this->io->warning(\sprintf('No commune found in COG with code INSEE %s, inserting commune %s with csv name', $itemCodeCommune, $itemNomCommune));
            }

            $new = $this->communeFactory->createInstanceFrom(
                territory: $territory,
                nom: $cogNomCommune ?? $itemNomCommune,
                codePostal: $itemCodePostal,
                codeInsee: $itemCodeCommune
            );
            $this->entityManager->persist($new);
            ++$nbInsert;
            unset($this->communes[$keyCommune]);
        }

        foreach ($this->communes as $commune) {
            $this->entityManager->remove($commune);
            ++$nbDelete;
        }

        $this->entityManager->flush();

        $this->io->success(\sprintf('Inserted %d communes', $nbInsert));
        $this->io->success(\sprintf('Updated %d communes', $nbUpdate));
        $this->io->success(\sprintf('Deleted %d communes', $nbDelete));

        return Command::SUCCESS;
    }
}
