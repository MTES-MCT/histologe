<?php

namespace App\Repository\Query\RelanceAuto;

use App\Dto\RelanceAuto\RelanceSuiviEntry;
use Doctrine\ORM\EntityManagerInterface;

class RelanceSuiviQuery
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Les suivis sont triés par date croissante, sans ordre garanti pour les dates identiques.
     * Une liste vide signifie que le signalement n'existe pas ; un signalement sans suivi produit une entrée sans date de suivi.
     *
     * @return list<RelanceSuiviEntry>
     */
    public function findForSignalement(int $signalementId): array
    {
        $rows = $this->entityManager->getConnection()->createQueryBuilder()
            ->select('s.created_at AS signalement_created_at', 'su.created_at', 'su.is_visible_for_usager', 'su.category')
            ->from('signalement', 's')
            ->leftJoin('s', 'suivi', 'su', 'su.signalement_id = s.id')
            ->where('s.id = :id')
            ->setParameter('id', $signalementId)
            ->orderBy('su.created_at')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static fn (array $row) => new RelanceSuiviEntry(
            new \DateTimeImmutable($row['signalement_created_at']),
            null !== $row['created_at'] ? new \DateTimeImmutable($row['created_at']) : null,
            null !== $row['is_visible_for_usager'] ? (bool) $row['is_visible_for_usager'] : null,
            $row['category'],
        ), $rows);
    }
}
