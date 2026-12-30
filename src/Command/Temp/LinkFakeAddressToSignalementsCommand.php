<?php

namespace App\Command\Temp;

use App\Entity\Address;
use App\Entity\Commune;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Signalement;
use App\Entity\Territory;
use Doctrine\ORM\EntityManagerInterface;
use Faker\Factory;
use Faker\Generator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:link-fake-address-to-signalements',
    description: 'Lie une adresse factice cohérente (code postal, code INSEE, territoire) aux signalements sans adresse et non archivés (hors production)',
)]
class LinkFakeAddressToSignalementsCommand extends Command
{
    private const int BATCH_FLUSH_SIZE = 100;
    private const int COMMUNE_LOOKUP_LIMIT = 50;
    private const int SUMMARY_TABLE_MAX_ROWS = 100;
    private const string POST_CODE_PATTERN = '/^[0-9]{5}$/';
    private const string CITY_CODE_PATTERN = '/^(?:\d{5}|2[AB]\d{3})$/i';

    /** @var array<int, list<array{city: string, postCode: string, cityCode: string, territoryId: int}>> */
    private array $communesByTerritoryCache = [];

    /** @var list<array{city: string, postCode: string, cityCode: string, territoryId: int}> */
    private array $defaultCommunesCache = [];

    private bool $defaultCommunesResolved = false;

    /** @var array<string, Address> */
    private array $addressCache = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(param: 'kernel.environment')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ('prod' === $this->environment || 'histologe' === getenv('APP')) {
            $io->error('Cette commande ne peut pas être exécutée en environnement de production.');

            return Command::FAILURE;
        }

        /** @var array<int, array{signalement: Signalement, territoryId: int|string|null}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('s AS signalement', 'IDENTITY(s.territory) AS territoryId')
            ->from(Signalement::class, 's')
            ->where('s.address IS NULL')
            ->andWhere('s.statut != :archivedStatus')
            ->setParameter('archivedStatus', SignalementStatus::ARCHIVED)
            ->orderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();

        $total = \count($rows);
        if (0 === $total) {
            $io->info('Aucun signalement sans adresse (hors ARCHIVED) à traiter.');

            return Command::SUCCESS;
        }

        $io->info(sprintf('%d signalement(s) sans adresse (hors ARCHIVED) à traiter.', $total));

        $faker = Factory::create('fr_FR');
        $updatedCount = 0;
        $skippedIds = [];
        $summaryRows = [];

        $io->progressStart($total);

        foreach ($rows as $row) {
            $signalement = $row['signalement'];
            $territoryId = null !== $row['territoryId'] ? (int) $row['territoryId'] : null;

            $communeData = $this->resolveCommuneData($territoryId, $faker);
            if (null === $communeData) {
                $skippedIds[] = $signalement->getId();
                $io->progressAdvance();
                continue;
            }

            $housenumber = mb_substr(trim($faker->buildingNumber()), 0, 10) ?: '1';
            $street = mb_substr(trim($faker->streetName()), 0, 100);
            $postCode = $communeData['postCode'];
            $cityCode = $communeData['cityCode'];
            $city = $communeData['city'];

            $address = $this->findOrCreateAddress(
                $housenumber,
                $street,
                $postCode,
                $city,
                $cityCode,
                $communeData['territoryId'],
            );
            $signalement->setAddress($address);

            ++$updatedCount;

            if (0 === $updatedCount % self::BATCH_FLUSH_SIZE) {
                $this->entityManager->flush();
            }

            if (\count($summaryRows) < self::SUMMARY_TABLE_MAX_ROWS) {
                $summaryRows[] = [
                    $signalement->getId(),
                    $signalement->getStatut()->value,
                    sprintf('%s %s', $housenumber, $street),
                    $postCode,
                    $cityCode,
                    $city,
                    $communeData['territoryId'],
                ];
            }

            $io->progressAdvance();
        }

        $io->progressFinish();

        if ($updatedCount > 0) {
            $this->entityManager->flush();
        }

        if (!empty($summaryRows)) {
            $io->section(sprintf(
                'Aperçu des adresses liées (%d/%d)',
                \count($summaryRows),
                $updatedCount
            ));
            $io->table(
                ['Signalement ID', 'Statut', 'Voie', 'Code postal', 'Code INSEE', 'Commune', 'Territory ID'],
                $summaryRows
            );
        }

        if (!empty($skippedIds)) {
            $io->error(sprintf(
                '%d signalement(s) ignoré(s) car aucune commune valide n\'a été trouvée en base (IDs: %s).',
                \count($skippedIds),
                implode(', ', $skippedIds)
            ));

            return Command::FAILURE;
        }

        $io->success(sprintf('%d signalement(s) ont été liés à une adresse factice.', $updatedCount));

        return Command::SUCCESS;
    }

    /**
     * @return array{city: string, postCode: string, cityCode: string, territoryId: int}|null
     */
    private function resolveCommuneData(?int $territoryId, Generator $faker): ?array
    {
        if (null !== $territoryId) {
            if (!\array_key_exists($territoryId, $this->communesByTerritoryCache)) {
                $communes = $this->findValidCommunes($territoryId, false, true);
                if (empty($communes)) {
                    $communes = $this->findValidCommunes($territoryId, false, false);
                }
                $this->communesByTerritoryCache[$territoryId] = $communes;
            }

            if (!empty($this->communesByTerritoryCache[$territoryId])) {
                /** @var array{city: string, postCode: string, cityCode: string, territoryId: int} $commune */
                $commune = $faker->randomElement($this->communesByTerritoryCache[$territoryId]);

                return $commune;
            }
        }

        if (!$this->defaultCommunesResolved) {
            $communes = $this->findValidCommunes(null, true, true);
            if (empty($communes)) {
                $communes = $this->findValidCommunes(null, false, true);
            }
            if (empty($communes)) {
                $communes = $this->findValidCommunes(null, false, false);
            }
            $this->defaultCommunesCache = $communes;
            $this->defaultCommunesResolved = true;
        }

        if (empty($this->defaultCommunesCache)) {
            return null;
        }

        /** @var array{city: string, postCode: string, cityCode: string, territoryId: int} $commune */
        $commune = $faker->randomElement($this->defaultCommunesCache);

        return $commune;
    }

    /**
     * @return list<array{city: string, postCode: string, cityCode: string, territoryId: int}>
     */
    private function findValidCommunes(?int $territoryId, bool $onlyActiveTerritory, bool $excludeMerged): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('c', 't')
            ->from(Commune::class, 'c')
            ->innerJoin('c.territory', 't')
            ->orderBy('c.id', 'ASC')
            ->setMaxResults(self::COMMUNE_LOOKUP_LIMIT);

        if (null !== $territoryId) {
            $qb->andWhere('t.id = :territoryId')
                ->setParameter('territoryId', $territoryId);
        }

        if ($onlyActiveTerritory) {
            $qb->andWhere('t.isActive = true');
        }

        if ($excludeMerged) {
            $qb->andWhere('c.communeMergedInto IS NULL');
        }

        /** @var Commune[] $communes */
        $communes = $qb->getQuery()->getResult();

        $validCommunes = [];
        foreach ($communes as $commune) {
            $postCode = trim($commune->getCodePostal());
            $cityCode = trim($commune->getCodeInsee());
            $communeTerritoryId = $commune->getTerritory()->getId();

            if (
                null === $communeTerritoryId
                || 1 !== preg_match(self::POST_CODE_PATTERN, $postCode)
                || 1 !== preg_match(self::CITY_CODE_PATTERN, $cityCode)
            ) {
                continue;
            }

            $validCommunes[] = [
                'city' => mb_substr($commune->getNom(true), 0, 100),
                'postCode' => $postCode,
                'cityCode' => $cityCode,
                'territoryId' => $communeTerritoryId,
            ];
        }

        return $validCommunes;
    }

    private function findOrCreateAddress(
        string $housenumber,
        string $street,
        string $postCode,
        string $city,
        string $cityCode,
        int $territoryId,
    ): Address {
        $cacheKey = mb_strtolower(sprintf('%s|%s|%s|%s', $housenumber, $street, $postCode, $cityCode));
        if (isset($this->addressCache[$cacheKey])) {
            return $this->addressCache[$cacheKey];
        }

        /** @var Address|null $existingAddress */
        $existingAddress = $this->entityManager->createQueryBuilder()
            ->select('a')
            ->from(Address::class, 'a')
            ->where('a.housenumber = :housenumber')
            ->andWhere('a.street = :street')
            ->andWhere('a.postCode = :postCode')
            ->andWhere('a.cityCode = :cityCode')
            ->setParameter('housenumber', $housenumber)
            ->setParameter('street', $street)
            ->setParameter('postCode', $postCode)
            ->setParameter('cityCode', $cityCode)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if (null !== $existingAddress) {
            $this->addressCache[$cacheKey] = $existingAddress;

            return $existingAddress;
        }

        /** @var Territory $territory */
        $territory = $this->entityManager->getReference(Territory::class, $territoryId);

        $address = (new Address())
            ->setHousenumber($housenumber)
            ->setStreet($street)
            ->setPostCode($postCode)
            ->setCity($city)
            ->setCityCode($cityCode)
            ->setTerritory($territory);

        $this->entityManager->persist($address);
        $this->addressCache[$cacheKey] = $address;

        return $address;
    }
}
