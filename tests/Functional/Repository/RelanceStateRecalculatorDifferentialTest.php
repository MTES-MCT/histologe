<?php

namespace App\Tests\Functional\Repository;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Suivi;
use App\Entity\Territory;
use App\Manager\RelanceStateRecalculator;
use App\Repository\Query\EmailAlert\AskFeedbackUsagerQuery;
use App\Repository\Query\RelanceAuto\RelanceSuiviQuery;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class RelanceStateRecalculatorDifferentialTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private AskFeedbackUsagerQuery $query;
    private RelanceStateRecalculator $recalculator;
    private Signalement $signalement;
    private string $timeZone;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $this->entityManager->getConnection();
        $this->timeZone = $connection->fetchOne('SELECT @@session.time_zone');
        $connection->executeStatement("SET time_zone = '+00:00'");
        $connection->beginTransaction();
        $this->query = new AskFeedbackUsagerQuery($this->entityManager, 1000000);
        $this->recalculator = new RelanceStateRecalculator(
            $this->entityManager,
            $this->entityManager->getRepository(SignalementRelanceState::class),
            new RelanceSuiviQuery($this->entityManager),
        );

        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        self::assertNotNull($territory);
        $address = (new Address())->setStreet('1 rue de la paix')->setCity('Marseille')
            ->setCityCode('13201')->setPostCode('13001')->setTerritory($territory);
        $this->signalement = (new Signalement())
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true)->setStatut(SignalementStatus::ACTIVE)->setIsImported(false)
            ->setCreatedAt($this->date('2024-01-01 12:00:00'))->setAddress($address);
        $this->entityManager->persist($address);
        $this->entityManager->persist($this->signalement);
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        $connection = $this->entityManager->getConnection();
        try {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $connection->executeStatement('SET timestamp = 0');
            $connection->executeStatement('SET time_zone = ?', [$this->timeZone]);
        } finally {
            parent::tearDown();
        }
    }

    public function testHistoryQueryReturnsTypedEntriesIncludingEmptyHistory(): void
    {
        $query = new RelanceSuiviQuery($this->entityManager);
        $id = $this->signalement->getId();
        $rows = $query->findForSignalement($id);
        self::assertCount(1, $rows);
        self::assertEquals($this->date('2024-01-01 12:00:00'), $rows[0]->signalementCreatedAt);
        self::assertNull($rows[0]->suiviCreatedAt);
        self::assertNull($rows[0]->visibleForUsager);
        self::assertNull($rows[0]->category);

        $this->addSuivi(SuiviCategory::INTERVENTION_PLANNED_REMINDER, $this->date('2024-06-01 12:00:00'));
        $rows = $query->findForSignalement($id);
        self::assertCount(1, $rows);
        self::assertNull($rows[0]->suiviCreatedAt);
        self::assertNull($rows[0]->visibleForUsager);
        self::assertNull($rows[0]->category);

        $date = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $date, true);
        $rows = $query->findForSignalement($id);
        self::assertCount(1, $rows);
        self::assertEquals($date, $rows[0]->suiviCreatedAt);
        self::assertTrue($rows[0]->visibleForUsager);
        self::assertSame(SuiviCategory::MESSAGE_PARTNER->value, $rows[0]->category);
    }

    public function testEmptyHistoryCreatesAnUnscheduledState(): void
    {
        $state = $this->recalculate();
        self::assertNotNull($state->getId());
        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertNull($state->getNextRelanceAt());
        self::assertNull($state->getLastRelanceAt());
        $this->assertLastRelance($state, null);
        $this->assertQueries($state, $this->date('2026-01-01 12:00:00'));
    }

    public function testRecalculateDoesNotFlushNewOrExistingState(): void
    {
        $listener = new class {
            public int $flushes = 0;

            public function onFlush(): void
            {
                ++$this->flushes;
            }
        };
        $events = $this->entityManager->getEventManager();
        $events->addEventListener(['onFlush'], $listener);

        try {
            $state = $this->recalculator->recalculate($this->signalement);
            self::assertSame(0, $listener->flushes);
            self::assertNull($state->getId());
            self::assertSame($this->signalement, $state->getSignalement());

            $this->entityManager->flush();
            self::assertSame(1, $listener->flushes);
            self::assertNotNull($state->getId());

            self::assertSame($state, $this->recalculator->recalculate($this->signalement));
            self::assertSame(1, $listener->flushes);
        } finally {
            $events->removeEventListener(['onFlush'], $listener);
        }
    }

    public function testErroneousExistingStateIsCorrectedAndPersisted(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $state = (new SignalementRelanceState($this->signalement, RelanceType::RELANCE_LOOP))
            ->setNextRelanceAt($start)->setLastRelanceAt($start)->setLastRelanceType(RelanceType::RELANCE_LOOP);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $id = $state->getId();

        self::assertSame($state, $this->recalculate());
        $signalementId = $this->signalement->getId();
        $this->entityManager->clear();
        $this->signalement = $this->entityManager->find(Signalement::class, $signalementId);
        $stored = $this->entityManager->find(SignalementRelanceState::class, $id);
        self::assertNotNull($stored);
        $this->assertStage($stored, RelanceType::RELANCE_1, $start->modify('+45 days'), null);
        $this->assertLastRelance($stored, null);
    }

    public function testNominalHistoryAndPersistentLoop(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $state = $this->recalculate();
        $this->assertPersistedRelanceContext($state);
        $this->assertStage($state, RelanceType::RELANCE_1, $start->modify('+45 days'), null);
        $this->assertLastRelance($state, null);

        $first = $start->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_2, $first->modify('+30 days'), $first);
        $this->assertLastRelance($state, RelanceType::RELANCE_1);

        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_3, $second->modify('+30 days'), $second);
        $this->assertLastRelance($state, RelanceType::RELANCE_2);

        $third = $second->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $third);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_LOOP, $third->modify('+90 days'), $third);
        $this->assertLastRelance($state, RelanceType::RELANCE_3);

        $public = $third->modify('+10 days');
        $this->addSuivi(SuiviCategory::MESSAGE_USAGER, $public, true);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_LOOP, $public->modify('+90 days'), $third);
        $this->assertLastRelance($state, RelanceType::RELANCE_3);

        $loop = $public->modify('+91 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $loop);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_LOOP, $loop->modify('+90 days'), $loop);
        $this->assertLastRelance($state, RelanceType::RELANCE_LOOP);
    }

    public function testPrivateFollowUpBetweenRelancesIsIgnoredByNewSystem(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $start->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $blocker = $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $first->modify('+1 day'));
        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_3, $second->modify('+30 days'), $second, false);
        $this->assertQueries($state, $second->modify('+365 days'), historicalThirdRelanceEligible: false);

        $this->entityManager->remove($blocker);
        $this->entityManager->flush();
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_3, $second->modify('+30 days'), $second);
    }

    public function testPrivateLogicalDeletionDoesNotChangeNewR3ButRemainsHistoricalBlocker(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $start->modify('+46 days');
        $feedback = $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $blocker = $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $first->modify('+1 day'));
        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);

        $blocker->setDeletedAt($second);
        $this->entityManager->flush();
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_3, $second->modify('+30 days'), $second, false);
        $this->assertQueries($state, $second->modify('+365 days'), historicalThirdRelanceEligible: false);

        $feedback->setDeletedAt($second);
        $this->entityManager->flush();
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_3, $second->modify('+30 days'), $second, false);
        $this->assertLastRelance($state, RelanceType::RELANCE_2);
        $this->assertQueries($state, $second->modify('+365 days'), historicalThirdRelanceEligible: false);
    }

    public function testCategoryAndVisibilityChangesRecalculateHistory(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $public = $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $start->modify('+46 days');
        $feedback = $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_2, $first->modify('+30 days'), $first);
        $this->assertLastRelance($state, RelanceType::RELANCE_1);

        $feedback->setCategory(SuiviCategory::MESSAGE_PARTNER);
        $this->entityManager->flush();
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_1, $start->modify('+45 days'), null);
        $this->assertLastRelance($state, null);

        $feedback->setIsVisibleForUsager(true);
        $this->entityManager->flush();
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_1, $first->modify('+45 days'), null);

        $feedback->setIsVisibleForUsager(false);
        $public->setIsVisibleForUsager(false);
        $this->entityManager->flush();
        $state = $this->recalculate();
        self::assertNull($state->getNextRelanceAt());
        self::assertNull($state->getLastRelanceAt());
        $this->assertLastRelance($state, null);
        $this->assertQueries($state, $first->modify('+365 days'));
    }

    public function testPhysicalDeletionCanRemoveLoopThreshold(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $start->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $third = $second->modify('+31 days');
        $last = $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $third);
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_LOOP, $third->modify('+90 days'), $third);
        $this->assertLastRelance($state, RelanceType::RELANCE_3);

        $this->entityManager->remove($last);
        $this->entityManager->flush();
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_3, $second->modify('+30 days'), $second);
        $this->assertLastRelance($state, RelanceType::RELANCE_2);
    }

    public function testBackdatingAndDeletingFeedbackRebuildsLastTypeAndPersistsIt(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $start->modify('+10 days'));
        $second = $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $start->modify('+20 days'));
        $state = $this->recalculate();
        $id = $state->getId();
        self::assertNotNull($id);
        $this->assertLastRelance($state, RelanceType::RELANCE_2);

        $first->setCreatedAt($start->modify('-1 day'));
        $this->entityManager->flush();
        $state = $this->recalculate();
        self::assertSame($id, $state->getId());
        self::assertEquals($start->modify('+20 days'), $state->getLastRelanceAt());
        $this->assertLastRelance($state, RelanceType::RELANCE_1);

        $this->entityManager->remove($second);
        $this->entityManager->flush();
        $state = $this->recalculate();
        self::assertEquals($start->modify('-1 day'), $state->getLastRelanceAt());
        $this->assertLastRelance($state, RelanceType::RELANCE_1);

        $this->entityManager->remove($first);
        $this->entityManager->flush();
        $state = $this->recalculate();
        self::assertSame($id, $state->getId());
        self::assertNull($state->getLastRelanceAt());
        $this->assertLastRelance($state, null);
        $this->entityManager->clear();
        $stored = $this->entityManager->find(SignalementRelanceState::class, $id);
        self::assertNotNull($stored);
        self::assertNull($stored->getLastRelanceAt());
        $this->assertLastRelance($stored, null);
    }

    public function testTechnicalAndBackdatedFollowUps(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $start->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_3, $second->modify('+30 days'), $second);

        $this->addSuivi(SuiviCategory::MESSAGE_USAGER, $start->modify('-1 day'), true);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_3, $second->modify('+30 days'), $second);

        $this->addSuivi(SuiviCategory::INTERVENTION_PLANNED_REMINDER, $first->modify('+1 day'));
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_3, $second->modify('+30 days'), $second, false);
        $this->assertQueries($state, $second->modify('+365 days'), historicalThirdRelanceEligible: false);
    }

    public function testPrivateFollowUpSimultaneousWithFirstFeedbackDoesNotBlockThird(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $start->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $first);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_2, $first->modify('+30 days'), $first);
        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_3, $second->modify('+30 days'), $second);
    }

    public function testRecentPrivateFollowUpsDoNotDelayThirdRelance(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $start->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $this->addSuivi(SuiviCategory::INTERVENTION_PLANNED_REMINDER, $first->modify('+1 day'));
        $recentInternalAt = $second->modify('+29 days');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $recentInternalAt);

        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_3, $second->modify('+30 days'), $second, false);
        $this->assertQueries($state, $recentInternalAt->modify('+30 days'), historicalThirdRelanceEligible: false);
    }

    public function testInternalFollowUpsDoNotChangeFirstSecondOrLoopSchedules(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $this->addSuivi(SuiviCategory::INTERVENTION_PLANNED_REMINDER, $start->modify('+1 day'));
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_1, $start->modify('+45 days'), null);

        $first = $start->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $first->modify('+1 day'));
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_2, $first->modify('+30 days'), $first);

        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_3, $second->modify('+30 days'), $second, false);

        $third = $second->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $third);
        $this->addSuivi(SuiviCategory::INTERVENTION_PLANNED_REMINDER, $third->modify('+1 day'));
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_LOOP, $third->modify('+90 days'), $third);
    }

    public function testPendingInternalFollowUpHasNoImpactBeforeOrAfterFlush(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $start->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $pendingInternal = $this->newSuivi(
            SuiviCategory::INTERVENTION_PLANNED_REMINDER,
            $second->modify('+29 days'),
        );

        $stateBeforeFlush = $this->recalculator->recalculate($this->signalement, [$pendingInternal]);
        $expectedNextRelanceAt = $second->modify('+30 days');
        self::assertSame(RelanceType::RELANCE_3, $stateBeforeFlush->getNextRelanceType());
        self::assertEquals($expectedNextRelanceAt, $stateBeforeFlush->getNextRelanceAt());
        self::assertEquals($second, $stateBeforeFlush->getLastRelanceAt());
        $this->assertLastRelance($stateBeforeFlush, RelanceType::RELANCE_2);
        $this->assertSame(SuiviCategory::INTERVENTION_PLANNED_REMINDER, $pendingInternal->getCategory());

        $this->entityManager->persist($pendingInternal);
        $this->entityManager->flush();
        $stateAfterFlush = $this->recalculate();
        $this->assertStage($stateAfterFlush, RelanceType::RELANCE_3, $expectedNextRelanceAt, $second, false);
        $this->assertSame($stateBeforeFlush->getNextRelanceType(), $stateAfterFlush->getNextRelanceType());
        self::assertEquals($stateBeforeFlush->getNextRelanceAt(), $stateAfterFlush->getNextRelanceAt());
        self::assertEquals($stateBeforeFlush->getLastRelanceAt(), $stateAfterFlush->getLastRelanceAt());
        $this->assertLastRelance($stateAfterFlush, RelanceType::RELANCE_2);
    }

    public function testPendingFeedbackIsNormalizedToDatabaseSecondPrecision(): void
    {
        $visibleSuiviAt = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $visibleSuiviAt, true);
        $feedbackAt = new \DateTimeImmutable('2025-02-16 12:00:00.654321', new \DateTimeZone('UTC'));
        $pendingFeedback = $this->newSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $feedbackAt);

        $stateBeforeFlush = $this->recalculator->recalculate($this->signalement, [$pendingFeedback]);
        $storedFeedbackAt = $this->date('2025-02-16 12:00:00');
        self::assertSame(RelanceType::RELANCE_2, $stateBeforeFlush->getNextRelanceType());
        self::assertEquals($storedFeedbackAt->modify('+30 days'), $stateBeforeFlush->getNextRelanceAt());
        self::assertEquals($storedFeedbackAt, $stateBeforeFlush->getLastRelanceAt());
        $this->assertLastRelance($stateBeforeFlush, RelanceType::RELANCE_1);
        self::assertSame($feedbackAt, $pendingFeedback->getCreatedAt());

        $this->entityManager->persist($pendingFeedback);
        $this->entityManager->flush();
        $stateAfterFlush = $this->recalculate();
        $this->assertStage($stateAfterFlush, RelanceType::RELANCE_2, $storedFeedbackAt->modify('+30 days'), $storedFeedbackAt);
        $this->assertLastRelance($stateAfterFlush, RelanceType::RELANCE_1);
    }

    public function testMutatedHistoryReusesAndPersistsTheState(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $public = $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $feedback = $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $start->modify('+46 days'));
        $state = $this->recalculate();
        $id = $state->getId();
        self::assertNotNull($id);
        self::assertSame($state, $this->recalculate());

        $feedback->setCreatedAt($start->modify('-1 day'));
        $public->setCreatedAt($start->modify('+2 days'));
        $this->entityManager->flush();
        $state = $this->recalculate();
        self::assertSame($id, $state->getId());
        $this->assertStage($state, RelanceType::RELANCE_1, $start->modify('+47 days'), $start->modify('-1 day'));
        $this->assertLastRelance($state, RelanceType::RELANCE_1);
        $signalementId = $this->signalement->getId();
        $this->entityManager->clear();
        $this->signalement = $this->entityManager->find(Signalement::class, $signalementId);
        $stored = $this->entityManager->find(SignalementRelanceState::class, $id);
        self::assertNotNull($stored);
        $this->assertStage($stored, RelanceType::RELANCE_1, $start->modify('+47 days'), $start->modify('-1 day'));
        $this->assertLastRelance($stored, RelanceType::RELANCE_1);
    }

    public function testEqualPublicAndFeedbackDatesDoNotQualify(): void
    {
        $date = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $date, true);
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $date);
        $state = $this->recalculate();
        self::assertNull($state->getNextRelanceAt());
        self::assertEquals($date, $state->getLastRelanceAt());
        $this->assertLastRelance($state, RelanceType::RELANCE_1);
        $this->assertQueries($state, $date->modify('+365 days'));
    }

    public function testThirdRelanceWithoutPublicFollowUp(): void
    {
        $first = $this->date('2025-01-01 12:00:00');
        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_3, $second->modify('+30 days'), $second);
    }

    public function testEligibilityFiltersDoNotChangeHistory(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $state = $this->recalculate();
        $deadline = $start->modify('+45 days');
        $this->assertStage($state, RelanceType::RELANCE_1, $deadline, null);

        foreach (['status', 'imported', 'vacant', 'abandon'] as $filter) {
            match ($filter) {
                'status' => $this->signalement->setStatut(SignalementStatus::CLOSED),
                'imported' => $this->signalement->setIsImported(true),
                'vacant' => $this->signalement->setIsLogementVacant(true),
                'abandon' => $this->signalement->setIsUsagerAbandonProcedure(true),
            };
            $this->entityManager->flush();
            self::assertSame($state, $this->recalculate());
            self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
            self::assertEquals($deadline, $state->getNextRelanceAt());
            $this->assertQueries($state, $deadline->modify('+1 second'), false);
            $this->signalement->setStatut(SignalementStatus::ACTIVE)->setIsImported(false)
                ->setIsLogementVacant(null)->setIsUsagerAbandonProcedure(null);
            $this->entityManager->flush();
        }
        $this->assertQueries($this->recalculate(), $deadline->modify('+1 second'));
    }

    public function testIneligibleSignalementRebuildsTheEntireHistory(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $state = $this->recalculate();
        $this->signalement->setStatut(SignalementStatus::CLOSED);
        $this->entityManager->flush();
        $feedback = $start->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $feedback);

        $updated = $this->recalculate();
        self::assertSame($state, $updated);
        $this->assertStage($updated, RelanceType::RELANCE_2, $feedback->modify('+30 days'), $feedback, eligible: false);
        $this->assertQueries($updated, $feedback->modify('+31 days'), false);

        $this->signalement->setStatut(SignalementStatus::ACTIVE);
        $this->entityManager->flush();
        $updated = $this->recalculate();
        self::assertSame($state, $updated);
        $this->assertStage($updated, RelanceType::RELANCE_2, $feedback->modify('+30 days'), $feedback);
    }

    public function testHistoryQueryOrdersBackdatedEntriesChronologically(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $start->modify('+20 days'));
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $start->modify('+10 days'));

        $rows = (new RelanceSuiviQuery($this->entityManager))->findForSignalement($this->signalement->getId());
        self::assertCount(3, $rows);
        self::assertEquals($start, $rows[0]->suiviCreatedAt);
        self::assertSame(SuiviCategory::MESSAGE_PARTNER->value, $rows[0]->category);
        self::assertEquals($start->modify('+10 days'), $rows[1]->suiviCreatedAt);
        self::assertEquals($start->modify('+20 days'), $rows[2]->suiviCreatedAt);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_3, $start->modify('+50 days'), $start->modify('+20 days'));
    }

    public function testSimultaneousVisibleFollowUpsAndFeedbackEnterLoop(): void
    {
        $date = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $date);
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $date, true);
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $date);
        $this->addSuivi(SuiviCategory::MESSAGE_USAGER, $date, true);
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $date);

        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_LOOP, $date->modify('+90 days'), $date);
        $this->assertLastRelance($state, RelanceType::RELANCE_3);
        $later = $date->modify('+10 days');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $later, true);
        $this->addSuivi(SuiviCategory::MESSAGE_USAGER, $later, true);
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_LOOP, $later->modify('+90 days'), $date);
        $this->assertLastRelance($state, RelanceType::RELANCE_3);
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $later->modify('+1 day'));
        $state = $this->recalculate();
        $this->assertLastRelance($state, RelanceType::RELANCE_LOOP);
        self::assertEquals($later->modify('+1 day'), $state->getLastRelanceAt());
    }

    public function testIncompleteCyclesDoNotAccumulateTowardLoop(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $start->modify('+1 day'));
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $start->modify('+2 days'));
        $next = $start->modify('+3 days');
        $this->addSuivi(SuiviCategory::MESSAGE_USAGER, $next, true);
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_1, $next->modify('+45 days'), $start->modify('+2 days'));
        $this->assertLastRelance($state, RelanceType::RELANCE_2);
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $next->modify('+1 day'));
        $this->assertLastRelance($this->recalculate(), RelanceType::RELANCE_1);
        $last = $next->modify('+2 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $last);
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_3, $last->modify('+30 days'), $last);
        $this->assertLastRelance($state, RelanceType::RELANCE_2);
    }

    public function testFourSimultaneousFeedbacksClassifyTheLastAsLoop(): void
    {
        $date = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $date, true);
        for ($count = 0; $count < 4; ++$count) {
            $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $date);
        }

        $state = $this->recalculate();
        self::assertSame(RelanceType::RELANCE_LOOP, $state->getNextRelanceType());
        self::assertEquals($date->modify('+90 days'), $state->getNextRelanceAt());
        self::assertEquals($date, $state->getLastRelanceAt());
        $this->assertLastRelance($state, RelanceType::RELANCE_LOOP);
    }

    public function testSimultaneousFeedbackThenVisibleFollowUpStartsNewCycle(): void
    {
        $this->assertSimultaneousFollowUpStartsNewCycle(false);
    }

    public function testSimultaneousVisibleFollowUpThenFeedbackStartsNewCycle(): void
    {
        $this->assertSimultaneousFollowUpStartsNewCycle(true);
    }

    public function testThirdRelanceScheduleIsUnaffectedByInternalFollowUpDate(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $start->modify('+46 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $blocker = $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $first->modify('+1 day'));
        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_3, $second->modify('+30 days'), $second, false);

        $blocker->setCreatedAt($first);
        $this->entityManager->flush();
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_3, $second->modify('+30 days'), $second);
    }

    public function testThirdRelanceUnblockedByChangingCategories(): void
    {
        $start = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $first = $start->modify('+46 days');
        $feedback = $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $blocker = $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $first->modify('+1 day'));
        $second = $first->modify('+31 days');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $state = $this->recalculate();
        $this->assertStage($state, RelanceType::RELANCE_3, $second->modify('+30 days'), $second, false);

        $feedback->setCategory(SuiviCategory::MESSAGE_PARTNER);
        $blocker->setCategory(SuiviCategory::ASK_FEEDBACK_SENT);
        $this->entityManager->flush();
        $this->assertStage($this->recalculate(), RelanceType::RELANCE_3, $second->modify('+30 days'), $second);
    }

    public function testSqlSecondPrecisionAtDayAndYearBoundaries(): void
    {
        $start = $this->date('2025-11-17 23:59:59');
        $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $start, true);
        $state = $this->recalculate();
        $deadline = $this->date('2026-01-01 23:59:59');
        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertEquals($deadline, $state->getNextRelanceAt());
        self::assertNull($state->getLastRelanceAt());
        $this->assertQueries($state, $deadline->modify('-1 second'));
        $this->assertQueries($state, $deadline);
        $this->assertQueries($state, $deadline->modify('+1 second'));
    }

    private function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
    }

    private function assertSimultaneousFollowUpStartsNewCycle(bool $visibleFirst): void
    {
        $first = $this->date('2025-01-01 12:00:00');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $first);
        $simultaneous = $first->modify('+1 day');
        if ($visibleFirst) {
            $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $simultaneous, true);
            $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $simultaneous);
        } else {
            $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $simultaneous);
            $this->addSuivi(SuiviCategory::MESSAGE_PARTNER, $simultaneous, true);
        }

        $state = $this->recalculate();
        $this->assertLastRelance($state, RelanceType::RELANCE_1);
        self::assertEquals($simultaneous, $state->getLastRelanceAt());
        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertNull($state->getNextRelanceAt());

        $second = $simultaneous->modify('+1 day');
        $this->addSuivi(SuiviCategory::ASK_FEEDBACK_SENT, $second);
        $state = $this->recalculate();
        $this->assertLastRelance($state, RelanceType::RELANCE_2);
        self::assertEquals($second, $state->getLastRelanceAt());
    }

    private function assertLastRelance(SignalementRelanceState $state, ?RelanceType $type): void
    {
        self::assertSame($type, $state->getLastRelanceType());
    }

    private function assertPersistedRelanceContext(SignalementRelanceState $state): void
    {
        $stateId = $state->getId();
        self::assertNotNull($stateId);

        $context = $this->entityManager->getConnection()->fetchOne(
            'SELECT relance_context FROM signalement_relance_state WHERE id = :id',
            ['id' => $stateId],
        );

        self::assertSame(RelanceContext::FEEDBACK_USAGER->value, $context);
    }

    private function addSuivi(
        SuiviCategory $category,
        \DateTimeImmutable $date,
        bool $visible = false,
    ): Suivi {
        $suivi = $this->newSuivi($category, $date, $visible);
        $this->entityManager->persist($suivi);
        $this->entityManager->flush();

        return $suivi;
    }

    private function newSuivi(SuiviCategory $category, \DateTimeImmutable $date, bool $visible = false): Suivi
    {
        return (new Suivi())->setSignalement($this->signalement)->setDescription('')
            ->setCategory($category)->setType(SuiviCategory::getSuiviTypeForSuiviCategory($category))
            ->setIsVisibleForUsager($visible)->setCreatedAt($date);
    }

    private function recalculate(): SignalementRelanceState
    {
        $state = $this->recalculator->recalculate($this->signalement);
        $this->entityManager->flush();

        return $state;
    }

    private function assertStage(
        SignalementRelanceState $state,
        RelanceType $type,
        \DateTimeImmutable $deadline,
        ?\DateTimeImmutable $last,
        bool $historicalThirdRelanceEligible = true,
        bool $eligible = true,
    ): void {
        self::assertSame($type, $state->getNextRelanceType());
        self::assertEquals($deadline, $state->getNextRelanceAt());
        self::assertEquals($last, $state->getLastRelanceAt());
        foreach ([-1, 0, 1] as $seconds) {
            $this->assertQueries(
                $state,
                $deadline->modify(sprintf('%+d seconds', $seconds)),
                eligible: $eligible,
                historicalThirdRelanceEligible: $historicalThirdRelanceEligible,
            );
        }
    }

    private function assertQueries(
        SignalementRelanceState $state,
        \DateTimeImmutable $now,
        bool $eligible = true,
        bool $historicalThirdRelanceEligible = true,
    ): void {
        $this->entityManager->getConnection()->executeStatement('SET timestamp = '.$now->getTimestamp());
        $results = [
            RelanceType::RELANCE_1->value => $this->query->findSignalementsForFirstAskFeedbackRelance(),
            RelanceType::RELANCE_2->value => $this->query->findSignalementsForSecondAskFeedbackRelance(),
            RelanceType::RELANCE_3->value => $this->query->findSignalementsForThirdAskFeedbackRelance(),
            RelanceType::RELANCE_LOOP->value => $this->query->findSignalementsForLoopAskFeedbackRelance(),
        ];
        foreach ($results as $type => $ids) {
            $deadline = $state->getNextRelanceAt();
            $expected = $eligible && $type === $state->getNextRelanceType()->value
                && null !== $deadline && $now->getTimestamp() > $deadline->getTimestamp();
            if (RelanceType::RELANCE_3->value === $type && !$historicalThirdRelanceEligible) {
                $expected = false;
            }
            self::assertSame($expected, in_array($this->signalement->getId(), array_map('intval', $ids), true), $type.' '.$now->format('c'));
        }
    }
}
