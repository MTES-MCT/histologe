<?php

namespace App\Tests\Functional\Command\Cron;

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
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class AskFeedbackUsagerRelanceStateCommandTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private string $databaseTimeZone;
    private string|false $previousApp;
    private string|false $previousDailyLimit;
    private ?string $previousEnvDailyLimit;
    private ?string $previousServerDailyLimit;

    protected function setUp(): void
    {
        $this->previousApp = getenv('APP');
        $this->previousDailyLimit = getenv('LIMIT_DAILY_RELANCES_BY_REQUEST');
        $this->previousEnvDailyLimit = $_ENV['LIMIT_DAILY_RELANCES_BY_REQUEST'] ?? null;
        $this->previousServerDailyLimit = $_SERVER['LIMIT_DAILY_RELANCES_BY_REQUEST'] ?? null;
        putenv('APP=test');
        putenv('LIMIT_DAILY_RELANCES_BY_REQUEST=1');
        $_ENV['LIMIT_DAILY_RELANCES_BY_REQUEST'] = '1';
        $_SERVER['LIMIT_DAILY_RELANCES_BY_REQUEST'] = '1';

        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $this->entityManager->getConnection();
        $this->databaseTimeZone = (string) $connection->fetchOne('SELECT @@session.time_zone');
        $connection->executeStatement("SET time_zone = '+00:00'");
        $connection->beginTransaction();
        $connection->executeStatement(
            'UPDATE signalement SET statut = :status',
            ['status' => SignalementStatus::CLOSED->value],
        );
    }

    protected function tearDown(): void
    {
        try {
            $connection = $this->entityManager->getConnection();
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $connection->executeStatement('SET time_zone = ?', [$this->databaseTimeZone]);
        } finally {
            parent::tearDown();
            $this->restoreEnvironmentValue('APP', $this->previousApp);
            $this->restoreEnvironmentValue('LIMIT_DAILY_RELANCES_BY_REQUEST', $this->previousDailyLimit);
            $this->restoreSuperglobalValue($_ENV, 'LIMIT_DAILY_RELANCES_BY_REQUEST', $this->previousEnvDailyLimit);
            $this->restoreSuperglobalValue($_SERVER, 'LIMIT_DAILY_RELANCES_BY_REQUEST', $this->previousServerDailyLimit);
        }
    }

    public function testPersistentSelectionRecalculatesAllTypesAndDoesNotSelectThemAgainImmediately(): void
    {
        $signalementsByType = [];
        foreach (RelanceType::cases() as $relanceType) {
            $signalementsByType[$relanceType->value] = $this->createRelanceCandidate($relanceType, $this->date('-1 day'));
        }
        $this->entityManager->flush();

        $firstRun = $this->runRegisteredAskFeedbackCommand(['--use-relance-state' => true]);

        self::assertSame(Command::SUCCESS, $firstRun->getStatusCode());
        self::assertStringContainsString('Mode de sélection utilisé : état de relance persistant', $firstRun->getDisplay());
        foreach (RelanceType::cases() as $relanceType) {
            self::assertStringContainsString($this->processedCountFor($relanceType, 1), $firstRun->getDisplay());
        }
        self::assertEmailCount(5);

        foreach ($signalementsByType as $typeValue => $signalement) {
            $relanceType = RelanceType::from($typeValue);
            $state = $this->findState($signalement);
            self::assertSame($this->nextTypeAfter($relanceType), $state->getNextRelanceType());
            self::assertSame($relanceType, $state->getLastRelanceType());
            self::assertNotNull($state->getLastRelanceAt());
            self::assertEquals(
                $state->getLastRelanceAt()->modify(sprintf('+%d days', $state->getNextRelanceType()->getDelayInDays())),
                $state->getNextRelanceAt(),
            );
        }

        $feedbackCountsBeforeSecondRun = array_map(fn (Signalement $signalement): int => $this->feedbackCount($signalement), $signalementsByType);
        $secondRun = $this->runRegisteredAskFeedbackCommand(['--use-relance-state' => true]);

        self::assertSame(Command::SUCCESS, $secondRun->getStatusCode());
        foreach (RelanceType::cases() as $relanceType) {
            self::assertStringContainsString($this->processedCountFor($relanceType, 0), $secondRun->getDisplay());
        }
        self::assertSame($feedbackCountsBeforeSecondRun, array_map(fn (Signalement $signalement): int => $this->feedbackCount($signalement), $signalementsByType));
        self::assertEmailCount(6);
    }

    public function testPersistentSelectionAppliesTheDailyLimitIndependentlyToEachType(): void
    {
        $candidatesByType = [];
        foreach (RelanceType::cases() as $relanceType) {
            $candidatesByType[$relanceType->value] = [
                $this->createRelanceCandidate($relanceType, $this->date('-2 days')),
                $this->createRelanceCandidate($relanceType, $this->date('-1 day')),
            ];
        }
        $this->entityManager->flush();

        $commandTester = $this->runRegisteredAskFeedbackCommand(['--use-relance-state' => true]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        foreach (RelanceType::cases() as $relanceType) {
            self::assertStringContainsString($this->processedCountFor($relanceType, 1), $commandTester->getDisplay());
            self::assertSame(1, $this->feedbackCount($candidatesByType[$relanceType->value][0]));
            self::assertSame($this->previousFeedbackCount($relanceType), $this->feedbackCount($candidatesByType[$relanceType->value][1]));
        }
    }

    public function testPersistentSelectionInDebugDoesNotSendOrChangeState(): void
    {
        $signalement = $this->createRelanceCandidate(RelanceType::RELANCE_1, $this->date('-1 day'));
        $this->entityManager->flush();
        $stateBefore = $this->findState($signalement);
        $nextRelanceAtBefore = $stateBefore->getNextRelanceAt();
        $feedbackCountBefore = $this->feedbackCount($signalement);

        $commandTester = $this->runRegisteredAskFeedbackCommand([
            '--debug' => true,
            '--use-relance-state' => true,
        ]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        self::assertStringContainsString('Mode de sélection utilisé : état de relance persistant', $commandTester->getDisplay());
        self::assertStringContainsString($this->processedCountFor(RelanceType::RELANCE_1, 1), $commandTester->getDisplay());
        self::assertSame($feedbackCountBefore, $this->feedbackCount($signalement));
        self::assertSame(RelanceType::RELANCE_1, $stateBefore->getNextRelanceType());
        self::assertEquals($nextRelanceAtBefore, $stateBefore->getNextRelanceAt());
        self::assertNull($stateBefore->getLastRelanceType());
        self::assertEmailCount(0);
    }

    public function testHistoricalDefaultSelectionRecalculatesTheRelanceState(): void
    {
        $signalement = $this->createRelanceCandidate(RelanceType::RELANCE_1, $this->date('-1 day'), false);
        $this->entityManager->flush();

        $commandTester = $this->runRegisteredAskFeedbackCommand([]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        self::assertStringContainsString('Mode de sélection utilisé : historique', $commandTester->getDisplay());
        self::assertStringContainsString($this->processedCountFor(RelanceType::RELANCE_1, 1), $commandTester->getDisplay());
        $state = $this->findState($signalement);
        self::assertSame(RelanceType::RELANCE_2, $state->getNextRelanceType());
        self::assertSame(RelanceType::RELANCE_1, $state->getLastRelanceType());
        self::assertEmailCount(2);
    }

    /** @param array<string, bool> $options */
    private function runRegisteredAskFeedbackCommand(array $options): CommandTester
    {
        $application = new Application(static::$kernel);
        $commandTester = new CommandTester($application->find('app:ask-feedback-usager'));
        $commandTester->execute($options);

        return $commandTester;
    }

    private function createRelanceCandidate(
        RelanceType $relanceType,
        \DateTimeImmutable $nextRelanceAt,
        bool $createState = true,
    ): Signalement {
        $feedbackCount = match ($relanceType) {
            RelanceType::RELANCE_1 => 0,
            RelanceType::RELANCE_2 => 1,
            RelanceType::RELANCE_3 => 2,
            RelanceType::RELANCE_LOOP => 3,
        };
        $publicSuiviAt = $this->date(sprintf('-%d days', 100 + 100 * $feedbackCount));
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
            ->setMailOccupant(sprintf('relance-%s@example.com', uniqid()))
            ->setCreatedAt($publicSuiviAt->modify('-100 days'))
            ->setAddress($address);
        $this->entityManager->persist($address);
        $this->entityManager->persist($signalement);
        $this->entityManager->flush();

        $this->addSuivi($signalement, SuiviCategory::MESSAGE_PARTNER, $publicSuiviAt, true);
        for ($feedbackIndex = 0; $feedbackIndex < $feedbackCount; ++$feedbackIndex) {
            $this->addSuivi(
                $signalement,
                SuiviCategory::ASK_FEEDBACK_SENT,
                $publicSuiviAt->modify(sprintf('+%d days', 10 * ($feedbackIndex + 1))),
            );
        }

        if ($createState) {
            $state = (new SignalementRelanceState($signalement, $relanceType))
                ->setNextRelanceAt($nextRelanceAt);
            $this->entityManager->persist($state);
        }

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
        $state = $this->entityManager->getRepository(SignalementRelanceState::class)->findOneBy([
            'signalement' => $signalement,
            'relanceContext' => RelanceContext::FEEDBACK_USAGER,
        ]);
        self::assertInstanceOf(SignalementRelanceState::class, $state);

        return $state;
    }

    private function feedbackCount(Signalement $signalement): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM suivi WHERE signalement_id = :signalementId AND category = :category',
            ['signalementId' => $signalement->getId(), 'category' => SuiviCategory::ASK_FEEDBACK_SENT->value],
        );
    }

    private function previousFeedbackCount(RelanceType $relanceType): int
    {
        return match ($relanceType) {
            RelanceType::RELANCE_1 => 0,
            RelanceType::RELANCE_2 => 1,
            RelanceType::RELANCE_3 => 2,
            RelanceType::RELANCE_LOOP => 3,
        };
    }

    private function nextTypeAfter(RelanceType $relanceType): RelanceType
    {
        return match ($relanceType) {
            RelanceType::RELANCE_1 => RelanceType::RELANCE_2,
            RelanceType::RELANCE_2 => RelanceType::RELANCE_3,
            RelanceType::RELANCE_3, RelanceType::RELANCE_LOOP => RelanceType::RELANCE_LOOP,
        };
    }

    private function processedCountFor(RelanceType $relanceType, int $count): string
    {
        $message = match ($relanceType) {
            RelanceType::RELANCE_1 => 'en première relance',
            RelanceType::RELANCE_2 => 'en 2è relance',
            RelanceType::RELANCE_3 => 'en 3è relance',
            RelanceType::RELANCE_LOOP => 'en phase “boucle”',
        };

        return sprintf('%d signalement(s) %s', $count, $message);
    }

    private function date(string $modifier): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify($modifier);
    }

    private function restoreEnvironmentValue(string $name, string|false $value): void
    {
        if (false === $value) {
            putenv($name);

            return;
        }

        putenv(sprintf('%s=%s', $name, $value));
    }

    /** @param array<string, mixed> $environment */
    private function restoreSuperglobalValue(array &$environment, string $name, ?string $value): void
    {
        if (null === $value) {
            unset($environment[$name]);

            return;
        }

        $environment[$name] = $value;
    }
}
