<?php

namespace App\Tests\Unit\Service\RelanceAuto;

use App\Dto\RelanceAuto\RelanceSuiviEntry;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Signalement;
use App\Repository\Query\RelanceAuto\RelanceAutoUsagerQuery;
use App\Repository\SignalementRelanceStateRepository;
use App\Service\RelanceAuto\RelanceStateCalculator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RelanceStateRecalculatorEligibilityTest extends TestCase
{
    #[DataProvider('provideEligibility')]
    public function testRecalculationIgnoresEligibility(SignalementStatus $status, ?bool $imported, ?bool $vacant, ?bool $abandon): void
    {
        $signalement = $this->createMock(Signalement::class);
        $signalement->method('getStatut')->willReturn($status);
        $signalement->method('getIsImported')->willReturn($imported);
        $signalement->method('getIsLogementVacant')->willReturn($vacant);
        $signalement->method('getIsUsagerAbandonProcedure')->willReturn($abandon);
        $signalement->method('getId')->willReturn(42);

        $history = $this->createMock(RelanceAutoUsagerQuery::class);
        $history->expects(self::once())->method('findForSignalement')
            ->willReturn([new RelanceSuiviEntry(new \DateTimeImmutable('2025-01-01'), null, null, null)]);
        $repository = $this->createMock(SignalementRelanceStateRepository::class);
        $repository->expects(self::once())->method('findOneBy')->willReturn(null);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('persist');
        $entityManager->expects(self::never())->method('flush');

        $result = new RelanceStateCalculator($entityManager, $repository, $history)->calculate($signalement);
        self::assertSame($signalement, $result->getSignalement());
        self::assertSame(RelanceType::RELANCE_1, $result->getNextRelanceType());
    }

    /** @return iterable<string, array{SignalementStatus, ?bool, ?bool, ?bool}> */
    public static function provideEligibility(): iterable
    {
        foreach (SignalementStatus::cases() as $status) {
            yield 'statut '.$status->value => [$status, false, false, false];
        }
        yield 'importé' => [SignalementStatus::ACTIVE, true, false, false];
        yield 'import inconnu' => [SignalementStatus::ACTIVE, null, false, false];
        yield 'vacant' => [SignalementStatus::ACTIVE, false, true, false];
        yield 'vacance inconnue' => [SignalementStatus::ACTIVE, false, null, false];
        yield 'abandon' => [SignalementStatus::ACTIVE, false, false, true];
        yield 'abandon inconnu' => [SignalementStatus::ACTIVE, false, false, null];
        yield 'vacance et abandon inconnus' => [SignalementStatus::ACTIVE, false, null, null];
        yield 'plusieurs critères défavorables' => [SignalementStatus::ACTIVE, true, true, true];
    }
}
