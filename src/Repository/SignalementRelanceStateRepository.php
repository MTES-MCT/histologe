<?php

namespace App\Repository;

use App\Entity\SignalementRelanceState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SignalementRelanceState::class);
    }
}
