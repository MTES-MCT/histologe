<?php

namespace App\Repository;

use App\Entity\Bailleur;
use App\Entity\Territory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\QueryException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Territory>
 *
 * @method Territory|null find($id, $lockMode = null, $lockVersion = null)
 * @method Territory|null findOneBy(array<string, mixed> $criteria, array<string, mixed>|null $orderBy = null)
 * @method Territory[]    findAll()
 * @method Territory[]    findBy(array<string, mixed> $criteria, array<string, mixed>|null $orderBy = null, $limit = null, $offset = null)
 */
class TerritoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Territory::class);
    }

    /**
     * Territoires (distincts) des adresses des signalements rattachés au bailleur.
     *
     * @return array<int, Territory>
     */
    public function findBySignalementsOfBailleur(Bailleur $bailleur): array
    {
        return $this->createQueryBuilder('t')
            ->innerJoin('t.addresses', 'a')
            ->innerJoin('a.signalements', 's')
            ->where('s.bailleur = :bailleur')
            ->setParameter('bailleur', $bailleur)
            ->distinct()
            ->orderBy('t.zip', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<int, Territory>
     *
     * @throws QueryException
     */
    public function findAllList(bool $onlyActive = true, bool $indexById = true): array
    {
        $qb = $this->createQueryBuilder('t');

        if ($onlyActive) {
            $qb->where('t.isActive = true');
        }

        $qb->orderBy('t.zip', \SortDirection::Ascending);

        if ($indexById) {
            $qb->indexBy('t', 't.id');
        }

        return $qb
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<string, Territory>
     *
     * @throws QueryException
     */
    public function findAllIndexedByZip(): array
    {
        $qb = $this->createQueryBuilder('t');

        return $qb->indexBy('t', 't.zip')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<int, Territory>
     */
    public function findAllWithAutoAffectationRules(): array
    {
        $qb = $this->createQueryBuilder('t')
            ->innerJoin('t.autoAffectationRules', 'aar')
            ->addSelect('aar')
            ->orderBy('t.zip', \SortDirection::Ascending);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<int, Territory>
     */
    public function findWithAuthorizedCodesInsee(string $inseeCode): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('JSON_CONTAINS(t.authorizedCodesInsee, :insee) = 1')
            ->setParameter('insee', json_encode($inseeCode))
            ->getQuery()
            ->getResult();
    }
}
