<?php

namespace App\Repository;

use App\Entity\HealthCheckResult;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<HealthCheckResult>
 */
class HealthCheckResultRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HealthCheckResult::class);
    }

    /**
     * @return list<HealthCheckResult>
     */
    public function findLatestByServiceAndContainer(): array
    {
        $queryBuilder = $this->createQueryBuilder('healthCheckResult');
        $subQuery = $this->createQueryBuilder('newerResult')
            ->select('newerResult.id')
            ->where('newerResult.service = healthCheckResult.service')
            ->andWhere('newerResult.container = healthCheckResult.container')
            ->andWhere('(newerResult.createdAt > healthCheckResult.createdAt OR (newerResult.createdAt = healthCheckResult.createdAt AND newerResult.id > healthCheckResult.id))');

        /** @var list<HealthCheckResult> $results */
        $results = $queryBuilder
            ->where($queryBuilder->expr()->not($queryBuilder->expr()->exists($subQuery->getDQL())))
            ->orderBy('healthCheckResult.service', \SortDirection::Ascending)
            ->addOrderBy('healthCheckResult.container', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        return $results;
    }
}
