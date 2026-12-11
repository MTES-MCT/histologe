<?php

namespace App\Tests\Functional\Command\Cron;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Suivi;
use App\Entity\Territory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class RecalculateRelanceStatesCommandTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->entityManager) && $this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testCommandCreatesAndCorrectsStatesFromPersistedHistory(): void
    {
        $firstSignalement = $this->createSignalement();
        $firstVisibleAt = new \DateTimeImmutable('2025-01-01 12:00:00');
        $this->addSuivi($firstSignalement, SuiviCategory::MESSAGE_PARTNER, $firstVisibleAt, true);

        $secondSignalement = $this->createSignalement();
        $visibleAt = new \DateTimeImmutable('2025-01-01 12:00:00');
        $firstRelanceAt = new \DateTimeImmutable('2025-01-11 12:00:00');
        $lastRelanceAt = new \DateTimeImmutable('2025-01-21 12:00:00');
        $this->addSuivi($secondSignalement, SuiviCategory::MESSAGE_PARTNER, $visibleAt, true);
        $this->addSuivi($secondSignalement, SuiviCategory::ASK_FEEDBACK_SENT, $firstRelanceAt);
        $this->addSuivi($secondSignalement, SuiviCategory::ASK_FEEDBACK_SENT, $lastRelanceAt);

        $obsoleteDate = new \DateTimeImmutable('2024-01-01 12:00:00');
        $obsoleteState = (new SignalementRelanceState($secondSignalement, RelanceType::RELANCE_LOOP))
            ->setNextRelanceAt($obsoleteDate)
            ->setLastRelanceType(RelanceType::RELANCE_1)
            ->setLastRelanceAt($obsoleteDate)
            ->setNbRelances(99)
            ->setFirstRelanceAt($obsoleteDate);
        $this->entityManager->persist($obsoleteState);
        $this->entityManager->flush();
        $obsoleteStateId = $obsoleteState->getId();

        $application = new Application(self::$kernel);
        $commandTester = new CommandTester($application->find('app:recalculate-relance-states'));
        $commandTester->execute(['--batch-size' => 1]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());

        $this->entityManager->clear();
        $firstSignalement = $this->entityManager->find(Signalement::class, $firstSignalement->getId());
        self::assertInstanceOf(Signalement::class, $firstSignalement);
        $createdState = $this->findState($firstSignalement);
        self::assertSame(RelanceType::RELANCE_1, $createdState->getNextRelanceType());
        self::assertEquals($firstVisibleAt->modify('+45 days'), $createdState->getNextRelanceAt());
        self::assertNull($createdState->getLastRelanceAt());

        $correctedState = $this->entityManager->find(SignalementRelanceState::class, $obsoleteStateId);
        self::assertInstanceOf(SignalementRelanceState::class, $correctedState);
        self::assertSame(RelanceType::RELANCE_3, $correctedState->getNextRelanceType());
        self::assertEquals($lastRelanceAt->modify('+30 days'), $correctedState->getNextRelanceAt());
        self::assertSame(RelanceType::RELANCE_2, $correctedState->getLastRelanceType());
        self::assertEquals($lastRelanceAt, $correctedState->getLastRelanceAt());
        self::assertSame(2, $correctedState->getNbRelances());
        self::assertEquals($firstRelanceAt, $correctedState->getFirstRelanceAt());
    }

    private function createSignalement(): Signalement
    {
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        self::assertInstanceOf(Territory::class, $territory);
        $address = (new Address())
            ->setStreet('1 rue de la paix')
            ->setCity('Marseille')
            ->setCityCode('13201')
            ->setPostCode('13001')
            ->setTerritory($territory);
        $signalement = (new Signalement())
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true)
            ->setStatut(SignalementStatus::ACTIVE)
            ->setIsImported(false)
            ->setIsLogementVacant(false)
            ->setIsUsagerAbandonProcedure(false)
            ->setCreatedAt(new \DateTimeImmutable('2024-01-01 12:00:00'))
            ->setAddress($address);
        $this->entityManager->persist($address);
        $this->entityManager->persist($signalement);
        $this->entityManager->flush();

        return $signalement;
    }

    private function addSuivi(
        Signalement $signalement,
        SuiviCategory $category,
        \DateTimeImmutable $createdAt,
        bool $visibleForUsager = false,
    ): void {
        $suivi = (new Suivi())
            ->setSignalement($signalement)
            ->setDescription('')
            ->setCategory($category)
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory($category))
            ->setIsVisibleForUsager($visibleForUsager)
            ->setCreatedAt($createdAt);
        $this->entityManager->persist($suivi);
    }

    private function findState(Signalement $signalement): SignalementRelanceState
    {
        $state = $this->entityManager->getRepository(SignalementRelanceState::class)->findOneBy(['signalement' => $signalement]);
        self::assertInstanceOf(SignalementRelanceState::class, $state);

        return $state;
    }
}
