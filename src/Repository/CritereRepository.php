<?php

namespace App\Repository;

use App\Entity\Critere;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Critere>
 *
 * @method Critere|null find($id, $lockMode = null, $lockVersion = null)
 * @method Critere|null findOneBy(array<string, mixed> $criteria, array<string, mixed>|null $orderBy = null)
 * @method Critere[]    findAll()
 * @method Critere[]    findBy(array<string, mixed> $criteria, array<string, mixed>|null $orderBy = null, $limit = null, $offset = null)
 */
class CritereRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Critere::class);
    }

    /**
     * @return array<int, Critere>
     */
    public function findAllList(): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.isArchive != true')
            ->indexBy('c', 'c.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * @throws NonUniqueResultException
     */
    public function findByLabel(string $label): ?Critere
    {
        return $this->createQueryBuilder('c')
            ->where('c.label LIKE :label')
            ->setParameter('label', "%{$label}%")
            ->andWhere('c.isArchive = false')
            ->getQuery()
            ->getOneOrNullResult();
    }
}
