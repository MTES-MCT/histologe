<?php

namespace App\Repository;

use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\SignalementRelanceState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SignalementRelanceState>
 *
 * @method SignalementRelanceState|null find($id, $lockMode = null, $lockVersion = null)
 * @method SignalementRelanceState|null findOneBy(array<string, mixed> $criteria, array<string, mixed>|null $orderBy = null)
 * @method SignalementRelanceState[]    findAll()
 * @method SignalementRelanceState[]    findBy(array<string, mixed> $criteria, array<string, mixed>|null $orderBy = null, $limit = null, $offset = null)
 */
class SignalementRelanceStateRepository extends ServiceEntityRepository
{
    /**
     * @return list<int>
     */
    public function findSignalementIdsToRelance(
        RelanceType $relanceType,
        \DateTimeImmutable $referenceAt,
        int $limit,
    ): array {
        $signalementIds = $this->createQueryBuilder('relanceState')
            ->select('signalement.id')
            ->innerJoin('relanceState.signalement', 'signalement')
            ->where('relanceState.relanceContext = :relanceContext')
            ->andWhere('relanceState.nextRelanceType = :relanceType')
            ->andWhere('relanceState.nextRelanceAt < :referenceAt')
            ->andWhere('signalement.statut = :activeStatus')
            ->andWhere('signalement.isImported = :isImported')
            ->andWhere('(signalement.isLogementVacant IS NULL OR signalement.isLogementVacant = :isNotVacant)')
            ->andWhere('(signalement.isUsagerAbandonProcedure IS NULL OR signalement.isUsagerAbandonProcedure = :hasNoAbandonRequest)')
            ->setParameter('relanceContext', RelanceContext::FEEDBACK_USAGER->value)
            ->setParameter('relanceType', $relanceType->value)
            ->setParameter('referenceAt', $referenceAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('activeStatus', SignalementStatus::ACTIVE->value)
            ->setParameter('isImported', false, Types::BOOLEAN)
            ->setParameter('isNotVacant', false, Types::BOOLEAN)
            ->setParameter('hasNoAbandonRequest', false, Types::BOOLEAN)
            ->orderBy('relanceState.nextRelanceAt', 'ASC')
            ->addOrderBy('signalement.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map('intval', $signalementIds));
    }

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SignalementRelanceState::class);
    }
}
