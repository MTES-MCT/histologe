<?php

namespace App\Repository\Behaviour;

use App\Entity\User;
use App\Factory\Suivi\SuiviMetaDataFactory;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;

class SuiviAuthorAnonymizer
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Remplace le nom et l'email de l'auteur conservés dans les métadonnées de ses suivis
     * par ceux de l'utilisateur anonymisé.
     *
     * Les mises à jour passent par DBAL et non par l'ORM : l'historique des entités
     * (EntityHistoryListener) conserverait sinon les anciennes valeurs.
     *
     * @return int nombre de suivis anonymisés
     */
    public function anonymizeCreatedBy(User $user): int
    {
        $connection = $this->entityManager->getConnection();
        $rows = $connection->fetchAllAssociative(
            'SELECT id, meta_data FROM suivi WHERE created_by_id = :userId AND meta_data IS NOT NULL',
            ['userId' => $user->getId()],
            ['userId' => ParameterType::INTEGER],
        );

        $count = 0;
        foreach ($rows as $row) {
            $metaData = SuiviMetaDataFactory::createFromArray(json_decode((string) $row['meta_data'], true));
            if (null === $metaData->getCreatedByNomComplet() && null === $metaData->getCreatedByUserEmail()) {
                continue;
            }

            $metaData
                ->setCreatedByNomComplet($user->getNomComplet(true))
                ->setCreatedByUserEmail($user->getEmail());

            $connection->executeStatement(
                'UPDATE suivi SET meta_data = :metaData WHERE id = :id',
                ['metaData' => json_encode($metaData->toArray()), 'id' => $row['id']],
                ['metaData' => ParameterType::STRING, 'id' => ParameterType::INTEGER],
            );
            ++$count;
        }

        return $count;
    }
}
