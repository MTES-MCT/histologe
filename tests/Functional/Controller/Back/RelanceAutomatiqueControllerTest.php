<?php

namespace App\Tests\Functional\Controller\Back;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Territory;
use App\Repository\UserRepository;
use App\Service\ListFilters\SearchRelanceAuto;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class RelanceAutomatiqueControllerTest extends WebTestCase
{
    private ?Connection $connection = null;

    private ?EntityManagerInterface $entityManager = null;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
    }

    protected function tearDown(): void
    {
        if (null !== $this->connection && $this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }

        $this->entityManager?->clear();
        parent::tearDown();
    }

    public function testAdminCanFilterAndPaginateTheSignalementList(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->entityManager->getConnection();
        $this->connection->beginTransaction();
        $pageSize = (int) static::getContainer()->getParameter('standard_max_list_pagination');
        $signalementsCount = $pageSize + 1;
        $this->createOverdueRelanceStates($signalementsCount);
        $lastSignalementReference = 'RL'.str_pad((string) $signalementsCount, 3, '0', \STR_PAD_LEFT);
        $signalementUuid = $this->connection->fetchOne(
            'SELECT uuid FROM signalement WHERE reference = :reference',
            ['reference' => $lastSignalementReference],
        );
        self::assertIsString($signalementUuid);
        $territoryId = $this->connection->fetchOne('SELECT id FROM territory WHERE zip = :zip', ['zip' => '13']);
        self::assertIsNumeric($territoryId);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $admin = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        self::assertNotNull($admin);
        $client->loginUser($admin);

        $client->request('GET', '/bo/relances-automatiques/');

        self::assertResponseIsSuccessful();
        self::assertSame('1', trim($client->getCrawler()->filter('#relance-signalements-pagination [aria-current="page"]')->text()));
        self::assertCount(0, $client->getCrawler()->filter('.relance-statistics-kpis a'));
        self::assertSelectorExists(sprintf(
            'select[name="orderType"] option[value="%s"][selected]',
            SearchRelanceAuto::DEFAULT_ORDER_TYPE,
        ));

        $client->request(
            'GET',
            sprintf(
                '/bo/relances-automatiques/?territory=%d&eligibility=eligible&nextRelanceType=RELANCE_2&orderType=nextRelanceAt-ASC',
                $territoryId,
            ),
        );
        self::assertResponseIsSuccessful();
        self::assertSame('1', trim($client->getCrawler()->filter('#relance-signalements-pagination [aria-current="page"]')->text()));
        self::assertSame(
            'RL001',
            trim($client->getCrawler()->filter('#relance-signalements-data tbody tr')->first()->filter('td')->eq(0)->text()),
        );

        $client->request(
            'GET',
            sprintf(
                '/bo/relances-automatiques/?territory=%d&eligibility=eligible&nextRelanceType=RELANCE_2&orderType=nextRelanceAt-ASC&page=2',
                $territoryId,
            ),
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#relance-signalements-data');
        self::assertSelectorTextContains('#relance-list-title', '51 signalements');
        self::assertSelectorCount(1, '#relance-signalements-data tbody tr');
        self::assertSelectorExists('#relance-signalements-data.fr-table--responsive-array.fr-cell--multiline');
        self::assertSelectorExists(sprintf('select[name="territory"] option[value="%d"][selected]', $territoryId));
        self::assertSelectorExists('select[name="nextRelanceType"] option[value="RELANCE_2"][selected]');
        self::assertSelectorExists('select[name="eligibility"] option[value="eligible"][selected]');
        self::assertSelectorExists('select[name="orderType"] option[value="nextRelanceAt-ASC"][selected]');

        $crawler = $client->getCrawler();

        $searchForm = $crawler->filter('#relance-auto-list-filter');
        self::assertSame('/bo/relances-automatiques/', $searchForm->attr('action'));
        self::assertCount(0, $searchForm->filter('input[name="page"]'));
        self::assertCount(1, $searchForm->filterXPath('.//h2[@id="relance-list-title"]/ancestor::section/following-sibling::section[1]//select[@name="orderType"]'));
        $signalementRow = $crawler->filter('#relance-signalements-data tbody tr')->first();
        self::assertSame($lastSignalementReference, trim($signalementRow->filter('td')->eq(0)->text()));
        self::assertCount(0, $signalementRow->filter('td')->eq(0)->filter('a'));
        $viewLink = $signalementRow->filter('td')->last()->filter('a.fr-btn');
        self::assertCount(1, $viewLink);
        self::assertStringContainsString($signalementUuid, $viewLink->attr('href'));
        self::assertSame('Voir le signalement #'.$lastSignalementReference, $viewLink->attr('aria-label'));
        $previousPageLink = $crawler->filter('.fr-pagination__link--prev')->attr('href');
        self::assertNotNull($previousPageLink);
        self::assertStringContainsString('territory='.$territoryId, $previousPageLink);
        self::assertStringContainsString('eligibility=eligible', $previousPageLink);
        self::assertStringContainsString('nextRelanceType=RELANCE_2', $previousPageLink);
        self::assertStringContainsString('orderType=nextRelanceAt-ASC', $previousPageLink);
        self::assertStringContainsString('page=1', $previousPageLink);

        $resetFiltersLink = $crawler->filterXPath('//a[normalize-space(.)="Réinitialiser les résultats"]')->attr('href');
        self::assertSame('/bo/relances-automatiques/', $resetFiltersLink);

        $client->request(
            'GET',
            sprintf(
                '/bo/relances-automatiques/?territory=%d&eligibility=eligible&nextRelanceType=RELANCE_2&page=999',
                $territoryId,
            ),
        );
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '#relance-signalements-data tbody tr');
        self::assertSame(
            $lastSignalementReference,
            trim($client->getCrawler()->filter('#relance-signalements-data tbody tr')->first()->filter('td')->eq(0)->text()),
        );
        self::assertSame('2', trim($client->getCrawler()->filter('#relance-signalements-pagination [aria-current="page"]')->text()));

        $client->request(
            'GET',
            sprintf(
                '/bo/relances-automatiques/?territory=%d&eligibility=eligible&nextRelanceType=RELANCE_2&page=invalid',
                $territoryId,
            ),
        );
        self::assertResponseIsSuccessful();
        self::assertSame('1', trim($client->getCrawler()->filter('#relance-signalements-pagination [aria-current="page"]')->text()));
        self::assertSame(
            'RL001',
            trim($client->getCrawler()->filter('#relance-signalements-data tbody tr')->first()->filter('td')->eq(0)->text()),
        );
    }

    public function testInvalidSearchFiltersFallBackToDefaults(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $admin = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        self::assertNotNull($admin);
        $client->loginUser($admin);

        $client->request('GET', '/bo/relances-automatiques/?nextRelanceType=NOT_A_RELANCE&eligibility=unknown');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[name="nextRelanceType"] option[value=""]');
        self::assertSelectorExists('select[name="eligibility"] option[value="eligible"][selected]');
        self::assertSelectorExists('select[name="deadlineStatus"] option[value="all"][selected]');
        self::assertSelectorExists(sprintf(
            'select[name="orderType"] option[value="%s"][selected]',
            SearchRelanceAuto::DEFAULT_ORDER_TYPE,
        ));
    }

    public function testInvalidOrderTypeUsesDefaultAndPreservesOtherFilters(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->entityManager->getConnection();
        $this->connection->beginTransaction();
        $this->createOverdueRelanceStates(2);

        $territoryId = $this->connection->fetchOne('SELECT id FROM territory WHERE zip = :zip', ['zip' => '13']);
        self::assertIsNumeric($territoryId);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $admin = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        self::assertNotNull($admin);
        $client->loginUser($admin);

        $client->request(
            'GET',
            sprintf('/bo/relances-automatiques/?territory=%d&eligibility=eligible&orderType=not-allowed&page=2', $territoryId),
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(sprintf('select[name="territory"] option[value="%d"][selected]', $territoryId));
        self::assertSelectorExists('select[name="eligibility"] option[value="eligible"][selected]');
        self::assertSelectorExists(sprintf(
            'select[name="orderType"] option[value="%s"][selected]',
            SearchRelanceAuto::DEFAULT_ORDER_TYPE,
        ));
        self::assertSelectorCount(2, '#relance-signalements-data tbody tr');
        self::assertSelectorCount(0, '#relance-signalements-pagination');
        self::assertCount(0, $client->getCrawler()->filter('#relance-auto-list-filter input[name="page"]'));

        $client->request(
            'GET',
            sprintf('/bo/relances-automatiques/?territory=%d&eligibility=eligible&orderType=', $territoryId),
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(sprintf('select[name="territory"] option[value="%d"][selected]', $territoryId));
        self::assertSelectorExists(sprintf(
            'select[name="orderType"] option[value="%s"][selected]',
            SearchRelanceAuto::DEFAULT_ORDER_TYPE,
        ));
    }

    public function testSignalementListShowsRelanceCountWithDashboardBadgeColors(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->entityManager->getConnection();
        $this->connection->beginTransaction();

        $relanceCounts = [0, 3, 4, 10, 11];
        $this->createOverdueRelanceStates(count($relanceCounts), $relanceCounts);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $admin = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        self::assertNotNull($admin);
        $client->loginUser($admin);

        $client->request('GET', '/bo/relances-automatiques/');

        self::assertResponseIsSuccessful();
        $rows = $client->getCrawler()->filter('#relance-signalements-data tbody tr');
        self::assertCount(count($relanceCounts), $rows);
        $expectedBadgeClasses = [
            'fr-badge--new',
            'fr-badge--new',
            'fr-badge--warning',
            'fr-badge--warning',
            'fr-badge--error',
        ];

        foreach ($relanceCounts as $index => $relanceCount) {
            $badge = $rows->eq($index)->filter('td')->eq(2)->filter('.fr-badge');
            self::assertSame((string) $relanceCount, trim($badge->text()));
            self::assertSame('fr-badge fr-badge--no-icon '.$expectedBadgeClasses[$index], $badge->attr('class'));
        }

        $client->request('GET', '/bo/relances-automatiques/?nextRelanceType=RELANCE_1');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#relance-signalements-data tbody tr', 'Aucun signalement ne correspond aux filtres.');
        self::assertSelectorExists('#relance-signalements-data tbody tr td[colspan="9"]');
    }

    public function testAccessIsDeniedToNonAdminUsers(): void
    {
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $partner = $userRepository->findOneBy(['email' => 'user-13-01@signal-logement.fr']);
        self::assertNotNull($partner);
        $client->loginUser($partner);

        $client->request('GET', '/bo/relances-automatiques/');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    /** @param list<int> $relanceCounts */
    private function createOverdueRelanceStates(int $number, array $relanceCounts = []): void
    {
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        self::assertInstanceOf(Territory::class, $territory);

        for ($index = 1; $index <= $number; ++$index) {
            $address = (new Address())
                ->setStreet('1 rue de la pagination '.$index)
                ->setCity('Marseille')
                ->setCityCode('13201')
                ->setPostCode('13001')
                ->setTerritory($territory);
            $signalement = (new Signalement())
                ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
                ->setIsCguAccepted(true)
                ->setStatut(SignalementStatus::ACTIVE)
                ->setIsImported(false)
                ->setAddress($address)
                ->setReference('RL'.str_pad((string) $index, 3, '0', \STR_PAD_LEFT));
            $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_2))
                ->setNextRelanceAt(new \DateTimeImmutable('2025-01-01 12:00:00'))
                ->setLastRelanceAt(new \DateTimeImmutable('2024-12-01 12:00:00'))
                ->setLastRelanceType(RelanceType::RELANCE_1)
                ->setNbRelances($relanceCounts[$index - 1] ?? 0);

            $this->entityManager->persist($address);
            $this->entityManager->persist($signalement);
            $this->entityManager->persist($state);
        }

        $this->entityManager->flush();
    }
}
