<?php

namespace App\Repository\Behaviour;

use App\Entity\Enum\NotificationType;
use App\Entity\Notification;
use App\Entity\User;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;

class NotificationUpdater
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param array<int, int|string> $ids
     */
    public function markAsSeenForUser(User $user, array $ids = []): void
    {
        $connection = $this->entityManager->getConnection();
        [$whereClause, $params, $paramTypes] = $this->buildEditableNotificationsFilter($user, $ids);

        // marque les notifications vues
        $connection->executeStatement(
            'UPDATE notification n SET is_seen = TRUE WHERE '.$whereClause,
            $params,
            $paramTypes
        );

        // compatibilité Mysql/PostgreSQL
        $isPostgres = $connection->getDatabasePlatform() instanceof PostgreSQLPlatform;
        $insertPrefix = $isPostgres ? 'INSERT INTO' : 'INSERT IGNORE INTO';
        $conflictSuffix = $isPostgres ? ' ON CONFLICT (suivi_id, user_id, usager) DO NOTHING' : '';

        // marque les suivis liés aux notifications vus
        $connection->executeStatement(
            $insertPrefix.' suivi_view (suivi_id, user_id, usager, created_at)
            SELECT DISTINCT n.suivi_id, n.user_id, FALSE, CURRENT_TIMESTAMP
            FROM notification n
            WHERE '.$whereClause.' AND n.suivi_id IS NOT NULL'.$conflictSuffix,
            $params,
            $paramTypes,
        );
    }

    /**
     * @param array<int, int|string> $ids
     *
     * @return array{string, array<string, mixed>, array<string, ParameterType|ArrayParameterType>}
     */
    private function buildEditableNotificationsFilter(User $user, array $ids = []): array
    {
        $conditions = ['n.user_id = :userId', 'n.type IN (:types)', 'n.deleted = false'];
        $params = [
            'userId' => $user->getId(),
            'types' => [
                NotificationType::NOUVEAU_SUIVI->value,
                NotificationType::NOUVELLE_MENTION->value,
                NotificationType::CLOTURE_SIGNALEMENT->value,
                NotificationType::NOUVEL_ABONNEMENT->value,
                NotificationType::DEMANDE_ABANDON_PROCEDURE->value,
            ],
        ];
        $paramTypes = ['userId' => ParameterType::INTEGER, 'types' => ArrayParameterType::STRING];

        if ([] !== $ids) {
            $conditions[] = 'n.id IN (:ids)';
            $params['ids'] = array_map('intval', $ids);
            $paramTypes['ids'] = ArrayParameterType::INTEGER;
        }

        return [implode(' AND ', $conditions), $params, $paramTypes];
    }

    /**
     * @param array<int, Notification> $notifications
     * @param array<string, mixed>     $data
     */
    public function massUpdate(array $notifications, array $data): void
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->update(Notification::class, 'n')
            ->set('n.waitMailingSummary', ':waitMailingSummary')
            ->setParameter('waitMailingSummary', $data['waitMailingSummary'])
            ->where('n.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Notification $notification) => $notification->getId(), $notifications));

        if (isset($data['mailingSummarySentAt'])) {
            $qb->set('n.mailingSummarySentAt', ':mailingSummarySentAt')
                ->setParameter('mailingSummarySentAt', $data['mailingSummarySentAt']);
        }

        $qb->getQuery()->execute();
    }
}
