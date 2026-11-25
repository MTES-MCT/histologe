<?php

namespace App\Tests\Functional\Repository;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\Suivi;
use App\Entity\Territory;
use App\Repository\Query\EmailAlert\AskFeedbackUsagerQuery;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class AskFeedbackUsagerQueryCharacterizationTest extends KernelTestCase
{
    private const int NOW = 1735732800;

    private EntityManagerInterface $entityManager;
    private AskFeedbackUsagerQuery $query;
    private Signalement $signalement;
    private string $timeZone;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $this->entityManager->getConnection();
        $this->timeZone = $connection->fetchOne('SELECT @@session.time_zone');
        $connection->executeStatement("SET time_zone = '+00:00'");
        $connection->executeStatement('SET timestamp = '.self::NOW);
        $connection->beginTransaction();
        $this->query = new AskFeedbackUsagerQuery($this->entityManager, 1000000);

        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        self::assertNotNull($territory);
        $address = (new Address())->setStreet('1 rue de la paix')->setCity('Marseille')
            ->setCityCode('13201')->setPostCode('13001')->setTerritory($territory);
        $this->signalement = (new Signalement())
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true)
            ->setStatut(SignalementStatus::ACTIVE)
            ->setIsImported(false)
            ->setCreatedAt($this->date(-500 * 86400))
            ->setAddress($address);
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

    #[DataProvider('thresholds')]
    public function testStrictTimeThresholds(string $stage, int $offset, bool $expected): void
    {
        $this->prepareStage($stage, $offset);
        $this->assertOnlyStage($stage, $expected);
    }

    /** @return iterable<string, array{string, int, bool}> */
    public static function thresholds(): iterable
    {
        foreach (['first' => 45, 'second' => 30, 'third' => 30, 'loop' => 90] as $stage => $days) {
            yield $stage.' avant' => [$stage, -$days * 86400 - 1, true];
            yield $stage.' égal' => [$stage, -$days * 86400, false];
            yield $stage.' après' => [$stage, -$days * 86400 + 1, false];
        }
    }

    #[DataProvider('eligibility')]
    public function testEligibilityForEachQuery(string $stage, string $field, mixed $value, bool $expected): void
    {
        $this->prepareStage($stage);
        match ($field) {
            'status' => $this->signalement->setStatut($value),
            'imported' => $this->signalement->setIsImported($value),
            'vacant' => $this->signalement->setIsLogementVacant($value),
            'abandon' => $this->signalement->setIsUsagerAbandonProcedure($value),
            default => throw new \InvalidArgumentException('Champ inconnu : '.$field),
        };
        $this->entityManager->flush();
        $this->assertOnlyStage($stage, $expected);
    }

    /** @return iterable<string, array{string, string, SignalementStatus|bool|null, bool}> */
    public static function eligibility(): iterable
    {
        foreach (['first', 'second', 'third', 'loop'] as $stage) {
            foreach ([
                ['status', SignalementStatus::ACTIVE, true],
                ['status', SignalementStatus::CLOSED, false],
                ['status', SignalementStatus::REFUSED, false],
                ['status', SignalementStatus::NEED_VALIDATION, false],
                ['imported', false, true],
                ['imported', true, false],
                ['imported', null, false],
                ['vacant', null, true],
                ['vacant', false, true],
                ['vacant', true, false],
                ['abandon', null, true],
                ['abandon', false, true],
                ['abandon', true, false],
            ] as [$field, $value, $expected]) {
                yield $stage.' '.$field.' '.var_export($value, true) => [$stage, $field, $value, $expected];
            }
        }
    }

    public function testProgressionAndPublicFollowUpReset(): void
    {
        $this->add(SuiviCategory::MESSAGE_PARTNER, -200, true);
        $this->assertStages([true, false, false, false]);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -170);
        $this->assertStages([false, true, false, false]);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -140);
        $this->assertStages([false, false, true, false]);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -110);
        $this->assertStages([false, false, false, true]);
        $this->add(SuiviCategory::MESSAGE_USAGER, -50, true);
        $this->assertStages([false, false, false, false]);
    }

    public function testInterruptedCyclesDoNotAccumulateAndLoopRemainsAfterPublicFollowUp(): void
    {
        $this->add(SuiviCategory::MESSAGE_PARTNER, -400, true);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -370);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -340);
        $this->add(SuiviCategory::MESSAGE_USAGER, -300, true);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -270);
        $this->assertStages([false, true, false, false]);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -240);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -210);
        $this->add(SuiviCategory::MESSAGE_USAGER, -100, true);
        $this->assertStages([false, false, false, true]);
    }

    public function testPrivateNonFeedbackAffectsOnlyThirdStage(): void
    {
        $this->add(SuiviCategory::MESSAGE_PARTNER, -200, true);
        $this->add(SuiviCategory::MESSAGE_PARTNER, -1);
        self::assertTrue($this->contains('first'));
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -150);
        self::assertTrue($this->contains('second'));
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -120);
        self::assertFalse($this->contains('third'));
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -100);
        self::assertTrue($this->contains('loop'));
    }

    public function testNoPublicFollowUpAndFeedbackAtSameInstant(): void
    {
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -100);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -80);
        $this->assertStages([false, false, true, false]);
        $this->add(SuiviCategory::MESSAGE_PARTNER, -80, true);
        $this->assertStages([false, false, false, false]);
    }

    public function testFeedbackBeforePublicFollowUpAndDateMutation(): void
    {
        $feedback = $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -150);
        $this->add(SuiviCategory::MESSAGE_PARTNER, -100, true);
        $this->assertStages([true, false, false, false]);
        $feedback->setCreatedAt($this->date(-100 * 86400));
        $this->entityManager->flush();
        $this->assertStages([false, false, false, false]);
        $feedback->setCreatedAt($this->date(-60 * 86400));
        $this->entityManager->flush();
        $this->assertStages([false, true, false, false]);
    }

    #[DataProvider('customPeriods')]
    public function testExplicitPeriodIsUsed(string $stage): void
    {
        $this->prepareStage($stage, -10 * 86400);
        $ids = match ($stage) {
            'first' => $this->query->findSignalementsForFirstAskFeedbackRelance(9),
            'second' => $this->query->findSignalementsForSecondAskFeedbackRelance(9),
            'third' => $this->query->findSignalementsForThirdAskFeedbackRelance(9),
            'loop' => $this->query->findSignalementsForLoopAskFeedbackRelance(9),
            default => throw new \InvalidArgumentException('Étape inconnue : '.$stage),
        };
        self::assertContains($this->signalement->getId(), array_map('intval', $ids));
        self::assertFalse($this->contains($stage));
    }

    /** @return iterable<string, array{string}> */
    public static function customPeriods(): iterable
    {
        foreach (['first', 'second', 'third', 'loop'] as $stage) {
            yield $stage => [$stage];
        }
    }

    public function testMutatingCategoryVisibilityAndDeletingFollowUpRecomputesResults(): void
    {
        $public = $this->add(SuiviCategory::MESSAGE_PARTNER, -100, true);
        $feedback = $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -60);
        $this->assertStages([false, true, false, false]);
        $feedback->setCategory(SuiviCategory::MESSAGE_PARTNER);
        $this->entityManager->flush();
        $this->assertStages([true, false, false, false]);
        $feedback->setCategory(SuiviCategory::ASK_FEEDBACK_SENT);
        $public->setIsVisibleForUsager(false);
        $this->entityManager->flush();
        $this->assertStages([false, false, false, false]);
        $public->setIsVisibleForUsager(true);
        $this->entityManager->remove($feedback);
        $this->entityManager->flush();
        $this->assertStages([true, false, false, false]);
    }

    public function testPrivateFollowUpBeforeAndAtFirstFeedbackDoesNotBlockThird(): void
    {
        $this->add(SuiviCategory::MESSAGE_PARTNER, -200, true);
        $this->add(SuiviCategory::MESSAGE_PARTNER, -151);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -150);
        $this->add(SuiviCategory::MESSAGE_PARTNER, -150);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -120);
        $this->assertStages([false, false, true, false]);
    }

    public function testDeletingBlockerPhysicallyOrLogically(): void
    {
        $this->prepareStage('third');
        $blocker = $this->add(SuiviCategory::MESSAGE_PARTNER, -1);
        $this->assertStages([false, false, false, false]);
        $blocker->setDeletedAt($this->date(0));
        $this->entityManager->flush();
        $this->assertStages([false, false, false, false]);
        $this->entityManager->remove($blocker);
        $this->entityManager->flush();
        $this->assertStages([false, false, true, false]);
    }

    public function testDeletingLoopFeedbackPhysicallyOrLogically(): void
    {
        $this->add(SuiviCategory::MESSAGE_PARTNER, -400, true);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -150);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -120);
        $last = $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -100);
        $this->assertStages([false, false, false, true]);
        $last->setDeletedAt($this->date(0));
        $this->entityManager->flush();
        $this->assertStages([false, false, false, true]);
        $this->entityManager->remove($last);
        $this->entityManager->flush();
        $this->assertStages([false, false, true, false]);
    }

    public function testBackdatedPublicFollowUpAndRetroactiveMutation(): void
    {
        $this->add(SuiviCategory::MESSAGE_PARTNER, -200, true);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -150);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -120);
        $this->add(SuiviCategory::ASK_FEEDBACK_SENT, -100);
        $this->assertStages([false, false, false, true]);
        $public = $this->add(SuiviCategory::MESSAGE_USAGER, -130, true);
        $this->assertStages([false, false, true, false]);
        $public->setCreatedAt($this->date(-160 * 86400));
        $this->entityManager->flush();
        $this->assertStages([false, false, false, true]);
    }

    #[DataProvider('customPeriods')]
    public function testSuccessiveEligibilityChanges(string $stage): void
    {
        $this->prepareStage($stage);
        $this->assertOnlyStage($stage, true);
        $this->signalement->setStatut(SignalementStatus::CLOSED);
        $this->entityManager->flush();
        $this->assertOnlyStage($stage, false);
        $this->signalement->setStatut(SignalementStatus::ACTIVE);
        $this->entityManager->flush();
        $this->assertOnlyStage($stage, true);
        $this->signalement->setStatut(SignalementStatus::REFUSED);
        $this->entityManager->flush();
        $this->assertOnlyStage($stage, false);
        $this->signalement->setStatut(SignalementStatus::ACTIVE)->setIsImported(true);
        $this->entityManager->flush();
        $this->assertOnlyStage($stage, false);
        $this->signalement->setIsImported(false)->setIsLogementVacant(true);
        $this->entityManager->flush();
        $this->assertOnlyStage($stage, false);
        $this->signalement->setIsLogementVacant(false)->setIsUsagerAbandonProcedure(true);
        $this->entityManager->flush();
        $this->assertOnlyStage($stage, false);
        $this->signalement->setIsUsagerAbandonProcedure(false);
        $this->entityManager->flush();
        $this->assertOnlyStage($stage, true);
    }

    private function prepareStage(string $stage, ?int $lastOffset = null): void
    {
        $lastOffset ??= match ($stage) {
            'first' => -46 * 86400,
            'second', 'third' => -31 * 86400,
            'loop' => -91 * 86400,
            default => throw new \InvalidArgumentException('Étape inconnue : '.$stage),
        };
        if ('first' === $stage) {
            $this->addAt(SuiviCategory::MESSAGE_PARTNER, $lastOffset, true);

            return;
        }
        $this->add(SuiviCategory::MESSAGE_PARTNER, -400, true);
        $count = match ($stage) {
            'second' => 1, 'third' => 2, 'loop' => 3,
            default => throw new \InvalidArgumentException('Étape inconnue : '.$stage),
        };
        for ($i = $count - 1; $i >= 0; --$i) {
            $this->addAt(SuiviCategory::ASK_FEEDBACK_SENT, $lastOffset - $i * 86400);
        }
    }

    private function add(SuiviCategory $category, int $days, bool $visible = false): Suivi
    {
        return $this->addAt($category, $days * 86400, $visible);
    }

    private function addAt(SuiviCategory $category, int $offset, bool $visible = false): Suivi
    {
        $suivi = (new Suivi())->setSignalement($this->signalement)->setDescription('')
            ->setCategory($category)->setType(SuiviCategory::getSuiviTypeForSuiviCategory($category))
            ->setIsVisibleForUsager($visible)->setCreatedAt($this->date($offset));
        $this->entityManager->persist($suivi);
        $this->entityManager->flush();

        return $suivi;
    }

    private function date(int $offset): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@'.(self::NOW + $offset)))->setTimezone(new \DateTimeZone('UTC'));
    }

    private function contains(string $stage): bool
    {
        $ids = match ($stage) {
            'first' => $this->query->findSignalementsForFirstAskFeedbackRelance(),
            'second' => $this->query->findSignalementsForSecondAskFeedbackRelance(),
            'third' => $this->query->findSignalementsForThirdAskFeedbackRelance(),
            'loop' => $this->query->findSignalementsForLoopAskFeedbackRelance(),
            default => throw new \InvalidArgumentException('Étape inconnue : '.$stage),
        };

        return in_array($this->signalement->getId(), array_map('intval', $ids), true);
    }

    /** @param array{bool, bool, bool, bool} $expected */
    private function assertStages(array $expected): void
    {
        foreach (['first', 'second', 'third', 'loop'] as $index => $stage) {
            self::assertSame($expected[$index], $this->contains($stage), $stage);
        }
    }

    private function assertOnlyStage(string $stage, bool $expected): void
    {
        foreach (['first', 'second', 'third', 'loop'] as $candidate) {
            self::assertSame($candidate === $stage && $expected, $this->contains($candidate), $candidate);
        }
    }
}
