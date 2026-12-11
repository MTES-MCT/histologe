<?php

namespace App\Tests\Functional\Service\RelanceAuto;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Suivi;
use App\Entity\Territory;
use App\Repository\Query\RelanceAuto\RelanceAutoUsagerQuery;
use App\Service\RelanceAuto\RelanceStateCalculator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class RelanceStateCalculatorTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private RelanceStateCalculator $calculator;
    private Signalement $signalement;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();

        $this->calculator = new RelanceStateCalculator(
            $this->entityManager,
            $this->entityManager->getRepository(SignalementRelanceState::class),
            new RelanceAutoUsagerQuery($this->entityManager),
        );

        $this->signalement = $this->createSignalement();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->entityManager)) {
                $connection = $this->entityManager->getConnection();
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    public function testCreatesAnUnscheduledStateWhenHistoryIsEmpty(): void
    {
        $state = $this->recalculate();

        self::assertNotNull($state->getId());
        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertNull($state->getNextRelanceAt());
    }

    public function testSchedulesRelancesFromTheFirstFollowUpToTheLoop(): void
    {
        $publicFollowUpAt = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $publicFollowUpAt, visible: true);

        $state = $this->recalculate();

        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertEquals($publicFollowUpAt->modify('+45 days'), $state->getNextRelanceAt());

        $firstRelanceAt = $publicFollowUpAt->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $firstRelanceAt);

        $state = $this->recalculate();

        self::assertSame(RelanceType::RELANCE_2, $state->getNextRelanceType());
        self::assertEquals($firstRelanceAt->modify('+30 days'), $state->getNextRelanceAt());

        $secondRelanceAt = $firstRelanceAt->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $secondRelanceAt);

        $state = $this->recalculate();

        self::assertSame(RelanceType::RELANCE_3, $state->getNextRelanceType());
        self::assertEquals($secondRelanceAt->modify('+30 days'), $state->getNextRelanceAt());

        $thirdRelanceAt = $secondRelanceAt->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $thirdRelanceAt);

        $state = $this->recalculate();

        self::assertSame(RelanceType::RELANCE_LOOP, $state->getNextRelanceType());
        self::assertEquals($thirdRelanceAt->modify('+90 days'), $state->getNextRelanceAt());
        self::assertSame(3, $state->getNbRelances());
        self::assertEquals($firstRelanceAt, $state->getFirstRelanceAt());
    }

    public function testCorrectsAndPersistsAnExistingState(): void
    {
        $publicFollowUpAt = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $publicFollowUpAt, visible: true);

        $state = new SignalementRelanceState($this->signalement, RelanceType::RELANCE_LOOP)
            ->setNextRelanceAt($publicFollowUpAt);

        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $stateId = $state->getId();
        self::assertNotNull($stateId);

        $recalculatedState = $this->recalculate();

        self::assertSame($stateId, $recalculatedState->getId());

        $this->entityManager->clear();
        $storedState = $this->entityManager->find(SignalementRelanceState::class, $stateId);

        self::assertNotNull($storedState);
        self::assertSame(RelanceType::RELANCE_1, $storedState->getNextRelanceType());
        self::assertEquals($publicFollowUpAt->modify('+45 days'), $storedState->getNextRelanceAt());
    }

    private function createSignalement(): Signalement
    {
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        self::assertNotNull($territory);

        $address = new Address()
            ->setStreet('1 rue de la paix')
            ->setCity('Marseille')
            ->setCityCode('13201')
            ->setPostCode('13001')
            ->setTerritory($territory);

        $signalement = new Signalement()
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true)
            ->setStatut(SignalementStatus::ACTIVE)
            ->setIsImported(false)
            ->setCreatedAt($this->date('2024-01-01 12:00:00'))
            ->setAddress($address);

        $this->entityManager->persist($address);
        $this->entityManager->persist($signalement);
        $this->entityManager->flush();

        return $signalement;
    }

    private function addSuivi(
        SuiviCategory $category,
        \DateTimeImmutable $createdAt,
        bool $visible = false,
    ): void {
        $suivi = new Suivi()
            ->setSignalement($this->signalement)
            ->setDescription('')
            ->setCategory($category)
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory($category))
            ->setIsVisibleForUsager($visible)
            ->setCreatedAt($createdAt);

        $this->entityManager->persist($suivi);
        $this->entityManager->flush();
    }

    private function recalculate(): SignalementRelanceState
    {
        $state = $this->calculator->calculate($this->signalement);
        $this->entityManager->flush();

        return $state;
    }

    private function date(string $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }
}
