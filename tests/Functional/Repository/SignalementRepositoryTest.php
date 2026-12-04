<?php

namespace App\Tests\Functional\Repository;

use App\Entity\Address;
use App\Entity\Affectation;
use App\Entity\EmailDeliveryIssue;
use App\Entity\Enum\AffectationStatus;
use App\Entity\Enum\BrevoEvent;
use App\Entity\Enum\Qualification;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\Suivi;
use App\Entity\Territory;
use App\Entity\User;
use App\Repository\AffectationRepository;
use App\Repository\Query\Address\AddressesHistoryQuery;
use App\Repository\SignalementRepository;
use App\Repository\SuiviRepository;
use App\Repository\TerritoryRepository;
use App\Repository\UserRepository;
use App\Service\ListFilters\SearchSignalementInjonction;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

class SignalementRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        /** @var ManagerRegistry $doctrine */
        $doctrine = $kernel->getContainer()->get('doctrine');

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $doctrine->getManager();

        $this->entityManager = $entityManager;
    }

    /**
     * @throws NonUniqueResultException
     */
    public function testFindByReferenceChunkThrowException(): void
    {
        $this->expectException(NonUniqueResultException::class);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = $this->entityManager->getRepository(Territory::class);
        $territory = $territoryRepository->findOneBy(['zip' => '01']);

        $signalementRepository->findByReferenceChunk(
            $territory,
            '2022-1'
        );
    }

    /**
     * @throws NonUniqueResultException
     */
    public function testFindByReferenceChunk(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = $this->entityManager->getRepository(Territory::class);
        $territory = $territoryRepository->findOneBy(['zip' => '01']);

        $signalement = $signalementRepository->findByReferenceChunk(
            $territory,
            '2022-14'
        );

        $this->assertEquals('01', $signalement->getAddress()->getTerritory()->getZip());
    }

    public function testSignalementHasRSD(): void
    {
        /** @var Signalement $signalement */
        $signalement = $this->entityManager->getRepository(Signalement::class)->findOneBy(['reference' => '2024-01']);

        $this->assertTrue($signalement->hasQualificaton(Qualification::RSD));
    }

    public function testSignalementHasNotRSD(): void
    {
        /** @var Signalement $signalement */
        $signalement = $this->entityManager->getRepository(Signalement::class)->findOneBy(['reference' => '2024-02']);

        $this->assertTrue($signalement->hasQualificaton(Qualification::RSD));
    }

    public function testFindAllArchived(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        $signalementsArchived = $signalementRepository->findAllArchived(1, 50, null, null);
        $this->assertEquals(3, \count($signalementsArchived));
    }

    public function testFindAllArchivedTerritory(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = $this->entityManager->getRepository(Territory::class);
        $territory = $territoryRepository->findOneBy(['zip' => '13']);
        $signalementsArchived = $signalementRepository->findAllArchived(1, 50, $territory, null);
        $this->assertEquals(1, \count($signalementsArchived));
    }

    public function testFindAllArchivedReference(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        $signalementsArchived = $signalementRepository->findAllArchived(1, 50, null, '2024-04');
        $this->assertEquals(1, \count($signalementsArchived));
    }

    public function testFindAllForEmailAndAddressWithTiersValueDouble(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        $emailExistingSignalements = $signalementRepository->findAllForEmailAndAddress(
            'admin-partenaire-13-01@signal-logement.fr',
            '3 rue Mars',
            '13015',
            'Marseille',
            true,
            'Fragione'
        );
        $this->assertEquals(1, \count($emailExistingSignalements));
    }

    public function testFindAllForEmailAndAddressWithTiersValueNoDouble(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        $emailExistingSignalements = $signalementRepository->findAllForEmailAndAddress(
            'admin-partenaire-13-01@signal-logement.fr',
            '3 rue Mars',
            '13015',
            'Marseille',
            true,
            'Mussard'
        );
        $this->assertEquals(0, \count($emailExistingSignalements));
    }

    public function testFindAllForEmailAndAddressWithNullValue(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        $emptyEmailExistingSignalements = $signalementRepository->findAllForEmailAndAddress(null, null, null, null);
        $this->assertEmpty($emptyEmailExistingSignalements);
    }

    public function testfindOnSameAddress(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        $signalement = $signalementRepository->findOneBy(['reference' => '2025-09']);

        $signalementsOnSameAddress = $signalementRepository->findOnSameAddress(
            $signalement,
            [],
            SignalementStatus::excludedStatuses(),
        );
        $this->assertCount(1, $signalementsOnSameAddress);

        $new = new Signalement();
        $newAddress = new Address();
        $newAddress->setHousenumber($signalement->getAddress()->getHousenumber());
        $newAddress->setStreet($signalement->getAddress()->getStreet());
        $newAddress->setPostCode($signalement->getAddress()->getPostCode());
        $newAddress->setCityCode($signalement->getAddress()->getCityCode());
        $newAddress->setTerritory($signalement->getAddress()->getTerritory());
        $new->setAddress($newAddress);

        $signalementsOnSameAddress = $signalementRepository->findOnSameAddress($new);
        $this->assertCount(2, $signalementsOnSameAddress);
    }

    public function testFindOneForLoginBailleur(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);

        $referenceInjonction = 'INJ-2364';
        $loginBailleur = 'XXXX-XXXX-XXXX-XXXX';
        $signalement = $signalementRepository->findOneForLoginBailleur($referenceInjonction, $loginBailleur);
        $this->assertInstanceOf(Signalement::class, $signalement);

        $referenceInjonction = 'inj-2364';
        $loginBailleur = 'XXXX-XXXX-XXXX-XXXX';
        $signalement = $signalementRepository->findOneForLoginBailleur($referenceInjonction, $loginBailleur);
        $this->assertInstanceOf(Signalement::class, $signalement);

        $referenceInjonction = 'PLOP-2364';
        $loginBailleur = 'XXXX-XXXX-XXXX-XXXX';
        $signalement = $signalementRepository->findOneForLoginBailleur($referenceInjonction, $loginBailleur);
        $this->assertNull($signalement);
    }

    public function testGetActiveSignalementsForUserRT(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        /** @var UserRepository $userRepository */
        $userRepository = $this->entityManager->getRepository(User::class);

        $user = $userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);

        $count = $signalementRepository->getActiveSignalementsForUser($user, true);
        $expected = \count($signalementRepository->findByWithAddressCriteria(['address.territory' => 13, 's.statut' => SignalementStatus::ACTIVE]));
        $this->assertEquals($expected, $count);
    }

    public function testGetActiveSignalementsForUserAgent(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        /** @var UserRepository $userRepository */
        $userRepository = $this->entityManager->getRepository(User::class);
        /** @var AffectationRepository $affectationRepository */
        $affectationRepository = $this->entityManager->getRepository(Affectation::class);

        $user = $userRepository->findOneBy(['email' => 'admin-partenaire-13-01@signal-logement.fr']);

        $count = $signalementRepository->getActiveSignalementsForUser($user, true);
        $affectations = $affectationRepository->findBy(['partner' => $user->getPartners()->first(), 'statut' => AffectationStatus::ACCEPTED]);

        $this->assertEquals(\count($affectations), $count);
    }

    public function testGetActiveSignalementsWithInteractionsForUserRT(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        /** @var UserRepository $userRepository */
        $userRepository = $this->entityManager->getRepository(User::class);
        /** @var SuiviRepository $suiviRepository */
        $suiviRepository = $this->entityManager->getRepository(Suivi::class);
        /** @var AffectationRepository $affectationRepository */
        $affectationRepository = $this->entityManager->getRepository(Affectation::class);

        $user = $userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);

        $count = $signalementRepository->getActiveSignalementsWithInteractionsForUser($user, true);
        $suivis = $suiviRepository->findBy(['createdBy' => $user]);
        $signaleementsIds = [];
        foreach ($suivis as $suivi) {
            if (SignalementStatus::ACTIVE === $suivi->getSignalement()->getStatut()) {
                $signaleementsIds[$suivi->getSignalement()->getId()] = $suivi->getSignalement()->getId();
            }
        }
        $affectation = $affectationRepository->findBy(['statut' => AffectationStatus::ACCEPTED, 'answeredBy' => $user]);
        foreach ($affectation as $aff) {
            if (SignalementStatus::ACTIVE === $aff->getSignalement()->getStatut()) {
                $signaleementsIds[$aff->getSignalement()->getId()] = $aff->getSignalement()->getId();
            }
        }

        $this->assertEquals(\count($signaleementsIds), $count);
    }

    public function testGetActiveSignalementsWithInteractionsForUserAgent(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        /** @var UserRepository $userRepository */
        $userRepository = $this->entityManager->getRepository(User::class);
        /** @var SuiviRepository $suiviRepository */
        $suiviRepository = $this->entityManager->getRepository(Suivi::class);
        /** @var AffectationRepository $affectationRepository */
        $affectationRepository = $this->entityManager->getRepository(Affectation::class);

        $user = $userRepository->findOneBy(['email' => 'admin-partenaire-13-01@signal-logement.fr']);

        $count = $signalementRepository->getActiveSignalementsWithInteractionsForUser($user, true);
        $suivis = $suiviRepository->findBy(['createdBy' => $user]);
        $signaleementsIds = [];
        foreach ($suivis as $suivi) {
            if (SignalementStatus::ACTIVE === $suivi->getSignalement()->getStatut()) {
                $signaleementsIds[$suivi->getSignalement()->getId()] = $suivi->getSignalement()->getId();
            }
        }
        $affectation = $affectationRepository->findBy(['statut' => AffectationStatus::ACCEPTED, 'answeredBy' => $user]);
        foreach ($affectation as $aff) {
            if (SignalementStatus::ACTIVE === $aff->getSignalement()->getStatut()) {
                $signaleementsIds[$aff->getSignalement()->getId()] = $aff->getSignalement()->getId();
            }
        }

        $this->assertEquals(\count($signaleementsIds), $count);
    }

    public function testFindInjonctionBeforeDateWithoutAnswer(): void
    {
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+1 month'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);

        $beforeDate = new \DateTimeImmutable('-3 weeks');
        $signalements = $signalementRepository->findInjonctionBeforeDateWithoutAnswer($beforeDate);
        $this->assertCount(0, $signalements);

        $beforeDate = $mockClock->now()->modify('-3 weeks');
        $signalements = $signalementRepository->findInjonctionBeforeDateWithoutAnswer($beforeDate);
        $this->assertCount(1, $signalements);
    }

    public function testFindInjonctionToRemindAnswerBailleur(): void
    {
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+1 month'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);

        $beforeDate = new \DateTimeImmutable('-16 days');
        $signalements = $signalementRepository->findInjonctionToRemindAnswerBailleur($beforeDate);
        $this->assertCount(0, $signalements);

        $beforeDate = $mockClock->now();
        $signalements = $signalementRepository->findInjonctionToRemindAnswerBailleur($beforeDate);
        $this->assertCount(1, $signalements);
    }

    public function testFindInjonctionToRemindBailleur(): void
    {
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+1 month'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);

        $beforeDate = new \DateTimeImmutable('-1 month');
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'bailleur');
        $this->assertCount(0, $signalements);

        $beforeDate = $mockClock->now()->modify('-1 month');
        $signalements = $signalementRepository->findInjonctionBeforeDateWithoutAnswer($beforeDate);
        $this->assertCount(1, $signalements);
    }

    public function testFindInjonctionToRemindBailleurAskedForCloture(): void
    {
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+1 month'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);

        // Vérification initiale : le suivi bailleur fixture récent de 2025-000000000012 bloque (beforeDate=now-1mois)
        $beforeDate = new \DateTimeImmutable('-1 month');
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'bailleur');
        $this->assertCount(0, $signalements);

        // À beforeDate=now, le suivi bailleur fixture de 2025-000000000012 (créé avant now) ne bloque plus → 1 rappel
        $beforeDate = $mockClock->now()->modify('-1 month'); // = now
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'bailleur');
        $this->assertCount(1, $signalements);

        // Le bailleur de 2025-000000000012 demande la clôture de l'injonction
        $signalement = $signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);

        $suivi = (new Suivi())
            ->setSignalement($signalement)
            ->setDescription('Les travaux sont terminés, merci de clôturer le signalement.')
            ->setCategory(SuiviCategory::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR)
            ->setIsVisibleForBailleur(true)
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory(SuiviCategory::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR))
            ->setCreatedAt(new \DateTimeImmutable('+2 weeks'));
        $this->entityManager->persist($suivi);
        $this->entityManager->flush();

        // À beforeDate=now : la demande de clôture du bailleur exclut définitivement le signalement des rappels
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'bailleur');
        $this->assertCount(0, $signalements);

        // Même bien après la demande de clôture, le signalement reste exclu des rappels
        $beforeDate = (new \DateTimeImmutable('+7 weeks'))->modify('-1 month');
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'bailleur');
        $this->assertCount(0, $signalements);
    }

    public function testFindInjonctionToRemindUsagerAskedForCloture(): void
    {
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+1 month'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);

        // Vérification initiale : le rappel fixture de 2025-000000000012 (-35 jours) bloque (beforeDate=now-2mois)
        $beforeDate = new \DateTimeImmutable('-2 months');
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager', isUsagerSecondReminder: true);
        $this->assertCount(0, $signalements);

        // À beforeDate=now, le rappel fixture de 2025-000000000012 ne bloque plus → 1 rappel « 2 mois »
        $beforeDate = $mockClock->now()->modify('-1 month'); // = now
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager', isUsagerSecondReminder: true);
        $this->assertCount(1, $signalements);

        // Le bailleur de 2025-000000000012 demande la clôture de l'injonction
        $signalement = $signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);

        $suivi = (new Suivi())
            ->setSignalement($signalement)
            ->setDescription('Les travaux sont terminés, merci de clôturer le signalement.')
            ->setCategory(SuiviCategory::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR)
            ->setIsVisibleForBailleur(true)
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory(SuiviCategory::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR))
            ->setCreatedAt(new \DateTimeImmutable('+2 weeks'));
        $this->entityManager->persist($suivi);
        $this->entityManager->flush();

        // À beforeDate=now : la demande de clôture du bailleur exclut le suivi mensuel classique côté usager,
        // qui est remplacé par les relances dédiées de la démarche de clôture
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager');
        $this->assertCount(0, $signalements);
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager', isUsagerSecondReminder: true);
        $this->assertCount(0, $signalements);

        // Même bien après la demande de clôture, le signalement reste exclu des rappels mensuels classiques
        $beforeDate = (new \DateTimeImmutable('+7 weeks'))->modify('-1 month');
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager');
        $this->assertCount(0, $signalements);
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager', isUsagerSecondReminder: true);
        $this->assertCount(0, $signalements);
    }

    public function testFindInjonctionToRemindUsager(): void
    {
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+1 month'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);

        $beforeDate = new \DateTimeImmutable('-1 month');
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager');
        $this->assertCount(0, $signalements);

        $beforeDate = $mockClock->now()->modify('-1 month');
        $signalements = $signalementRepository->findInjonctionBeforeDateWithoutAnswer($beforeDate);
        $this->assertCount(1, $signalements);
    }

    public function testFindInjonctionToRemindBailleurWithMessage(): void
    {
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+1 month'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);

        // Vérification initiale : le suivi bailleur fixture récent de 2025-000000000012 bloque (beforeDate=now-1mois)
        $beforeDate = new \DateTimeImmutable('-1 month');
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'bailleur');
        $this->assertCount(0, $signalements);

        // À beforeDate=now, le suivi bailleur fixture de 2025-000000000012 (créé avant now) ne bloque plus → 1 rappel
        $beforeDate = $mockClock->now()->modify('-1 month'); // = now
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'bailleur');
        $this->assertCount(1, $signalements);

        // Le bailleur de 2025-000000000012 envoie un suivi à +2 semaines : le timer repart de cette date
        $signalement = $signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);

        $suivi = (new Suivi())
            ->setSignalement($signalement)
            ->setDescription('On a tout réparé !')
            ->setCategory(SuiviCategory::MESSAGE_BAILLEUR)
            ->setIsVisibleForBailleur(true)
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory(SuiviCategory::MESSAGE_BAILLEUR))
            ->setCreatedAt(new \DateTimeImmutable('+2 weeks'));
        $this->entityManager->persist($suivi);
        $this->entityManager->flush();

        // À beforeDate=now : le nouveau suivi bailleur (à +2 semaines) est plus récent → pas de rappel
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'bailleur');
        $this->assertCount(0, $signalements);

        // À +7 semaines : beforeDate = +3 semaines, suivi à +2 semaines est antérieur → rappel attendu
        $beforeDate = (new \DateTimeImmutable('+7 weeks'))->modify('-1 month');
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'bailleur');
        $this->assertCount(1, $signalements);
    }

    public function testFindInjonctionToRemindUsagerWithMessage(): void
    {
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+1 month'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);

        // Vérification initiale : le rappel fixture de 2025-000000000012 (-35 jours) bloque (beforeDate=now-2mois)
        $beforeDate = new \DateTimeImmutable('-2 months');
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager', isUsagerSecondReminder: true);
        $this->assertCount(0, $signalements);

        // À beforeDate=now, le rappel fixture de 2025-000000000012 ne bloque plus → 1 rappel « 2 mois » attendu
        $beforeDate = $mockClock->now()->modify('-1 month'); // = now
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager', isUsagerSecondReminder: true);
        $this->assertCount(1, $signalements);

        // L'usager de 2025-000000000012 envoie un suivi à +2 semaines : le timer repart de cette date
        $signalement = $signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);

        $suivi = (new Suivi())
            ->setSignalement($signalement)
            ->setDescription('Les travaux avancent bien.')
            ->setCategory(SuiviCategory::MESSAGE_USAGER)
            ->setType(Suivi::TYPE_USAGER)
            ->setCreatedAt(new \DateTimeImmutable('+2 weeks'));
        $this->entityManager->persist($suivi);
        $this->entityManager->flush();

        // À beforeDate=now : le nouveau suivi usager (à +2 semaines) est plus récent → pas de rappel
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager');
        $this->assertCount(0, $signalements);
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager', isUsagerSecondReminder: true);
        $this->assertCount(0, $signalements);

        // À +7 semaines : beforeDate = +3 semaines, suivi à +2 semaines est antérieur → rappel classique attendu
        $beforeDate = (new \DateTimeImmutable('+7 weeks'))->modify('-1 month');
        $signalements = $signalementRepository->findInjonctionToRemind($beforeDate, 'usager');
        $this->assertCount(1, $signalements);
    }

    public function testFindInjonctionToRemindUsagerSecondReminderRestartsAfterEachUsagerMessage(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        $signalement = $signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);
        $now = new \DateTimeImmutable();

        // [suivi ajouté, le prochain rappel est-il le rappel « 2 mois » ?]
        $steps = [
            // Fixtures : un rappel classique déjà envoyé
            [null, true],
            // Message après le 1er rappel : on repart de zéro
            [SuiviCategory::MESSAGE_USAGER, false],
            [SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER, true],
            // Un message du bailleur ne remet pas le décompte de l'usager à zéro
            [SuiviCategory::MESSAGE_BAILLEUR, true],
            [SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS, false],
            // Message après le rappel « 2 mois » : on repart de zéro
            [SuiviCategory::MESSAGE_USAGER, false],
            [SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER, true],
            [SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS, false],
            [SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER, false],
        ];
        foreach ($steps as $index => [$category, $isSecondReminder]) {
            $date = $now->modify('+'.($index * 40).' days');
            if ($category) {
                $this->createInjonctionSuivi($signalement, $category, $date);
            }
            $beforeDate = $date->modify('+1 day');
            $this->assertCount($isSecondReminder ? 0 : 1, $signalementRepository->findInjonctionToRemind($beforeDate, 'usager'), 'Étape '.$index);
            $this->assertCount($isSecondReminder ? 1 : 0, $signalementRepository->findInjonctionToRemind($beforeDate, 'usager', isUsagerSecondReminder: true), 'Étape '.$index);
        }
    }

    public function testFindInjonctionToCloseWithoutActivityRequiresBothPartiesUnresponsive(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        $signalement = $signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);

        $now = new \DateTimeImmutable();

        // Message de l'usager : le rappel présent dans les fixtures n'est plus compté
        $this->createInjonctionSuivi($signalement, SuiviCategory::MESSAGE_USAGER, $now);

        // Pas encore de relance envoyée : rien à clôturer
        $signalements = $signalementRepository->findInjonctionToCloseWithoutActivity($now->modify('+6 months'));
        $this->assertCount(0, $signalements);

        // 3 relances bailleur (dont la 3e est ancienne) mais aucune relance usager : pas suffisant, il faut les deux parties
        $this->createInjonctionSuivi($signalement, SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR, $now->modify('+1 month'));
        $this->createInjonctionSuivi($signalement, SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR, $now->modify('+2 months'));
        $lastBailleurReminderAt = $now->modify('+3 months');
        $this->createInjonctionSuivi($signalement, SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR, $lastBailleurReminderAt);
        $signalements = $signalementRepository->findInjonctionToCloseWithoutActivity($now->modify('+6 months'));
        $this->assertCount(0, $signalements);

        // On ajoute les 3 relances usager, mais la 3e est plus tardive (chaque partie vieillit indépendamment)
        $this->createInjonctionSuivi($signalement, SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER, $now->modify('+1 month'));
        $this->createInjonctionSuivi($signalement, SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER, $now->modify('+2 months'));
        $lastUsagerReminderAt = $now->modify('+5 months');
        $this->createInjonctionSuivi($signalement, SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER, $lastUsagerReminderAt);

        // La 3e relance bailleur est assez ancienne, mais pas encore la 3e relance usager : toujours pas de clôture
        $signalements = $signalementRepository->findInjonctionToCloseWithoutActivity($now->modify('+4 months'));
        $this->assertCount(0, $signalements);

        // Les deux 3e relances sont maintenant assez anciennes : le dossier est proposé à la clôture
        $signalements = $signalementRepository->findInjonctionToCloseWithoutActivity($now->modify('+6 months'));
        $this->assertCount(1, $signalements);
        $this->assertSame($signalement->getId(), $signalements[0]->getId());

        // Une réponse du bailleur après ses relances réinitialise uniquement son propre compteur : le dossier est de nouveau exclu
        $this->createInjonctionSuivi($signalement, SuiviCategory::MESSAGE_BAILLEUR, $lastBailleurReminderAt->modify('+1 day'));
        $signalements = $signalementRepository->findInjonctionToCloseWithoutActivity($now->modify('+6 months'));
        $this->assertCount(0, $signalements);
    }

    public function testFindInjonctionToCloseWithoutActivityWithoutInitialResponseAndEmailDeliveryIssue(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = $this->entityManager->getRepository(Signalement::class);
        $signalement = $signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000011']);

        $now = new \DateTimeImmutable();
        $lastReminderAt = $now->modify('+3 months');
        foreach ([SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR, SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER] as $category) {
            $this->createInjonctionSuivi($signalement, $category, $now->modify('+1 month'));
            $this->createInjonctionSuivi($signalement, $category, $now->modify('+2 months'));
            $this->createInjonctionSuivi($signalement, $category, $lastReminderAt);
        }

        // Sans réponse initiale du bailleur, le dossier n'est jamais proposé à la clôture
        $signalements = $signalementRepository->findInjonctionToCloseWithoutActivity($lastReminderAt->modify('+30 days'));
        $this->assertCount(0, $signalements);

        // Le bailleur répond une première fois : le dossier entre en phase de suivi des travaux
        $this->createInjonctionSuivi($signalement, SuiviCategory::INJONCTION_BAILLEUR_REPONSE_OUI, $now);

        // 3 relances bailleur et 3 relances usager sans réponse d'aucune des parties : le dossier est proposé à la clôture
        $signalements = $signalementRepository->findInjonctionToCloseWithoutActivity($lastReminderAt->modify('+30 days'));
        $this->assertCount(1, $signalements);

        // Si le mail du bailleur et celui de l'usager ont tous les deux un problème de distribution connu, le dossier est exclu
        $emailDeliveryIssueProprio = (new EmailDeliveryIssue())
            ->setEmail($signalement->getMailProprio())
            ->setEvent(BrevoEvent::HARD_BOUNCE)
            ->setReason(null)
            ->setPayload([]);
        $emailDeliveryIssueOccupant = (new EmailDeliveryIssue())
            ->setEmail($signalement->getMailOccupant())
            ->setEvent(BrevoEvent::HARD_BOUNCE)
            ->setReason(null)
            ->setPayload([]);
        $this->entityManager->persist($emailDeliveryIssueProprio);
        $this->entityManager->persist($emailDeliveryIssueOccupant);
        $this->entityManager->flush();

        $signalements = $signalementRepository->findInjonctionToCloseWithoutActivity($lastReminderAt->modify('+30 days'));
        $this->assertCount(0, $signalements);

        // Si un seul des deux mails est en erreur, l'autre reste exploitable : le dossier reste proposé à la clôture
        $this->entityManager->remove($emailDeliveryIssueOccupant);
        $this->entityManager->flush();

        $signalements = $signalementRepository->findInjonctionToCloseWithoutActivity($lastReminderAt->modify('+30 days'));
        $this->assertCount(1, $signalements);
    }

    private function createInjonctionSuivi(Signalement $signalement, SuiviCategory $category, \DateTimeImmutable $createdAt): void
    {
        $suivi = (new Suivi())
            ->setSignalement($signalement)
            ->setDescription('Suivi de test')
            ->setCategory($category)
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory($category))
            ->setCreatedAt($createdAt);
        $this->entityManager->persist($suivi);
        $this->entityManager->flush();
    }

    public function testFindInjonctionFilteredPaginatedReturnsOnlyInjonctionStatuses(): void
    {
        $user = new User();
        $user->setRoles(['ROLE_ADMIN']);
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        static::getContainer()->get('security.token_storage')->setToken($token);

        /** @var SignalementRepository $repository */
        $repository = $this->entityManager->getRepository(Signalement::class);

        $search = new SearchSignalementInjonction($user);

        $paginator = $repository->findInjonctionFilteredPaginated(
            $search,
            10,
            null
        );

        $this->assertEquals(3, $paginator->count());
        foreach ($paginator as $signalement) {
            $this->assertContains(
                $signalement->getStatut(),
                [
                    SignalementStatus::INJONCTION_BAILLEUR,
                    SignalementStatus::INJONCTION_CLOSED,
                ]
            );
        }
    }

    public function testFindInjonctionFilteredPaginatedWithTerritory(): void
    {
        $user = new User();
        $user->setRoles(['ROLE_ADMIN']);
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        static::getContainer()->get('security.token_storage')->setToken($token);

        /** @var SignalementRepository $repository */
        $repository = $this->entityManager->getRepository(Signalement::class);
        $territory = $this->entityManager
            ->getRepository(Territory::class)
            ->findOneBy(['zip' => '34']);

        $search = new SearchSignalementInjonction($user);
        $search->setTerritoire($territory);

        $paginator = $repository->findInjonctionFilteredPaginated(
            $search,
            10,
            null
        );

        $this->assertEquals(2, $paginator->count());
        foreach ($paginator as $signalement) {
            $this->assertEquals('34', $signalement->getAddress()->getTerritory()->getZip());
        }
    }

    public function testFindInjonctionFilteredPaginatedWithNoReponseBailleur(): void
    {
        $user = new User();
        $user->setRoles(['ROLE_ADMIN']);
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        static::getContainer()->get('security.token_storage')->setToken($token);
        /** @var SignalementRepository $repository */
        $repository = $this->entityManager->getRepository(Signalement::class);

        $search = new SearchSignalementInjonction($user);
        $search->setReponseBailleur('aucune');

        $paginator = $repository->findInjonctionFilteredPaginated(
            $search,
            10,
            null
        );
        $this->assertEquals(2, $paginator->count());
    }

    public function testFindInjonctionFilteredPaginatedWithStatut(): void
    {
        $user = new User();
        $user->setRoles(['ROLE_ADMIN']);
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        static::getContainer()->get('security.token_storage')->setToken($token);
        /** @var SignalementRepository $repository */
        $repository = $this->entityManager->getRepository(Signalement::class);

        $search = new SearchSignalementInjonction($user);
        $search->setStatutSignalement('INJONCTION_CLOSED');

        $paginator = $repository->findInjonctionFilteredPaginated(
            $search,
            10,
            null
        );
        $this->assertEquals(1, $paginator->count());
    }

    public function testFindInjonctionFilteredPaginatedWithMessageUsager(): void
    {
        /** @var UserRepository $userRepository */
        $userRepository = $this->entityManager->getRepository(User::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        /** @var SignalementRepository $repository */
        $repository = $this->entityManager->getRepository(Signalement::class);

        $search = new SearchSignalementInjonction($user);
        $search->setMessages('usager');

        $paginator = $repository->findInjonctionFilteredPaginated(
            $search,
            10,
            null
        );
        $this->assertEquals(1, $paginator->count());
    }

    public function testFindBailleursAndSyndics(): void
    {
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = $this->entityManager->getRepository(Territory::class);
        /** @var AddressesHistoryQuery $addressesHistoryQuery */
        $addressesHistoryQuery = new AddressesHistoryQuery($this->entityManager, $territoryRepository);
        /** @var UserRepository $userRepository */
        $userRepository = $this->entityManager->getRepository(User::class);

        // Test SA
        $adminUser = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $bailleurs = $addressesHistoryQuery->findBailleursAndSyndics($adminUser);

        $this->assertIsArray($bailleurs);
        $this->assertNotEmpty($bailleurs);

        $this->assertContains('Habitat 44', $bailleurs);
        $this->assertEquals(count($bailleurs), count(array_unique($bailleurs)));

        // Test avec un territoire spécifique
        $territory = $territoryRepository->findOneBy(['zip' => '13']);
        $bailleursTerritory = $addressesHistoryQuery->findBailleursAndSyndics($adminUser, $territory);

        $this->assertIsArray($bailleursTerritory);
        $this->assertContains('13 Habitat', $bailleursTerritory);
        $this->assertNotContains('Habitat 44', $bailleursTerritory);
    }
}
