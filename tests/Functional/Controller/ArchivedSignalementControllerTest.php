<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Suivi;
use App\Entity\Territory;
use App\Repository\SignalementRelanceStateRepository;
use App\Repository\SignalementRepository;
use App\Repository\UserRepository;
use App\Tests\SessionHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

class ArchivedSignalementControllerTest extends WebTestCase
{
    use SessionHelper;

    private ?KernelBrowser $client = null;
    private UserRepository $userRepository;
    private RouterInterface $router;
    private SignalementRepository $signalementRepository;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->userRepository = static::getContainer()->get(UserRepository::class);
        $this->router = static::getContainer()->get(RouterInterface::class);
        $this->signalementRepository = static::getContainer()->get(SignalementRepository::class);
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $user = $this->userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        if (isset($this->entityManager) && $this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testArchivedSignalementIndex(): void
    {
        $route = $this->router->generate('back_archived_signalements_index');
        $this->client->request('GET', $route);
        $this->assertResponseIsSuccessful();

        $this->assertSelectorTextContains('h2#desc-table', '3 signalements archivés');
    }

    public function testReactiveSignalement(): void
    {
        /** @var Signalement $signalement */
        $signalement = $this->signalementRepository->findOneBy([
            'statut' => SignalementStatus::ARCHIVED->value,
        ]);

        $route = $this->router->generate('back_archived_signalements_reactiver', [
            'uuid' => $signalement->getUuid(),
        ]);

        $this->client->request(
            'POST',
            $route,
            [
                '_token' => $this->generateCsrfToken($this->client, 'signalement_reactive_'.$signalement->getId()),
            ]
        );

        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());
        $this->assertEquals(SignalementStatus::ACTIVE, $signalement->getStatut());
    }

    public function testInvalidTokenDoesNotReactivate(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['statut' => SignalementStatus::ARCHIVED->value]);
        $route = $this->router->generate('back_archived_signalements_reactiver', ['uuid' => $signalement->getUuid()]);

        $this->client->request('POST', $route, ['_token' => 'invalid']);

        $this->assertResponseRedirects($this->router->generate('back_archived_signalements_index'));
        $this->assertSame(SignalementStatus::ARCHIVED, $signalement->getStatut());
    }

    public function testReactivationRebuildsLoopWithoutExistingState(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $signalement = $this->createArchivedSignalement();
        $dates = [
            new \DateTimeImmutable('2025-01-01 12:00:00'),
            new \DateTimeImmutable('2025-02-01 12:00:00'),
            new \DateTimeImmutable('2025-03-01 12:00:00'),
        ];
        foreach ($dates as $date) {
            $this->entityManager->persist($this->createSuivi($signalement, SuiviCategory::ASK_FEEDBACK_SENT, $date));
        }
        $this->entityManager->flush();
        self::assertNull(static::getContainer()->get(SignalementRelanceStateRepository::class)->findOneBy(['signalement' => $signalement]));

        $signalementId = $signalement->getId();
        $this->reactivate($signalement);
        $this->entityManager->clear();
        $signalementReference = $this->entityManager->getReference(Signalement::class, $signalementId);
        $state = static::getContainer()->get(SignalementRelanceStateRepository::class)->findOneBy(['signalement' => $signalementReference]);

        self::assertInstanceOf(SignalementRelanceState::class, $state);
        self::assertSame(RelanceType::RELANCE_LOOP, $state->getNextRelanceType());
        self::assertEquals($dates[2]->modify('+90 days'), $state->getNextRelanceAt());
        self::assertEquals($dates[2], $state->getLastRelanceAt());
    }

    public function testReactivationCorrectsAnObsoleteState(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $signalement = $this->createArchivedSignalement();
        $historyDate = new \DateTimeImmutable('2025-01-01 12:00:00');
        $this->entityManager->persist($this->createSuivi($signalement, SuiviCategory::MESSAGE_USAGER, $historyDate, true));
        $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_LOOP))
            ->setNextRelanceAt(new \DateTimeImmutable('2024-01-01 12:00:00'))
            ->setLastRelanceAt(new \DateTimeImmutable('2024-01-01 12:00:00'));
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $stateId = $state->getId();
        $signalementId = $signalement->getId();

        $this->reactivate($signalement);
        $this->entityManager->clear();
        $state = $this->entityManager->find(SignalementRelanceState::class, $stateId);

        self::assertNotNull($state);
        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertEquals($historyDate->modify('+45 days'), $state->getNextRelanceAt());
        self::assertNull($state->getLastRelanceAt());
        self::assertSame($signalementId, $state->getSignalement()->getId());
    }

    public function testReactivationWithoutRelevantHistoryDoesNotCreateState(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $signalement = $this->createArchivedSignalement();
        $signalementId = $signalement->getId();

        $this->reactivate($signalement);
        $this->entityManager->clear();

        $signalementReference = $this->entityManager->getReference(Signalement::class, $signalementId);
        self::assertNull(static::getContainer()->get(SignalementRelanceStateRepository::class)->findOneBy(['signalement' => $signalementReference]));
    }

    public function testImportedSignalementStateIsNotRecalculatedOnReactivation(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $signalement = $this->createArchivedSignalement(true);
        $historyDate = new \DateTimeImmutable('2025-01-01 12:00:00');
        $this->entityManager->persist($this->createSuivi($signalement, SuiviCategory::MESSAGE_USAGER, $historyDate, true));
        $staleDate = new \DateTimeImmutable('2024-01-01 12:00:00');
        $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_LOOP))
            ->setNextRelanceAt($staleDate)
            ->setLastRelanceAt($staleDate);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $signalementId = $signalement->getId();

        $this->reactivate($signalement);
        $this->entityManager->clear();
        $signalementReference = $this->entityManager->getReference(Signalement::class, $signalementId);
        $state = static::getContainer()->get(SignalementRelanceStateRepository::class)->findOneBy(['signalement' => $signalementReference]);

        self::assertInstanceOf(SignalementRelanceState::class, $state);
        self::assertSame(RelanceType::RELANCE_LOOP, $state->getNextRelanceType());
        self::assertEquals($staleDate, $state->getNextRelanceAt());
        self::assertEquals($staleDate, $state->getLastRelanceAt());
    }

    private function createArchivedSignalement(bool $isImported = false): Signalement
    {
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        self::assertInstanceOf(Territory::class, $territory);
        $address = (new Address())->setStreet('1 rue de la paix')->setCity('Marseille')
            ->setCityCode('13201')->setPostCode('13001')->setTerritory($territory);
        $signalement = (new Signalement())
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true)
            ->setStatut(SignalementStatus::ARCHIVED)
            ->setIsImported($isImported)
            ->setIsLogementVacant(false)
            ->setCreatedAt(new \DateTimeImmutable('2024-01-01 12:00:00'))
            ->setAddress($address);
        $this->entityManager->persist($address);
        $this->entityManager->persist($signalement);
        $this->entityManager->flush();

        return $signalement;
    }

    private function createSuivi(
        Signalement $signalement,
        SuiviCategory $category,
        \DateTimeImmutable $createdAt,
        bool $visible = false,
    ): Suivi {
        return (new Suivi())
            ->setSignalement($signalement)
            ->setDescription('')
            ->setCategory($category)
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory($category))
            ->setIsVisibleForUsager($visible)
            ->setCreatedAt($createdAt);
    }

    private function reactivate(Signalement $signalement): void
    {
        $route = $this->router->generate('back_archived_signalements_reactiver', ['uuid' => $signalement->getUuid()]);
        $this->client->request('POST', $route, [
            '_token' => $this->generateCsrfToken($this->client, 'signalement_reactive_'.$signalement->getId()),
        ]);
        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());
    }
}
