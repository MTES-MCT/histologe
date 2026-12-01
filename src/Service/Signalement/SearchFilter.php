<?php

namespace App\Service\Signalement;

use App\Dto\Request\Signalement\SignalementSearchQuery;
use App\Entity\Affectation;
use App\Entity\Enum\AffectationStatus;
use App\Entity\Enum\CreationSource;
use App\Entity\Enum\PartnerType;
use App\Entity\Enum\ProfileOccupant;
use App\Entity\Enum\Qualification;
use App\Entity\Enum\QualificationStatus;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\VisiteStatus;
use App\Entity\Intervention;
use App\Entity\Partner;
use App\Entity\User;
use App\Repository\AffectationRepository;
use App\Repository\BailleurRepository;
use App\Repository\Query\Commune\CommuneEpciQuery;
use App\Repository\Query\Dashboard\DossiersActiviteRecenteQuery;
use App\Repository\Query\Dashboard\DossiersSuivisUsagerQuery;
use App\Repository\Query\Signalement\SignalementQualificationQuery;
use App\Service\InjonctionBailleur\InjonctionBailleurService;
use App\Utils\Address\AddressParser;
use App\Utils\Address\CommuneHelper;
use App\Utils\Address\ImportCommune;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use function Symfony\Component\String\u;

class SearchFilter
{
    private SignalementSearchQuery $request;

    public function __construct(
        private AffectationRepository $affectationRepository,
        private EntityManagerInterface $entityManager,
        private SignalementQualificationQuery $signalementQualificationQuery,
        private CommuneEpciQuery $communeEpciQuery,
        private BailleurRepository $bailleurRepository,
        private DossiersActiviteRecenteQuery $dossiersActiviteRecenteQuery,
        private DossiersSuivisUsagerQuery $dossiersSuivisUsagerQuery,
        private TagAwareCacheInterface $cache,
        private ParameterBagInterface $parameterBag,
    ) {
    }

    public function setRequest(SignalementSearchQuery $request): static
    {
        $this->request = $request;

        return $this;
    }

    /**
     * @return array<mixed>
     */
    public function buildFilters(User $user): array
    {
        /** @var SignalementSearchQuery $signalementSearchQuery */
        $signalementSearchQuery = $this->request;
        $filters = $signalementSearchQuery->getFilters();

        if (isset($filters['territories'])) {
            $authorizedTerritories = $user->getPartnersTerritories();
            foreach ($filters['territories'] as $key => $requestedTerritoryId) {
                if (!$user->isSuperAdmin() && !isset($authorizedTerritories[$requestedTerritoryId])) {
                    unset($filters['territories'][$key]);
                }
            }
        }

        if (isset($filters['bailleurSocial'])) {
            $filters['bailleurSocial'] = $this->bailleurRepository->findOneBy(['id' => $filters['bailleurSocial']]);
        }

        return $filters;
    }

    /**
     * @param array<mixed> $filters
     *
     * @throws Exception
     * @throws InvalidArgumentException
     */
    public function applyFilters(QueryBuilder $qb, array $filters, User $user): QueryBuilder
    {
        if (!empty($filters['searchterms'])) {
            if (preg_match('/^([0-9]{4})-[0-9]{1,6}$/', mb_trim($filters['searchterms']))) {
                $qb->andWhere('s.reference = :searchterms');
                $qb->setParameter('searchterms', mb_trim($filters['searchterms']));
            } elseif (preg_match('/^'.InjonctionBailleurService::REFERENCE_PREFIX.'[0-9]{4,}$/', mb_strtoupper(mb_trim($filters['searchterms'])))) {
                $qb->andWhere('s.referenceInjonction = :searchterms');
                $qb->setParameter('searchterms', str_replace(InjonctionBailleurService::REFERENCE_PREFIX, '', mb_strtoupper(mb_trim($filters['searchterms']))));
            } elseif (preg_match('/^([0-9]{5})$/', mb_trim($filters['searchterms']))) {
                $qb->andWhere('address.postCode = :searchterms');
                $qb->setParameter('searchterms', mb_trim($filters['searchterms']));
            } else {
                $parsedAddress = AddressParser::parse($filters['searchterms']);
                $houseNumber = $parsedAddress['numberAndSuffix'];
                $street = mb_trim($parsedAddress['street']);

                if ($houseNumber) {
                    $qb->andWhere('LOWER(s.nomOccupant) LIKE :searchterms
                    OR LOWER(s.prenomOccupant) LIKE :searchterms
                    OR LOWER(s.mailOccupant) LIKE :searchterms
                    OR LOWER(s.reference) LIKE :searchterms
                    OR (address.housenumber LIKE :housenumber AND address.street LIKE :street)
                    OR LOWER(address.city) LIKE :searchterms
                    OR LOWER(s.nomProprio) LIKE :searchterms
                    OR LOWER(s.denominationProprio) LIKE :searchterms
                    OR LOWER(s.nomAgence) LIKE :searchterms
                    OR LOWER(s.denominationAgence) LIKE :searchterms
                    OR LOWER(s.nomSyndic) LIKE :searchterms
                    OR LOWER(s.denominationSyndic) LIKE :searchterms
                    OR LOWER(s.nomDeclarant) LIKE :searchterms');
                    $qb->setParameter('housenumber', mb_trim($houseNumber).'%');
                    $qb->setParameter('street', '%'.mb_trim($street).'%');
                } else {
                    $qb->andWhere('LOWER(s.nomOccupant) LIKE :searchterms
                    OR LOWER(s.prenomOccupant) LIKE :searchterms
                    OR LOWER(s.mailOccupant) LIKE :searchterms
                    OR LOWER(s.reference) LIKE :searchterms
                    OR address.street LIKE :street
                    OR LOWER(address.city) LIKE :searchterms
                    OR LOWER(s.nomProprio) LIKE :searchterms
                    OR LOWER(s.denominationProprio) LIKE :searchterms
                    OR LOWER(s.nomAgence) LIKE :searchterms
                    OR LOWER(s.denominationAgence) LIKE :searchterms
                    OR LOWER(s.nomSyndic) LIKE :searchterms
                    OR LOWER(s.denominationSyndic) LIKE :searchterms
                    OR LOWER(s.nomDeclarant) LIKE :searchterms');
                    $qb->setParameter('street', '%'.mb_trim($street).'%');
                }
                $qb->setParameter('searchterms', '%'.mb_trim(strtolower($filters['searchterms'])).'%');
            }
        }
        if (!empty($filters['affectations']) && (bool) empty($filters['partners'])) {
            $qb->andWhere('a.statut IN (:affectations)')
                ->setParameter('affectations', $filters['affectations']);
        }
        if (!empty($filters['partners'])) {
            if ($user->isUserPartner() || $user->isPartnerAdmin()) {
                $filterPartnerIds = array_filter($filters['partners'], static fn ($v) => 'AUCUN' !== $v);
                if (!empty($filterPartnerIds)) {
                    $subqueryOtherPartner = $this->entityManager->createQueryBuilder();
                    $subqueryOtherPartner
                        ->select('1')
                        ->from(Affectation::class, 'af2')
                        ->where('af2.signalement = s')
                        ->andWhere('af2.partner IN (:filterPartners)');

                    $subqueryCurrentPartner = $this->entityManager->createQueryBuilder();
                    $subqueryCurrentPartner
                        ->select('1')
                        ->from(Affectation::class, 'afUser')
                        ->where('afUser.signalement = s')
                        ->andWhere('afUser.partner IN (:userPartners)');

                    $qb->andWhere(
                        $qb->expr()->andX(
                            $qb->expr()->exists($subqueryCurrentPartner->getDQL()),
                            $qb->expr()->exists($subqueryOtherPartner->getDQL())
                        )
                    )
                    ->setParameter('userPartners', $user->getPartners())
                    ->setParameter('filterPartners', $filterPartnerIds);
                }
            } else {
                $qb->leftJoin('s.affectations', 'affectationFiltrePartenaire');
                if (\in_array('AUCUN', $filters['partners'])) {
                    $qb->andWhere('affectationFiltrePartenaire.partner IS NULL');
                } else {
                    $qb->andWhere('affectationFiltrePartenaire.partner IN (:partners)');
                    if (!empty($filters['affectations'])) {
                        $qb->andWhere('affectationFiltrePartenaire.statut IN (:affectations)')
                        ->setParameter('affectations', $filters['affectations']);
                    }
                    $qb->setParameter('partners', $filters['partners']);
                }
            }
        }
        if (!empty($filters['closed_affectation'])) {
            $subQbHasAffectation = $this->entityManager->createQueryBuilder()
                ->select('1')
                ->from(Affectation::class, 'aHasAff')
                ->where('aHasAff.signalement = s');
            $qb->andWhere($qb->expr()->exists($subQbHasAffectation->getDQL()));
            if (\in_array('ALL_OPEN', $filters['closed_affectation'])) {
                // les id de tous les signalements ayant au moins une affectation fermée :
                $subquery = $this->affectationRepository->createQueryBuilder('a')
                    ->select('DISTINCT s.id')
                    ->innerJoin('a.signalement', 's')
                    ->where('a.statut = :statut_affectation_closed')
                    ->setParameter('statut_affectation_closed', AffectationStatus::CLOSED->value);

                // les signalements n'ayant aucune affectation fermée :
                $qb->andWhere('s.id NOT IN (:subquery)')
                    ->setParameter('subquery', $subquery->getQuery()->getSingleColumnResult());
            }
            if (\in_array('ONE_CLOSED', $filters['closed_affectation'])) {
                // les id de tous les signalements ayant au moins une affectation fermée :
                $subqueryClosedAffectation = $this->affectationRepository->createQueryBuilder('a')
                    ->select('DISTINCT IDENTITY(a.signalement)')
                    ->innerJoin('a.signalement', 's')
                    ->innerJoin('s.address', 'address')
                    ->where('a.statut = :statut_affectation_closed')
                    ->andWhere('s.statut NOT IN (:excluded_statuses)')
                    ->setParameter('excluded_statuses', array_merge([SignalementStatus::CLOSED], SignalementStatus::excludedStatuses()))
                    ->setParameter('statut_affectation_closed', AffectationStatus::CLOSED->value);

                if (!empty($filters['territories'])) {
                    $subqueryClosedAffectation->andWhere('address.territory IN (:territories)')
                        ->setParameter('territories', $filters['territories']);
                }

                $qb->andWhere('s.id IN (:subqueryClosedAffectation)')->setParameter(
                    'subqueryClosedAffectation',
                    $subqueryClosedAffectation->getQuery()->getSingleColumnResult()
                );
            }

            if (\in_array('ALL_CLOSED', $filters['closed_affectation'])) {
                // les id de tous les signalements ayant au moins une affectation non fermée :
                $subquery = $this->affectationRepository->createQueryBuilder('a')
                    ->select('DISTINCT s.id')
                    ->leftJoin('a.signalement', 's')
                    ->where('a.statut != :statut_affectation_closed')
                    ->setParameter('statut_affectation_closed', AffectationStatus::CLOSED->value);

                // les signalements n'ayant aucune affectation non fermée ou qui sont fermés
                $qb->andWhere(
                    $qb->expr()->orX(
                        $qb->expr()->notIn('s.id', ':idUnclosedAffectation'),
                        $qb->expr()->eq('s.statut', ':statut')
                    )
                )
                ->setParameter('idUnclosedAffectation', $subquery->getQuery()->getSingleColumnResult())
                ->setParameter('statut', SignalementStatus::ARCHIVED->value);
                // TODO : à vérifier
            }

            if (\in_array('COMMUNE_CLOSED', $filters['closed_affectation'])) {
                $subquery = $this->affectationRepository->createQueryBuilder('a')
                    ->select('DISTINCT s.id')
                    ->leftJoin('a.signalement', 's')
                    ->innerJoin('a.partner', 'p')
                    ->where('a.statut = :statut_affectation_closed')
                    ->andWhere('p.type = :partner_type')
                    ->setParameter('statut_affectation_closed', AffectationStatus::CLOSED->value)
                    ->setParameter('partner_type', PartnerType::COMMUNE_SCHS->value);

                $qb->andWhere(
                    $qb->expr()->in('s.id', ':idClosedCommuneAffectation')
                )
                ->setParameter('idClosedCommuneAffectation', $subquery->getQuery()->getSingleColumnResult());
            }

            if (\in_array('AUCUNE_AFFECTATION_ACCEPTEE', $filters['closed_affectation'])) {
                $subExists = $this->entityManager->createQueryBuilder()
                    ->select('1')
                    ->from(Affectation::class, 'a1')
                    ->where('a1.signalement = s');
                $subNotExists = $this->entityManager->createQueryBuilder()
                    ->select('1')
                    ->from(Affectation::class, 'a2')
                    ->where('a2.signalement = s')
                    ->andWhere('a2.statut IN (:statut_list)');

                $qb->andWhere($qb->expr()->exists($subExists->getDQL()))
                ->andWhere($qb->expr()->not($qb->expr()->exists($subNotExists->getDQL())))
                ->setParameter('statut_list', [AffectationStatus::ACCEPTED->value, AffectationStatus::CLOSED->value]);
            }
        }

        if (!empty($filters['injonction'])) {
            if ('oui' === $filters['injonction']) {
                $qb->andWhere('s.referenceInjonction IS NOT NULL');
            } elseif ('non' === $filters['injonction']) {
                $qb->andWhere('s.referenceInjonction IS NULL');
            }
        }

        if (!empty($filters['usager_abandon_procedure'])) {
            if ($user->isSuperAdmin() || $user->isTerritoryAdmin()) {
                $qb->andWhere('s.isUsagerAbandonProcedure  = :isUsagerAbandonProcedure')
                    ->setParameter('isUsagerAbandonProcedure', $filters['usager_abandon_procedure']);
            }
        }

        if (!empty($filters['tags'])) {
            $qb->leftJoin('s.tags', 't');
            $qb->andWhere('t.id IN (:tag)')
                ->setParameter('tag', $filters['tags'])
                ->andWhere('t.isArchive = 0');
        }
        if (!empty($filters['personalTags'])) {
            $qb->innerJoin('s.personalTags', 'personalTag');
            $qb->andWhere('personalTag.id IN (:personalTags)')
                ->andWhere('personalTag.user = :personalTagsUser')
                ->setParameter('personalTags', $filters['personalTags'])
                ->setParameter('personalTagsUser', $user); // permet de sécuriser que l'on ne filtre pas sur les tags d'un autre utilisateur
        }
        if (!empty($filters['zones'])) {
            $zoneIds = array_map('intval', $filters['zones']);
            // On met en cache les signalements correspondant à la zone pour éviter de refaire la requête pour le compte et pour la liste d'id
            // car cette requête peut être très longue si la zone est complexe
            $zonesSignalements = $this->cache->get(
                'search_filter_zones-'.$user->getId().'-'.implode('-', $zoneIds),
                function (ItemInterface $item) use ($zoneIds) {
                    $item->expiresAfter($this->parameterBag->get('search_filter_cache_expired_after'));

                    $connection = $this->entityManager->getConnection();
                    $params = $zonesParams = [];
                    foreach ($zoneIds as $zoneId) {
                        $zonesParams[] = ':zone_'.$zoneId;
                        $params['zone_'.$zoneId] = $zoneId;
                    }
                    $sql = '
                        SELECT DISTINCT s2.id
                        FROM signalement s2
                        JOIN address address2 ON address2.id = s2.address_id
                        JOIN zone z ON z.id IN ('.implode(',', $zonesParams).')
                        WHERE z.territory_id = address2.territory_id
                        AND (
                            (address2.point IS NOT NULL AND ST_Contains(z.area, address2.point) = 1)
                            OR (ST_Contains(
                                z.area,
                                Point(
                                    JSON_EXTRACT(s2.geoloc, \'$.lng\'),
                                    JSON_EXTRACT(s2.geoloc, \'$.lat\')
                                )
                            ) = 1
                        ))
                    ';
                    $stmt = $connection->prepare($sql);
                    foreach ($params as $key => $value) {
                        $stmt->bindValue($key, $value);
                    }

                    return $stmt->executeQuery()->fetchAllAssociative();
                }
            );

            if (!empty($zonesSignalements)) {
                $qb->andWhere('s.id IN (:zonesSignalements)')
                ->setParameter('zonesSignalements', array_column($zonesSignalements, 'id'));
            } else {
                $qb->andWhere('s.id IS NULL');
            }
        }

        if (!empty($filters['statuses'])) {
            if ($user->isSuperAdmin() || $user->isTerritoryAdmin()) {
                $qb->andWhere('s.statut IN (:statuses)')
                    ->setParameter('statuses', $filters['statuses']);
            } else {
                // @todo: filter more than one status for partner
                $statuses = array_map(static function ($status) {
                    return SignalementStatus::tryFrom($status)?->mapAffectationStatus();
                }, $filters['statuses']);
                $statuses = array_shift($statuses);
                $subQbStatus = $this->entityManager->createQueryBuilder()
                    ->select('DISTINCT IDENTITY(aStatus.signalement)')
                    ->from(Affectation::class, 'aStatus')
                    ->where('aStatus.statut = :status_affectation');
                $qb->andWhere('s.id IN ('.$subQbStatus->getDQL().')')
                    ->setParameter('status_affectation', $statuses);
            }
        }

        if (!empty($filters['cities'])) {
            foreach ($filters['cities'] as $city) {
                if (isset(CommuneHelper::COMMUNES_ARRONDISSEMENTS[$city])) {
                    $filters['cities'] = array_merge($filters['cities'], CommuneHelper::COMMUNES_ARRONDISSEMENTS[$city]);
                }
            }
            $qb->andWhere('address.city IN (:cities) OR address.postCode IN (:cities)')
                ->setParameter('cities', $filters['cities']);
        }

        if (!empty($filters['epcis'])) {
            $qb = $this->addFilterEpci($qb, $filters['epcis']);
        }

        if (!empty($filters['visites'])) {
            $qb->leftJoin('s.interventions', 'intervSearch');
            $queryVisites = '';

            foreach ($filters['visites'] as $visiteFilter) {
                $queryVisites .= ('' !== $queryVisites) ? ' OR ' : '';
                switch ($visiteFilter) {
                    case VisiteStatus::NON_PLANIFIEE->value:
                        $queryVisites .= '(intervSearch.id IS NULL)';
                        break;
                    case VisiteStatus::PLANIFIEE->value:
                        $todayDatetime = new \DateTime();
                        $queryVisites .= '(intervSearch.status = \''.Intervention::STATUS_PLANNED.'\' AND intervSearch.scheduledAt > :interventionScheduledAt)';
                        $qb->setParameter('interventionScheduledAt', $todayDatetime->format('Y-m-d'));
                        break;
                    case VisiteStatus::CONCLUSION_A_RENSEIGNER->value:
                        $todayDatetime = new \DateTime();
                        $queryVisites .= '(intervSearch.status = \''.Intervention::STATUS_PLANNED.'\' AND intervSearch.scheduledAt <= :interventionScheduledAt)';
                        $qb->setParameter('interventionScheduledAt', $todayDatetime->format('Y-m-d'));
                        break;
                    case VisiteStatus::TERMINEE->value:
                        $queryVisites .= '(intervSearch.status = \''.Intervention::STATUS_DONE.'\')';
                        break;
                }
            }

            $qb->andWhere($queryVisites);
        }

        if (!empty($filters['enfantsM6'])) {
            $qb = $this->addFilterEnfantM6($qb, $filters['enfantsM6']);
        }

        if (!empty($filters['avant1949'])) {
            $qb->andWhere('s.isConstructionAvant1949 IN (:avant1949)')
                ->setParameter('avant1949', $filters['avant1949']);
        }

        if (!empty($filters['criteres'])) {
            $qb->leftJoin('s.criteres', 'c');
            $qb->andWhere('c.id IN (:criteres)')
                ->setParameter('criteres', $filters['criteres']);
        }
        if (!empty($filters['housetypes'])) {
            if (\in_array('non_renseigne', $filters['housetypes'])) {
                $qb->andWhere('s.isLogementSocial IS NULL');
            } else {
                $qb->andWhere('s.isLogementSocial IN (:housetypes)')->setParameter('housetypes', $filters['housetypes']);
            }
        }
        if (!empty($filters['allocs'])) {
            if (\in_array('non_renseigne', $filters['allocs'])) {
                $qb->andWhere('s.isAllocataire IS NULL OR s.isAllocataire LIKE \'\' ');
            } else {
                $qb->andWhere('s.isAllocataire IN (:allocs)')->setParameter('allocs', $filters['allocs']);
            }
        }
        if (!empty($filters['declarants'])) {
            $qb->andWhere('s.isNotOccupant IN (:declarants)')
                ->setParameter('declarants', $filters['declarants']);
        }
        if (!empty($filters['proprios'])) {
            $qb->andWhere('s.isProprioAverti IN (:proprios)')
                ->setParameter('proprios', $filters['proprios']);
        }
        if (!empty($filters['territories'])) {
            $qb->andWhere('address.territory IN (:territories)')
                ->setParameter('territories', $filters['territories']);
        }

        if (!empty($filters['nde'])) {
            $subqueryResults = $this->signalementQualificationQuery->findSignalementsByQualification(
                Qualification::NON_DECENCE_ENERGETIQUE,
                $filters['nde']
            );
            $qb->andWhere('s.id IN (:subqueryResults)')
                ->setParameter('subqueryResults', $subqueryResults);
        }

        if (!empty($filters['signalement_ids'])) {
            $qb->andWhere('s.id IN (:signalement_ids)')
                ->setParameter('signalement_ids', $filters['signalement_ids']);
        }

        if (!empty($filters['typeDeclarant'])) {
            $qb
                ->andWhere('s.profileDeclarant LIKE :profile_declarant')
                ->setParameter('profile_declarant', $filters['typeDeclarant']);
        }

        if (!empty($filters['situation'])) {
            $qb = $this->addFilterSituation($qb, $filters['situation']);
        }

        if (!empty($filters['occupationLogement'])) {
            $qb = $this->addFilterOccupationLogement($qb, $filters['occupationLogement']);
        }

        if (!empty($filters['procedure'])) {
            $qb = $this->addFilterProcedure($qb, $filters['procedure']);
        }

        if (!empty($filters['procedureConstatee'])) {
            $qb->leftJoin('s.interventions', 'interventionsProcedure');
            $qb->andWhere('interventionsProcedure.concludeProcedure LIKE :procedure')
                ->setParameter('procedure', '%'.$filters['procedureConstatee'].'%');
        }

        if (!empty($filters['typeDernierSuivi'])) {
            $qb = $this->addFilterTypeDernierSuivi($qb, $filters['typeDernierSuivi']);
        }

        if (!empty($filters['dates'])) {
            $qb = $this->addFilterDate($qb, 's.createdAt', $filters['dates']);
        }

        if (!empty($filters['datesDernierSuivi'])) {
            $qb = $this->addFilterDate($qb, 's.lastSuiviAt', $filters['datesDernierSuivi']);
        }

        if (!empty($filters['statusAffectation'])) {
            $qb = $this->addFilterStatusAffectation($qb, $filters['statusAffectation']);
        }

        if (empty($filters['isImported'])) {
            $qb->andWhere('s.isImported = false');
        }

        if (!empty($filters['motifCloture'])) {
            $qb
                ->andWhere('s.motifCloture LIKE :motif_cloture')
                ->setParameter('motif_cloture', $filters['motifCloture']);
        }

        if (!empty($filters['showMySignalementsOnly'])) {
            $qb->leftJoin('s.userSignalementSubscriptions', 'ust');
            $qb->andWhere('ust.user = :currentUser')
                ->setParameter('currentUser', $user);
        }

        if (!empty($filters['createdFrom'])) {
            if (CreationSource::CREATED_FROM_FORMULAIRE_USAGER === $filters['createdFrom']) {
                $qb->andWhere('s.creationSource IN (:creationSourcesFormUsager)')
                    ->setParameter('creationSourcesFormUsager', CreationSource::getFormUsagerValues());
            } elseif (CreationSource::CREATED_FROM_FORMULAIRE_PRO === $filters['createdFrom']) {
                $qb->andWhere('s.creationSource IN (:creationSourcesFormPro)')
                    ->setParameter('creationSourcesFormPro', CreationSource::getFormProValues());
            } elseif (CreationSource::CREATED_FROM_FORMULAIRE_PRO_BO_API === $filters['createdFrom']) {
                $qb->andWhere('s.creationSource IN (:creationSourcesFormPro)')
                    ->setParameter('creationSourcesFormPro', CreationSource::getFormProBOAPIValues());
            } else {
                $creationSource = CreationSource::tryFrom($filters['createdFrom']);
                if (null !== $creationSource) {
                    $qb->andWhere('s.creationSource = :creationSource')
                        ->setParameter('creationSource', $creationSource->value);
                }
            }
        }

        if (!empty($filters['isNouveauMessage'])) {
            $signalementIds = $this->dossiersSuivisUsagerQuery->getSignalementsIdWithSuivisUsagersWithoutAskFeedbackBefore($user, null);
            $qb->andWhere('s.id IN (:signalement_ids)')
                ->setParameter('signalement_ids', $signalementIds);
        }

        if (!empty($filters['isMessagePostCloture'])) {
            $signalementIds = $this->dossiersSuivisUsagerQuery->getSignalementsIdWithSuivisPostCloture($user, null);
            $qb->andWhere('s.id IN (:signalement_ids)')
                ->setParameter('signalement_ids', $signalementIds);
        }

        if (!empty($filters['isMessageWithoutResponse'])) {
            $signalementIds = $this->dossiersSuivisUsagerQuery->getSignalementsIdWithSuivisUsagerOrPoursuiteWithAskFeedbackBefore($user, null);
            $qb->andWhere('s.id IN (:signalement_ids)')
                ->setParameter('signalement_ids', $signalementIds);
        }

        if (!empty($filters['isActiviteRecente'])) {
            $signalementIds = $this->dossiersActiviteRecenteQuery->findIdsLastSignalementsWithOtherUserSuivi($user, null);
            $qb->andWhere('s.id IN (:signalement_ids)')
                ->setParameter('signalement_ids', $signalementIds);
        }

        return $qb;
    }

    private function addFilterSituation(QueryBuilder $qb, string $situation): QueryBuilder
    {
        switch ($situation) {
            case 'attente_relogement':
                $qb->andWhere('s.isRelogement = :is_relogement')->setParameter('is_relogement', true);
                break;
            case 'bail_en_cours':
                $qb->andWhere('s.isBailEnCours = :is_bail_en_cours')->setParameter('is_bail_en_cours', true);
                break;
            case 'preavis_de_depart':
                $qb->andWhere('s.isPreavisDepart = :is_preavis_depart')->setParameter('is_preavis_depart', true);
                break;
        }

        return $qb;
    }

    private function addFilterOccupationLogement(QueryBuilder $qb, string $occupationLogement): QueryBuilder
    {
        $whereFilterLogementVacant = 's.isLogementVacant = :is_logement_vacant';
        switch ($occupationLogement) {
            case 'logement_vacant':
                $qb->andWhere($whereFilterLogementVacant)->setParameter('is_logement_vacant', true);
                break;
            case 'logement_occupe':
                $qb->andWhere($whereFilterLogementVacant)->setParameter('is_logement_vacant', false);
                break;
            case 'non_renseigne':
                $qb->andWhere('s.isLogementVacant IS NULL');
                break;
            case 'logement_occupe_bailleur_occupant':
                $qb->andWhere('s.isLogementVacant = :is_logement_vacant')->setParameter('is_logement_vacant', false);
                $qb->andWhere('s.profileOccupant = :profile_occupant')->setParameter('profile_occupant', ProfileOccupant::BAILLEUR_OCCUPANT);
                break;
            case 'logement_occupe_locataire':
                $qb->andWhere('s.isLogementVacant = :is_logement_vacant')->setParameter('is_logement_vacant', false);
                $qb->andWhere('s.profileOccupant = :profile_occupant')->setParameter('profile_occupant', ProfileOccupant::LOCATAIRE);
                break;
            default:
                return $qb;
        }

        return $qb;
    }

    private function addFilterProcedure(QueryBuilder $qb, string $procedure): QueryBuilder
    {
        $qualification = Qualification::tryFrom($procedure);
        if (Qualification::NON_DECENCE_ENERGETIQUE === $qualification) {
            $subqueryResults = $this->signalementQualificationQuery->findSignalementsByQualification(
                $qualification,
                [QualificationStatus::NDE_AVEREE, QualificationStatus::NDE_CHECK],
                false
            );
        } else {
            $subqueryResults = $this->signalementQualificationQuery->findSignalementsByQualification(
                $qualification,
                null,
                false
            );
        }

        $qb
            ->andWhere('s.id IN (:subqueryResults)')
            ->setParameter('subqueryResults', $subqueryResults);

        return $qb;
    }

    private function addFilterTypeDernierSuivi(QueryBuilder $qb, string $typeDernierSuivi): QueryBuilder
    {
        if ('automatique' === $typeDernierSuivi) {
            $values = [Partner::DEFAULT_PARTNER, 'MESSAGE AUTOMATIQUE'];
            $qb
                ->andWhere('s.lastSuiviBy IN (:typeDernierSuivi)')
                ->setParameter('typeDernierSuivi', $values);
        } elseif ('usager' === $typeDernierSuivi) {
            $values = ['DECLARANT', 'OCCUPANT', 'Aucun'];
            $qb
                ->andWhere('s.lastSuiviBy IN (:typeDernierSuivi)')
                ->setParameter('typeDernierSuivi', $values);
        } else {
            $values = ['DECLARANT', 'OCCUPANT', 'Aucun', Partner::DEFAULT_PARTNER, 'MESSAGE AUTOMATIQUE'];
            $qb
                ->andWhere('s.lastSuiviBy NOT IN (:typeDernierSuivi)')
                ->setParameter('typeDernierSuivi', $values);
        }

        return $qb;
    }

    private function addFilterStatusAffectation(QueryBuilder $qb, string $statusAffectation): QueryBuilder
    {
        if (!\in_array($statusAffectation, ['accepte', 'en_attente', 'refuse'], true)) {
            return $qb;
        }

        $status = AffectationStatus::mapFilterStatus($statusAffectation);
        // Besoin de récupérer toutes les jointures en cours
        $joins = $qb->getDQLPart('join');
        $hasAffectationFiltrePartenaireJoin = false;
        if (!empty($joins['s'])) {
            foreach ($joins['s'] as $join) {
                /** @var Join $join */
                if ('affectationFiltrePartenaire' === $join->getAlias()) {
                    $hasAffectationFiltrePartenaireJoin = true;
                    break;
                }
            }
        }
        if ($hasAffectationFiltrePartenaireJoin) {
            // Si la jointure "affectationFiltrePartenaire" existe, on filtre le statut
            // uniquement sur l’affectation du partenaire sélectionné.
            $qb
                ->andWhere('affectationFiltrePartenaire.statut = :status_affectation')
                ->setParameter('status_affectation', $status);
        } else {
            // Sinon, on filtre via une sous-requête sur les affectations.
            $subQbStatus = $this->entityManager->createQueryBuilder()
                ->select('DISTINCT IDENTITY(aStatus.signalement)')
                ->from(Affectation::class, 'aStatus')
                ->where('aStatus.statut = :status_affectation');
            $qb
                ->andWhere('s.id IN ('.$subQbStatus->getDQL().')')
                ->setParameter('status_affectation', $status);
        }

        return $qb;
    }

    /**
     * @param array<string> $epcis
     */
    private function addFilterEpci(QueryBuilder $qb, array $epcis): QueryBuilder
    {
        $communes = $this->communeEpciQuery->findCommunesByEpcis($epcis);
        $orX = $qb->expr()->orX();
        foreach ($communes as $key => $commune) {
            $orX->add($qb->expr()->andX(
                $qb->expr()->eq('address.postCode', ':codePostal_'.$key),
                $qb->expr()->eq('address.city', ':commune_'.$key)
            ));

            $qb
                ->setParameter('codePostal_'.$key, $commune['codePostal'])
                ->setParameter(
                    'commune_'.$key,
                    ImportCommune::sanitizeCommuneWithArrondissement($commune['nom'])
                );
        }

        $qb->andWhere($orX);

        return $qb;
    }

    /**
     * @param array<string> $dates
     */
    private function addFilterDate(QueryBuilder $qb, string $columnDbField, array $dates): QueryBuilder
    {
        if (!empty($dates['on'])) {
            $paramName = 'date_in_'.u($columnDbField)->snake();
            $qb->andWhere($columnDbField.' >= :'.$paramName)->setParameter($paramName, $dates['on']);
        }

        if (!empty($dates['off'])) {
            $endDate = new \DateTime($dates['off']);
            $endDate->add(new \DateInterval('P1D'));
            $paramName = 'date_off_'.u($columnDbField)->snake();
            $qb->andWhere($columnDbField.' <= :'.$paramName)->setParameter($paramName, $endDate->format('Y-m-d'));
        }

        return $qb;
    }

    /**
     * @param array<string> $enfantM6
     */
    private function addFilterEnfantM6(QueryBuilder $qb, array $enfantM6): QueryBuilder
    {
        if (\in_array('non_renseigne', $enfantM6)) {
            $qb->andWhere(
                $qb->expr()->andX(
                    $qb->expr()->orX(
                        $qb->expr()->isNull('s.nbEnfantsM6'),
                        $qb->expr()->like('s.nbEnfantsM6', $qb->expr()->literal(''))
                    ),
                    $qb->expr()->orX(
                        $qb->expr()->isNull(
                            'JSON_EXTRACT(s.typeCompositionLogement, \'$.composition_logement_enfants\')'
                        ),
                        $qb->expr()->like(
                            'JSON_EXTRACT(s.typeCompositionLogement, \'$.composition_logement_enfants\')',
                            $qb->expr()->literal('')
                        )
                    )
                )
            );
        } elseif (\in_array(0, $enfantM6)) {
            $qb->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq('s.nbEnfantsM6', 0),
                    $qb->expr()->eq(
                        'JSON_EXTRACT(s.typeCompositionLogement,
                            \'$.composition_logement_enfants\')',
                        ':non'
                    )
                )
            );
            $qb->setParameter('non', 'non');
        } elseif (\in_array(1, $enfantM6)) {
            $qb->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->gt('s.nbEnfantsM6', 0),
                    $qb->expr()->eq(
                        'JSON_EXTRACT(s.typeCompositionLogement,
                            \'$.composition_logement_enfants\')',
                        ':oui'
                    )
                )
            );
            $qb->setParameter('oui', 'oui');
        }

        return $qb;
    }
}
