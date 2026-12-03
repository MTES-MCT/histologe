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

    public function testAdminCanFilterKpiAndPaginateTheSignalementList(): void
    {
        $client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->entityManager->getConnection();
        $this->connection->beginTransaction();
        $this->createOverdueRelanceStates(26);
        $signalementUuid = $this->connection->fetchOne(
            'SELECT uuid FROM signalement WHERE reference = :reference',
            ['reference' => 'RL026'],
        );
        self::assertIsString($signalementUuid);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $admin = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        self::assertNotNull($admin);
        $client->loginUser($admin);

        $client->request(
            'GET',
            '/bo/statistiques/relances/?eligibility=eligible&nextRelanceType=RELANCE_2&indicator=toSend&page=2',
        );

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#relance-signalements-data');
        self::assertSelectorTextContains('#relance-list-title', 'Signalements suivis');
        self::assertSelectorCount(1, '#relance-signalements-data tbody tr');
        self::assertSelectorExists('#relance-signalements-data.fr-table--responsive-array.fr-cell--multiline');
        self::assertSelectorExists('input[type="hidden"][name="indicator"][value="toSend"]');
        self::assertSelectorTextContains('body', 'Liste filtrée selon le KPI « Relances à envoyer ».');

        $crawler = $client->getCrawler();
        self::assertCount(0, $crawler->filter('.relance-statistics-kpis a'));
        $signalementRow = $crawler->filter('#relance-signalements-data tbody tr')->first();
        self::assertSame('RL026', trim($signalementRow->filter('td')->first()->text()));
        self::assertCount(0, $signalementRow->filter('td')->first()->filter('a'));
        $viewLink = $signalementRow->filter('td')->last()->filter('a.fr-btn');
        self::assertCount(1, $viewLink);
        self::assertStringContainsString($signalementUuid, $viewLink->attr('href'));
        self::assertSame('Voir le signalement #RL026', $viewLink->attr('aria-label'));
        $previousPageLink = $crawler->filter('.fr-pagination__link--prev')->attr('href');
        self::assertNotNull($previousPageLink);
        self::assertStringContainsString('eligibility=eligible', $previousPageLink);
        self::assertStringContainsString('nextRelanceType=RELANCE_2', $previousPageLink);
        self::assertStringContainsString('indicator=toSend', $previousPageLink);
        self::assertStringContainsString('page=1', $previousPageLink);

        $resetKpiLink = $crawler->filterXPath('//a[normalize-space(.)="Réinitialiser le filtre du KPI"]')->attr('href');
        self::assertNotNull($resetKpiLink);
        self::assertStringContainsString('eligibility=eligible', $resetKpiLink);
        self::assertStringContainsString('nextRelanceType=RELANCE_2', $resetKpiLink);
        self::assertStringNotContainsString('indicator=', $resetKpiLink);
    }

    public function testAccessIsDeniedToNonAdminUsers(): void
    {
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $partner = $userRepository->findOneBy(['email' => 'user-13-01@signal-logement.fr']);
        self::assertNotNull($partner);
        $client->loginUser($partner);

        $client->request('GET', '/bo/statistiques/relances/');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    private function createOverdueRelanceStates(int $number): void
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
                ->setLastRelanceType(RelanceType::RELANCE_1);

            $this->entityManager->persist($address);
            $this->entityManager->persist($signalement);
            $this->entityManager->persist($state);
        }

        $this->entityManager->flush();
    }
}
