<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\DashboardTabPanel\TabBodyLoader;

use App\Dto\Request\CalendarEventRequest;
use App\Entity\ClubEvent;
use App\Entity\Intervention;
use App\Entity\User;
use App\Repository\ClubEventRepository;
use App\Repository\InterventionRepository;
use App\Service\DashboardTabPanel\TabBody;
use App\Service\DashboardTabPanel\TabBodyLoader\DossiersDernierActionTabBodyLoader;
use App\Service\DashboardTabPanel\TabBodyType;
use App\Service\DashboardTabPanel\TabDataManager;
use App\Service\DashboardTabPanel\TabQueryParameters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\MockClock;

class DossiersDernierActionTabBodyLoaderTest extends KernelTestCase
{
    private ClubEventRepository $clubEventRepository;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->clubEventRepository = static::getContainer()->get(ClubEventRepository::class);
    }

    public function testLoadFillsTabBodyWithExpectedData(): void
    {
        /** @var User&Stub $user */
        $user = $this->createStub(User::class);
        $user->method('isSuperAdmin')->willReturn(true);
        /** @var Security&Stub $security */
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn(true);
        $security->method('getUser')->willReturn($user);

        /** @var TabDataManager&MockObject $tabDataManager */
        $tabDataManager = $this->createMock(TabDataManager::class);
        $tabQueryParameters = new TabQueryParameters(territoireId: 42);

        $expectedData = ['data' => 'bar', 'total' => 1, 'page' => 1];
        $expectedKpi = [
            'comptes_en_attente' => 3,
            'comptes_pb_email' => 0,
            'partenaires_non_notifiables' => 2,
            'partenaires_interfaces' => 1,
            'injonctions' => 2,
            'injonctions_nouveaux_messages_usager' => 0,
            'injonctions_nouveaux_messages_bailleur' => 0,
        ];
        $expectedInterconnexion = ['hasErrorsLastDay' => false];

        $tabDataManager->expects($this->once())
            ->method('getDernierActionDossiers')
            ->with($tabQueryParameters)
            ->willReturn($expectedData);
        $tabDataManager->expects($this->once())
            ->method('countInjonctions')
            ->with($tabQueryParameters)
            ->willReturn($expectedKpi['injonctions']);
        $tabDataManager->expects($this->exactly(2))
            ->method('countInjonctionsNouveauxMessages')
            ->willReturnCallback(static fn ($_params, string $type) => match ($type) {
                'usager' => $expectedKpi['injonctions_nouveaux_messages_usager'],
                'bailleur' => $expectedKpi['injonctions_nouveaux_messages_bailleur'],
                default => '',
            });
        $tabDataManager->expects($this->once())
            ->method('countUsersPendingToArchive')
            ->with($tabQueryParameters)
            ->willReturn($expectedKpi['comptes_en_attente']);
        $tabDataManager->expects($this->once())
            ->method('countPartenairesNonNotifiables')
            ->with($tabQueryParameters)
            ->willReturn($expectedKpi['partenaires_non_notifiables']);
        $tabDataManager->expects($this->once())
            ->method('countPartenairesInterfaces')
            ->with($tabQueryParameters)
            ->willReturn($expectedKpi['partenaires_interfaces']);
        $tabDataManager->expects($this->once())
            ->method('getInterconnexions')
            ->with($tabQueryParameters)
            ->willReturn($expectedInterconnexion);

        $loader = new DossiersDernierActionTabBodyLoader(
            $security,
            $tabDataManager,
            $this->clubEventRepository,
            $this->createStub(InterventionRepository::class),
            new MockClock(),
            false,
        );
        $tabBody = new TabBody(
            type: TabBodyType::TAB_DATA_TYPE_DERNIER_ACTION_DOSSIERS,
            tabQueryParameters: $tabQueryParameters
        );

        $loader->load($tabBody);

        $data = $tabBody->getData();
        $this->assertIsArray($data);
        $this->assertSame($expectedData['data'], $data['data']);
        $this->assertSame($expectedData['total'], $tabBody->getCount());
        $this->assertSame($expectedData['page'], $data['page']);
        $this->assertSame($expectedKpi, $data['data_kpi']);
        $this->assertSame($expectedInterconnexion, $data['data_interconnexion']);
        $this->assertSame(42, $data['territory_id']);
        $this->assertSame('back/dashboard/tabs/accueil/_body_derniere_action_dossiers.html.twig', $tabBody->getTemplate());
    }

    public function testLoadFillsTabBodyWithExpectedDataAgent(): void
    {
        /** @var User&Stub $user */
        $user = $this->createStub(User::class);
        $user->method('isSuperAdmin')->willReturn(false);
        $user->method('isTerritoryAdmin')->willReturn(false);
        /** @var Security&Stub $security */
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn(true);
        $security->method('getUser')->willReturn($user);

        /** @var TabDataManager&MockObject $tabDataManager */
        $tabDataManager = $this->createMock(TabDataManager::class);
        $tabQueryParameters = new TabQueryParameters(territoireId: 42);

        $expectedData = ['data' => 'bar', 'total' => 1, 'page' => 1];

        $tabDataManager->expects($this->once())
            ->method('getDernierActionDossiers')
            ->with($tabQueryParameters)
            ->willReturn($expectedData);

        $tabDataManager->expects($this->never())
            ->method('countInjonctionsNouveauxMessages');

        $loader = new DossiersDernierActionTabBodyLoader(
            $security,
            $tabDataManager,
            $this->clubEventRepository,
            $this->createStub(InterventionRepository::class),
            new MockClock(),
            false,
        );
        $tabBody = new TabBody(
            type: TabBodyType::TAB_DATA_TYPE_DERNIER_ACTION_DOSSIERS,
            tabQueryParameters: $tabQueryParameters
        );

        $loader->load($tabBody);

        $data = $tabBody->getData();
        $this->assertIsArray($data);
        $this->assertSame($expectedData['data'], $data['data']);
        $this->assertSame($expectedData['total'], $tabBody->getCount());
        $this->assertSame($expectedData['page'], $data['page']);
        $this->assertArrayNotHasKey('data_kpi', $data);
        $this->assertArrayNotHasKey('data_interconnexion', $data);
        $this->assertSame(42, $data['territory_id']);
        $this->assertSame('back/dashboard/tabs/accueil/_body_derniere_action_dossiers.html.twig', $tabBody->getTemplate());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideNowInWeek(): iterable
    {
        yield 'lundi à minuit' => ['2026-12-21 00:00'];
        yield 'mercredi' => ['2026-12-23 10:00'];
        yield 'dimanche soir' => ['2026-12-27 23:00'];
    }

    #[DataProvider('provideNowInWeek')]
    public function testLoadWithCalendarCountsEventsOfCurrentWeekForAgent(string $now): void
    {
        /** @var User&Stub $user */
        $user = $this->createStub(User::class);
        $user->method('isSuperAdmin')->willReturn(false);
        $user->method('isTerritoryAdmin')->willReturn(false);

        // Semaine du lundi 21 au samedi 26 décembre (fin exclue : dimanche 27), filtre territoire du tableau de bord, uniquement ses dossiers
        $expectedRequest = static fn (CalendarEventRequest $request): bool => '2026-12-21' === $request->getDateDebut()
            && '2026-12-27' === $request->getDateFin()
            && '42' === $request->getTerritoire()
            && '1' === $request->getUniquementMesDossiers();

        $data = $this->loadWithCalendar($user, $now, 42, $expectedRequest, 3, 2);

        $this->assertEquals(new \DateTimeImmutable('2026-12-21 00:00'), $data['weekEvents']['start']);
        $this->assertEquals(new \DateTimeImmutable('2026-12-26 00:00'), $data['weekEvents']['end']);
        $this->assertSame(3, $data['weekEvents']['visites']);
        $this->assertSame(2, $data['weekEvents']['clubs']);
        $this->assertArrayNotHasKey('nextClubEvent', $data);
    }

    public function testLoadWithCalendarTerritoryAdminSeesAllSignalements(): void
    {
        /** @var User&Stub $user */
        $user = $this->createStub(User::class);
        $user->method('isSuperAdmin')->willReturn(false);
        $user->method('isTerritoryAdmin')->willReturn(true);

        // Ni filtre territoire, ni restriction à ses dossiers
        $expectedRequest = static fn (CalendarEventRequest $request): bool => null === $request->getTerritoire()
            && null === $request->getUniquementMesDossiers();

        $data = $this->loadWithCalendar($user, '2026-12-23 10:00', null, $expectedRequest, 0, 0);

        $this->assertSame(0, $data['weekEvents']['visites']);
        $this->assertSame(0, $data['weekEvents']['clubs']);
    }

    /**
     * Chargement avec la fonctionnalité calendrier activée.
     *
     * @param callable(CalendarEventRequest): bool $expectedRequest
     *
     * @return array<string, mixed>
     */
    private function loadWithCalendar(
        User $user,
        string $now,
        ?int $territoryId,
        callable $expectedRequest,
        int $nbVisites,
        int $nbClubs,
    ): array {
        /** @var Security&Stub $security */
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn(true);
        $security->method('getUser')->willReturn($user);

        /** @var TabDataManager&Stub $tabDataManager */
        $tabDataManager = $this->createStub(TabDataManager::class);
        $tabDataManager->method('getDernierActionDossiers')->willReturn(['data' => [], 'total' => 0, 'page' => 1]);

        /** @var InterventionRepository&MockObject $interventionRepository */
        $interventionRepository = $this->createMock(InterventionRepository::class);
        $interventionRepository->expects($this->once())
            ->method('findAllFilteredForUser')
            ->with($user, $this->callback($expectedRequest))
            ->willReturn(array_fill(0, $nbVisites, new Intervention()));

        /** @var ClubEventRepository&MockObject $clubEventRepository */
        $clubEventRepository = $this->createMock(ClubEventRepository::class);
        $clubEventRepository->expects($this->once())
            ->method('findAllFilteredForUser')
            ->with($user, $this->callback($expectedRequest))
            ->willReturn(array_fill(0, $nbClubs, new ClubEvent()));
        $clubEventRepository->expects($this->never())->method('findNextForUser');

        $loader = new DossiersDernierActionTabBodyLoader(
            $security,
            $tabDataManager,
            $clubEventRepository,
            $interventionRepository,
            new MockClock($now),
            true,
        );
        $tabBody = new TabBody(
            type: TabBodyType::TAB_DATA_TYPE_DERNIER_ACTION_DOSSIERS,
            tabQueryParameters: new TabQueryParameters(territoireId: $territoryId)
        );

        $loader->load($tabBody);

        $data = $tabBody->getData();
        $this->assertIsArray($data);

        return $data;
    }
}
