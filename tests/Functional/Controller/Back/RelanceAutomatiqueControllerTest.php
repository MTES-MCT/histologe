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
    private const string USER_ADMIN = 'admin-01@signal-logement.fr';
    private const string ROUTE_RELANCE_AUTO_LIST = '/bo/relances-automatiques/';
    private const string SELECTOR_TBODY = '#relance-signalements-data tbody tr';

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
        $admin = $userRepository->findOneBy(['email' => self::USER_ADMIN]);
        self::assertNotNull($admin);
        $client->loginUser($admin);

        $client->request('GET', self::ROUTE_RELANCE_AUTO_LIST);

        self::assertResponseIsSuccessful();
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
        self::assertSame(
            'RL001',
            trim($client->getCrawler()->filter(self::SELECTOR_TBODY)->first()->filter('td')->eq(0)->text()),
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
        self::assertSelectorCount(1, self::SELECTOR_TBODY);
        self::assertSelectorExists('#relance-signalements-data.fr-table--responsive-array.fr-cell--multiline');
        self::assertSelectorExists(sprintf('select[name="territory"] option[value="%d"][selected]', $territoryId));
        self::assertSelectorExists('select[name="nextRelanceType"] option[value="RELANCE_2"][selected]');
        self::assertSelectorExists('select[name="eligibility"] option[value="eligible"][selected]');
        self::assertSelectorExists('select[name="orderType"] option[value="nextRelanceAt-ASC"][selected]');

        $crawler = $client->getCrawler();

        $searchForm = $crawler->filter('#relance-auto-list-filter');
        self::assertSame(self::ROUTE_RELANCE_AUTO_LIST, $searchForm->attr('action'));
        $signalementRow = $crawler->filter(self::SELECTOR_TBODY)->first();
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
        self::assertSame(self::ROUTE_RELANCE_AUTO_LIST, $resetFiltersLink);

        $client->request(
            'GET',
            sprintf(
                '/bo/relances-automatiques/?territory=%d&eligibility=eligible&nextRelanceType=RELANCE_2&page=999',
                $territoryId,
            ),
        );
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, self::SELECTOR_TBODY);
        self::assertSame(
            $lastSignalementReference,
            trim($client->getCrawler()->filter(self::SELECTOR_TBODY)->first()->filter('td')->eq(0)->text()),
        );

        $client->request(
            'GET',
            sprintf(
                '/bo/relances-automatiques/?territory=%d&eligibility=eligible&nextRelanceType=RELANCE_2&page=invalid',
                $territoryId,
            ),
        );
        self::assertResponseIsSuccessful();
        self::assertSame(
            'RL001',
            trim($client->getCrawler()->filter(self::SELECTOR_TBODY)->first()->filter('td')->eq(0)->text()),
        );
    }

    public function testAccessIsDeniedToNonAdminUsers(): void
    {
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $partner = $userRepository->findOneBy(['email' => 'user-13-01@signal-logement.fr']);
        self::assertNotNull($partner);
        $client->loginUser($partner);

        $client->request('GET', self::ROUTE_RELANCE_AUTO_LIST);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    private function createOverdueRelanceStates(int $number): void
    {
        $relanceCounts = [];
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        self::assertInstanceOf(Territory::class, $territory);

        for ($index = 1; $index <= $number; ++$index) {
            $address = new Address()
                ->setStreet('1 rue de la pagination '.$index)
                ->setCity('Marseille')
                ->setCityCode('13201')
                ->setPostCode('13001')
                ->setTerritory($territory);
            $signalement = new Signalement()
                ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
                ->setIsCguAccepted(true)
                ->setStatut(SignalementStatus::ACTIVE)
                ->setIsImported(false)
                ->setAddress($address)
                ->setReference('RL'.str_pad((string) $index, 3, '0', \STR_PAD_LEFT));
            $state = new SignalementRelanceState($signalement, RelanceType::RELANCE_2)
                ->setNextRelanceAt(new \DateTimeImmutable('2025-01-01 12:00:00'))
                ->setLastRelanceAt(new \DateTimeImmutable('2024-12-01 12:00:00'))
                ->setLastRelanceType(RelanceType::RELANCE_1)
                ->setNbRelances(0);

            $this->entityManager->persist($address);
            $this->entityManager->persist($signalement);
            $this->entityManager->persist($state);
        }

        $this->entityManager->flush();
    }
}
