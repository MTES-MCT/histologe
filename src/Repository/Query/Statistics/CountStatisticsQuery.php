<?php

namespace App\Repository\Query\Statistics;

use App\Entity\Enum\CreationSource;
use App\Entity\Enum\DesordreCritereZone;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Signalement;
use App\Entity\Territory;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;

class CountStatisticsQuery
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws NonUniqueResultException
     * @throws NoResultException
     */
    public function countImported(?Territory $territory = null, ?User $user = null): int
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->from(Signalement::class, 's')
            ->select('COUNT(s.id)')
            ->innerJoin('s.address', 'address')
            ->andWhere('s.statut NOT IN (:statutList)')
            ->setParameter('statutList', SignalementStatus::excludedStatuses())
            ->andWhere('s.isImported = true');

        if (null !== $territory) {
            $qb->andWhere('address.territory = :territory')->setParameter('territory', $territory);
        }

        if ($user && !$user->isSuperAdmin()) {
            $qb->innerJoin('s.affectations', 'a')
                ->innerJoin('a.partner', 'partner')
                ->andWhere('partner IN (:partners)')
                ->setParameter('partners', $user->getPartners());
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @throws NonUniqueResultException
     * @throws NoResultException
     */
    public function countValidated(bool $removeImported = false): int
    {
        $notStatus = array_merge([SignalementStatus::NEED_VALIDATION], SignalementStatus::excludedStatuses());
        $qb = $this->entityManager->createQueryBuilder()
            ->from(Signalement::class, 's')
            ->select('COUNT(s.id)')
            ->andWhere('s.statut NOT IN (:notStatus)')
            ->setParameter('notStatus', $notStatus);

        if ($removeImported) {
            $qb->andWhere('s.isImported IS NULL OR s.isImported = false');
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @throws NonUniqueResultException
     * @throws NoResultException
     */
    private function countByStatus(SignalementStatus $status, bool $removeImported = false): int
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->from(Signalement::class, 's')
            ->select('COUNT(s.id)')
            ->andWhere('s.statut = :status')
            ->setParameter('status', $status);

        if ($removeImported) {
            $qb->andWhere('s.isImported IS NULL OR s.isImported = false');
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function countClosed(bool $removeImported = false): int
    {
        return $this->countByStatus(SignalementStatus::CLOSED, $removeImported);
    }

    public function countRefused(bool $removeImported = false): int
    {
        return $this->countByStatus(SignalementStatus::REFUSED, $removeImported);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function countByTerritory(bool $removeImported = false): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->from(Signalement::class, 's')
            ->select('COUNT(s.id) AS count, t.zip, t.name, t.id')
            ->innerJoin('s.address', 'address')
            ->leftJoin('address.territory', 't')
            ->where('s.statut NOT IN (:statutList)')
            ->setParameter('statutList', SignalementStatus::excludedStatuses());

        if ($removeImported) {
            $qb->andWhere('s.isImported IS NULL OR s.isImported = false');
        }

        $qb->groupBy('t.id');

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function countCritereByZone(?Territory $territory, ?int $year): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->from(Signalement::class, 's')
            ->select('SUM(CASE WHEN c.type = :batiment THEN 1 ELSE 0 END) AS critere_batiment_count')
            ->addSelect('SUM(CASE WHEN c.type = :logement THEN 1 ELSE 0 END) AS critere_logement_count')
            ->addSelect('SUM(CASE WHEN dc.zoneCategorie = :batimentString THEN 1 ELSE 0 END) AS desordrecritere_batiment_count')
            ->addSelect('SUM(CASE WHEN dc.zoneCategorie = :logementString THEN 1 ELSE 0 END) AS desordrecritere_logement_count')
            ->innerJoin('s.address', 'address')
            ->leftJoin('s.criticites', 'criticites')
            ->leftJoin('criticites.critere', 'c')
            ->leftJoin('s.desordrePrecisions', 'dp')
            ->leftJoin('dp.desordreCritere', 'dc')
            ->setParameter('batiment', 1)
            ->setParameter('logement', 2)
            ->setParameter('batimentString', 'BATIMENT')
            ->setParameter('logementString', 'LOGEMENT');

        $qb->andWhere('s.isImported IS NULL OR s.isImported = false');

        if ($territory) {
            $qb->andWhere('address.territory = :territory')->setParameter('territory', $territory);
        }
        if ($year) {
            $startDate = (new \DateTimeImmutable())->setDate($year, 1, 1)->setTime(0, 0);
            $endDate = $startDate->modify('+1 year');
            $qb->andWhere('s.createdAt >= :startDate AND s.createdAt < :endDate')
                ->setParameter('startDate', $startDate)
                ->setParameter('endDate', $endDate);
        }

        return $qb->getQuery()->getSingleResult();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function countByDesordresCriteres(
        ?Territory $territory,
        ?int $year,
        ?DesordreCritereZone $desordreCritereZone = null,
    ): array {
        $qb = $this->entityManager->createQueryBuilder()
            ->from(Signalement::class, 's')
            ->select('COUNT(s.id) AS count, desordreCriteres.labelCritere')
            ->innerJoin('s.address', 'address')
            ->leftJoin('s.desordrePrecisions', 'dp')
            ->leftJoin('dp.desordreCritere', 'desordreCriteres')
            ->where('s.statut NOT IN (:statutList)')
            ->setParameter('statutList', SignalementStatus::excludedStatuses())
            ->andWhere('s.creationSource = :creationSource')
            ->setParameter('creationSource', CreationSource::FORM_USAGER_V2);

        if ($territory) {
            $qb->andWhere('address.territory = :territory')->setParameter('territory', $territory);
        }
        if ($year) {
            $startDate = (new \DateTimeImmutable())->setDate($year, 1, 1)->setTime(0, 0);
            $endDate = $startDate->modify('+1 year');
            $qb->andWhere('s.createdAt >= :startDate AND s.createdAt < :endDate')
                ->setParameter('startDate', $startDate)
                ->setParameter('endDate', $endDate);
        }

        if ($desordreCritereZone) {
            $qb->andWhere('desordreCriteres.zoneCategorie = :desordreCritereZone')
                ->setParameter('desordreCritereZone', $desordreCritereZone);
        }

        $qb->groupBy('desordreCriteres.labelCritere')
            ->orderBy('count', \SortDirection::Descending)
            ->setMaxResults(5);

        return $qb->getQuery()->getResult();
    }
}
