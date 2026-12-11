<?php

namespace App\Repository;

use App\Entity\Affectation;
use App\Entity\Enum\AffectationStatus;
use App\Entity\Enum\InterconnectionAuthType;
use App\Entity\Enum\InterfacageType;
use App\Entity\Enum\PartnerType;
use App\Entity\Enum\Qualification;
use App\Entity\Enum\SignalementStatus;
use App\Entity\JobEvent;
use App\Entity\Partner;
use App\Entity\Territory;
use App\Service\Interconnection\Esabora\EsaboraSCHSService;
use App\Service\Interconnection\Esabora\EsaboraSISHService;
use App\Service\Interconnection\Esabora\Handler\AbstractDossierSISHHandler;
use App\Service\ListFilters\SearchAffectationWithoutSubscription;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Affectation>
 *
 * @method Affectation|null find($id, $lockMode = null, $lockVersion = null)
 * @method Affectation|null findOneBy(array<string, mixed> $criteria, array<string, mixed>|null $orderBy = null)
 * @method Affectation[]    findAll()
 * @method Affectation[]    findBy(array<string, mixed> $criteria, array<string, mixed>|null $orderBy = null, $limit = null, $offset = null)
 */
class AffectationRepository extends ServiceEntityRepository
{
    private const int DELAY_VISITE_AFTER_AFFECTATION = 15;

    public function __construct(
        ManagerRegistry $registry,
    ) {
        parent::__construct($registry, Affectation::class);
    }

    /**
     * @param PartnerType|PartnerType[] $partnerType
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAffectationSubscribedToEsabora(
        PartnerType|array $partnerType,
        ?bool $isSynchronized = true,
        ?string $uuidSignalement = null,
        ?Territory $territory = null,
        ?AffectationStatus $affectationStatus = null,
        ?int $nbDaysBeforeDesync = null,
    ): array {
        $qb = $this->createQueryBuilder('a');
        $qb->select('a AS affectation', 's.uuid AS signalement_uuid');
        $qb = $qb
            ->innerJoin('a.partner', 'p')
            ->innerJoin('a.signalement', 's')
            ->innerJoin('s.address', 'address')
            ->where('p.esaboraUrl IS NOT NULL')
            ->andWhere('p.isEsaboraActive = true')
            ->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->andX(
                        'p.authenticationType = :static_token',
                        'p.esaboraToken IS NOT NULL',
                    ),
                    $qb->expr()->andX(
                        'p.authenticationType = :oauth2',
                        'p.esaboraOauth2TokenUrl IS NOT NULL',
                        'p.esaboraOauth2ClientId IS NOT NULL',
                    ),
                )
            )
            ->andWhere('s.statut NOT IN (:signalement_status_list)')
            ->setParameter('static_token', InterconnectionAuthType::STATIC_TOKEN->value)
            ->setParameter('oauth2', InterconnectionAuthType::OAUTH2_CLIENT_CREDENTIALS->value)
            ->setParameter('signalement_status_list', SignalementStatus::excludedStatuses());

        if (is_array($partnerType)) {
            $serviceType = in_array(PartnerType::ARS, $partnerType) ? EsaboraSISHService::SERVICE_TYPE : EsaboraSCHSService::SERVICE_TYPE;
            $qb->andWhere('p.type IN (:partner_types)')->setParameter('partner_types', $partnerType);
        } else {
            $serviceType = PartnerType::ARS === $partnerType ? EsaboraSISHService::SERVICE_TYPE : EsaboraSCHSService::SERVICE_TYPE;
            $qb->andWhere('p.type = :partner_type')->setParameter('partner_type', $partnerType);
        }

        if (null !== $isSynchronized) {
            $qb->andWhere('a.isSynchronized = :is_synchronized')
                ->setParameter('is_synchronized', $isSynchronized);
        }

        if (null !== $uuidSignalement) {
            $qb->andWhere('s.uuid LIKE :uuid_signalement')
                ->setParameter('uuid_signalement', $uuidSignalement);
        }

        if (null !== $territory) {
            $qb->andWhere('address.territory = :territory')->setParameter('territory', $territory);
        }

        $esaboraConditions = [];
        foreach (Partner::SANTE_HABITAT_URL_PATTERNS as $index => $pattern) {
            $paramName = 'esabora_url_'.$index;
            $esaboraConditions[] = "p.esaboraUrl LIKE :$paramName";
            $qb->setParameter($paramName, '%'.$pattern.'%');
        }
        $esaboraCondition = $qb->expr()->orX(...$esaboraConditions);

        if (EsaboraSISHService::SERVICE_TYPE === $serviceType) {
            $qb->andWhere($esaboraCondition);
        } else {
            $qb->andWhere($qb->expr()->not($esaboraCondition));
        }

        if (null !== $affectationStatus) {
            $qb
                ->andWhere('a.statut = :status')
                ->setParameter('status', $affectationStatus);
        }

        if (null !== $nbDaysBeforeDesync) {
            $qb
                ->andWhere('DATE_DIFF(CURRENT_DATE(), a.answeredAt) >= :nb_days_before_desync')
                ->setParameter('nb_days_before_desync', $nbDaysBeforeDesync);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<int, Affectation>
     */
    public function findAcceptedAffectationsFromVisitesPartner(): array
    {
        $qb = $this->createQueryBuilder('a');
        $qb
            ->innerJoin('a.partner', 'p')
            ->innerJoin('a.signalement', 's')
            ->where('a.statut = :statusAffectation')
            ->setParameter('statusAffectation', AffectationStatus::ACCEPTED->value)
            ->andWhere('s.statut = :statusSignalement')
            ->setParameter('statusSignalement', SignalementStatus::ACTIVE->value)
            ->andWhere('p.competence LIKE :qualification')
            ->setParameter('qualification', Qualification::VISITES->name)
            ->andWhere('DATE_DIFF(CURRENT_DATE(),a.answeredAt) = :day_delay')
            ->setParameter('day_delay', self::DELAY_VISITE_AFTER_AFFECTATION);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<int, Affectation>
     */
    public function findAffectationSubscribedToIdoss(
        string $uuidSignalement,
    ): array {
        $qb = $this->createQueryBuilder('a');
        $qb->select('a')
            ->innerJoin('a.partner', 'p')
            ->innerJoin('a.signalement', 's')
            ->where('p.isIdossActive = true')
            ->andWhere('p.idossUrl IS NOT NULL')
            ->andWhere('s.statut NOT IN (:signalement_status_list)')
            ->setParameter('signalement_status_list', SignalementStatus::excludedStatuses())
            ->andWhere('s.uuid LIKE :uuid_signalement')
            ->setParameter('uuid_signalement', $uuidSignalement);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Paginator<Affectation>
     */
    public function findWithoutSubscriptionFilteredPaginated(SearchAffectationWithoutSubscription $searchAffectation, int $maxResult): Paginator
    {
        // Sous-requête pour identifier les affectations avec abonnements
        $subQb = $this->getEntityManager()->createQueryBuilder();
        $subQb->select('DISTINCT a2.id')
            ->from(Affectation::class, 'a2')
            ->innerJoin('a2.partner', 'p2')
            ->innerJoin('p2.userPartners', 'up2')
            ->innerJoin('up2.user', 'u2')
            ->innerJoin('u2.userSignalementSubscriptions', 'uss2')
            ->where('a2.statut = :status')
            ->andWhere('uss2.signalement = a2.signalement');

        $qb = $this->createQueryBuilder('a');
        $qb->select('a', 'p', 's', 'address', 't', 'su')
            ->innerJoin('a.partner', 'p')
            ->innerJoin('a.signalement', 's')
            ->innerJoin('s.address', 'address')
            ->innerJoin('address.territory', 't')
            ->leftJoin('s.signalementUsager', 'su')
            ->where('a.statut = :status')->setParameter('status', AffectationStatus::ACCEPTED)
            ->andWhere($qb->expr()->not($qb->expr()->in('a.id', $subQb->getDQL())));

        if (!empty($searchAffectation->getOrderType())) {
            [$orderField, $orderDirection] = explode('-', $searchAffectation->getOrderType());
            $qb->orderBy($orderField, 'ASC' === $orderDirection ? \SortDirection::Ascending : \SortDirection::Descending);
        } else {
            $qb->orderBy('a.createdAt', \SortDirection::Descending);
        }

        if (null !== $searchAffectation->getTerritory()) {
            $qb->andWhere('address.territory = :territory')->setParameter('territory', $searchAffectation->getTerritory());
        }

        if (null !== $searchAffectation->getSignalementStatus()) {
            $qb->andWhere('s.statut = :signalementStatus')->setParameter('signalementStatus', $searchAffectation->getSignalementStatus());
        }

        $firstResult = ($searchAffectation->getPage() - 1) * $maxResult;
        $qb->setFirstResult($firstResult)->setMaxResults($maxResult);

        return new Paginator($qb->getQuery());
    }

    /**
     * @param array<int, PartnerType> $partnerTypes
     * @param array<int, string>      $actions
     *
     * @return array<int, Affectation>
     */
    public function findAffectationsWithFailedJobEvents(
        string $service,
        array $actions,
        array $partnerTypes = [],
    ): array {
        $subQueryBuilder = $this->getEntityManager()->createQueryBuilder()
            ->select('1')
            ->from(JobEvent::class, 'j2')
            ->where('j2.signalementId = a.signalement')
            ->andWhere('j2.partnerId = a.partner')
            ->andWhere('j2.codeStatus = 200')
            ->andWhere('j2.service LIKE :service')
            ->andWhere('j2.action IN (:action)');

        if (!empty($partnerTypes)) {
            $subQueryBuilder->andWhere('j2.partnerType IN (:partnerTypes)');
        }

        $queryBuilder = $this->createQueryBuilder('a');
        $queryBuilder
            ->innerJoin(
                JobEvent::class,
                'j',
                'ON',
                'a.signalement = j.signalementId AND a.partner = j.partnerId'
            )
            ->innerJoin(
                Partner::class,
                'p',
                'ON',
                'j.partnerId = p.id'
            )
            ->andWhere('j.codeStatus > 399')
            ->andWhere('j.service LIKE :service')
            ->andWhere('j.action IN (:action)')
            ->andWhere(
                $queryBuilder->expr()->not(
                    $queryBuilder->expr()->exists($subQueryBuilder->getDQL())
                )
            )
            ->setParameter('service', $service)
            ->setParameter('action', $actions)
        ;

        if (InterfacageType::ESABORA->value === $service) {
            $queryBuilder
                ->andWhere('a.statut LIKE :statut')
                ->setParameter('statut', AffectationStatus::WAIT)
                ->andWhere('p.isEsaboraActive = true')
                ->andWhere('j.response IS NULL OR j.response NOT LIKE :duplicateKey')
                ->setParameter('duplicateKey', '%'.AbstractDossierSISHHandler::ERROR_SQL_DUPLICATE_KEY.'%')
            ;
        } elseif (InterfacageType::IDOSS->value === $service) {
            //  Idoss - Seuls les dossiers acceptés dont la connexion est active sont concernés.
            $queryBuilder
                ->andWhere('a.statut LIKE :statut')
                ->setParameter('statut', AffectationStatus::ACCEPTED)
                ->andWhere('p.isIdossActive = true');
        }

        if (!empty($partnerTypes)) {
            $queryBuilder
                ->andWhere('j.partnerType IN (:partnerTypes)')
                ->setParameter('partnerTypes', $partnerTypes);
        }

        return $queryBuilder->getQuery()->getResult();
    }
}
