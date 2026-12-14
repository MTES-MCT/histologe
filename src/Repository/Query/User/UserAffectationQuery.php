<?php

namespace App\Repository\Query\User;

use App\Entity\Affectation;
use App\Entity\Enum\AffectationStatus;
use App\Entity\Enum\UserStatus;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class UserAffectationQuery
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return array<int, array<string, int|string>>
     */
    public function findInactiveWithNbAffectationPending(): array
    {
        $pendingUsers = $this->entityManager->createQueryBuilder()
            ->select('u.email, u.createdAt AS created_at, COUNT(a.id) AS nb_signalements')
            ->from(User::class, 'u')
            ->leftJoin('u.userPartners', 'up')
            ->leftJoin(Affectation::class, 'a', 'WITH', 'a.partner = up.partner AND a.statut = :statut_wait')
            ->where('u.statut = :statut_inactive')
            ->andWhere('DATE(u.createdAt) <= :date_limit')
            ->andWhere('JSON_CONTAINS(u.roles, :role_usager) = 0')
            ->setParameter('statut_wait', AffectationStatus::WAIT)
            ->setParameter('statut_inactive', UserStatus::INACTIVE)
            ->setParameter('date_limit', (new \DateTimeImmutable('-10 days'))->format('Y-m-d'))
            ->setParameter('role_usager', '"ROLE_USAGER"')
            ->groupBy('u.id')
            ->orderBy('nb_signalements', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static function ($pendingUser) {
            return [
                'email' => $pendingUser['email'],
                'nb_signalements' => (int) $pendingUser['nb_signalements'],
                'created_at' => $pendingUser['created_at'],
            ];
        }, $pendingUsers);
    }
}
