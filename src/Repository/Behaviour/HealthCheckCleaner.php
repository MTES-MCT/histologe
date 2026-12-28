<?php

namespace App\Repository\Behaviour;

use App\Entity\HealthCheckResult;
use Doctrine\ORM\EntityManagerInterface;

class HealthCheckCleaner implements EntityCleanerRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function getClassName(): string
    {
        return HealthCheckResult::class;
    }

    /**
     * @throws \DateMalformedStringException
     */
    public function cleanOlderThan(string $period = HealthCheckResult::EXPIRATION_PERIOD_DEFAULT): int
    {
        $expirationDate = new \DateTimeImmutable($period);

        $queryBuilder = $this->entityManager->createQueryBuilder();
        $queryBuilder->delete()
            ->from(HealthCheckResult::class, 'h')
            ->andWhere('h.createdAt < :expirationDate')
            ->setParameter('expirationDate', $expirationDate)
        ;

        return $queryBuilder->getQuery()->execute();
    }
}
