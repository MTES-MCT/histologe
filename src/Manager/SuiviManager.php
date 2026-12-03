<?php

namespace App\Manager;

use App\Dto\Request\Signalement\InviteTiersRequest;
use App\Entity\Enum\DocumentType;
use App\Entity\Enum\MotifCloture;
use App\Entity\Enum\MotifRefus;
use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Enum\SuiviDelayedType;
use App\Entity\Enum\TravauxMiseEnConformite;
use App\Entity\File;
use App\Entity\Intervention;
use App\Entity\Partner;
use App\Entity\Signalement;
use App\Entity\SignalementProcedure;
use App\Entity\Suivi;
use App\Entity\SuiviDelayed;
use App\Entity\SuiviFile;
use App\Entity\User;
use App\Event\SuiviCreatedEvent;
use App\Repository\Query\RelanceAuto\RelanceSuiviQuery;
use App\Repository\SignalementRelanceStateRepository;
use App\Service\Signalement\Suivi\SuiviDescriptionHelper;
use App\Service\Signalement\Suivi\SuiviDescriptionVariant;
use App\Service\Signalement\Suivi\SuiviHelper;
use App\Utils\DateHelper;
use App\Utils\DictionaryProvider;
use App\Utils\Sanitizer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class SuiviManager
{
    private const string DATE_FORMAT = 'd/m/Y';

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
        #[Autowire(service: 'html_sanitizer.sanitizer.app.message_sanitizer')]
        private readonly HtmlSanitizerInterface $htmlSanitizer,
        private readonly UserSignalementSubscriptionManager $userSignalementSubscriptionManager,
        private readonly UserManager $userManager,
        #[Autowire(env: 'EDITION_SUIVI_ENABLE')]
        private readonly bool $editionSuiviEnable,
        private readonly ClockInterface $clock,
        private readonly DictionaryProvider $dictionaryProvider,
        private readonly SuiviDescriptionHelper $suiviDescriptionHelper,
        private readonly RelanceStateRecalculator $relanceStateRecalculator,
        private readonly SignalementRelanceStateRepository $signalementRelanceStateRepository,
        private readonly RelanceSuiviQuery $relanceSuiviQuery,
    ) {
    }

    /**
     * @param iterable<File> $files
     */
    public function createSuivi(
        Signalement $signalement,
        string $description,
        SuiviCategory $category,
        ?Partner $partner = null,
        ?User $user = null,
        bool $isVisibleForUsager = false,
        bool $isVisibleForBailleur = false,
        ?\DateTimeImmutable $createdAt = null,
        bool $sendMail = true,
        iterable $files = [],
        bool $createSubscription = true,
        bool &$subscriptionCreated = false,
        bool $recalculateRelanceState = true,
    ): Suivi {
        // ticket #5252 Bloquer les emails aux usagers quand logement vacant
        if ($signalement->getIsLogementVacant() && $isVisibleForUsager) {
            $isVisibleForUsager = false;
        }
        $suivi = (new Suivi())
            ->setCreatedBy($user)
            ->setPartner($partner)
            ->setSignalement($signalement)
            ->setDescription($this->htmlSanitizer->sanitize($description))
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory($category))
            ->setIsVisibleForUsager($isVisibleForUsager)
            ->setIsVisibleForBailleur($isVisibleForBailleur)
            ->setSendMail($sendMail)
            ->setCategory($category);
        if (!empty($createdAt)) {
            $suivi->setCreatedAt($createdAt);
        } else {
            $suivi->setCreatedAt($this->clock->now());
        }
        if (SuiviCategory::MESSAGE_PARTNER === $suivi->getCategory() && $this->editionSuiviEnable) {
            $suivi->setWaitingNotification(true);
        }
        foreach ($files as $file) {
            $suiviFile = (new SuiviFile())->setFile($file)->setSuivi($suivi)->setTitle($file->getTitle());
            $this->entityManager->persist($suiviFile);
            $suivi->addSuiviFile($suiviFile);
        }
        // abonnement au signalement si le suivi est crée par un agent non abonné
        if ($createSubscription && $this->userSignalementSubscriptionManager->doesUserNeedSubscription($user, $suivi->getCategory(), $signalement)) {
            $this->userSignalementSubscriptionManager->createOrGet(
                userToSubscribe: $user,
                signalement: $signalement,
                createdBy: $user,
                subscriptionCreated: $subscriptionCreated
            );
        }
        // dénormalisation des champs vers le signalement
        $signalement->setLastSuiviAt($suivi->getCreatedAt());
        $signalement->setLastSuiviBy(SuiviHelper::getLastLabelFromSuivi($suivi));
        $signalement->setLastSuiviIsVisibleForUsager($suivi->getIsVisibleForUsager());

        $this->entityManager->persist($suivi);
        $this->eventDispatcher->dispatch(new SuiviCreatedEvent($suivi), SuiviCreatedEvent::NAME);

        if ($recalculateRelanceState && $this->shouldRecalculateRelanceState($suivi)) {
            $this->relanceStateRecalculator->recalculate($signalement, [$suivi]);
        }

        return $suivi;
    }

    public function shouldRecalculateRelanceState(Suivi $suivi): bool
    {
        $signalement = $suivi->getSignalement();

        return null !== $signalement->getId()
            && false === $signalement->getIsImported()
            && SignalementStatus::ACTIVE === $signalement->getStatut()
            && ($suivi->getIsVisibleForUsager() || SuiviCategory::ASK_FEEDBACK_SENT === $suivi->getCategory());
    }

    public function recalculateRelanceStateAfterActivationIfNeeded(Signalement $signalement, ?Suivi $activationSuivi = null): void
    {
        $signalementId = $signalement->getId();
        if (null === $signalementId || false !== $signalement->getIsImported() || SignalementStatus::ACTIVE !== $signalement->getStatut()) {
            return;
        }

        if (null !== $activationSuivi && $activationSuivi->getSignalement() === $signalement && $this->shouldRecalculateRelanceState($activationSuivi)) {
            return;
        }

        if (null === $this->signalementRelanceStateRepository->findOneBy(['signalement' => $signalement, 'relanceContext' => RelanceContext::FEEDBACK_USAGER])
            && !$this->relanceSuiviQuery->hasRelevantSuivis($signalementId)) {
            return;
        }

        $this->relanceStateRecalculator->recalculate($signalement);
    }

    public function addInviteSuiviFromBo(
        Signalement $signalement,
        InviteTiersRequest $inviteTiersRequest,
    ): bool {
        $subscriptionCreated = false;
        /** @var User $user */
        $user = $this->security->getUser();
        $category = SuiviCategory::SIGNALEMENT_EDITED_BO;
        $description = $this->suiviDescriptionHelper->buildDescriptionForCreation(
            $category,
            [
                'nom' => $inviteTiersRequest->getNom(),
                'prenom' => $inviteTiersRequest->getPrenom(),
                'email' => $inviteTiersRequest->getMail(),
                'telephone' => $inviteTiersRequest->getTelephone(),
            ],
            SuiviDescriptionVariant::INVITATION_TIERS,
        );

        $this->createSuivi(
            signalement: $signalement,
            description: $description,
            category: $category,
            partner: $user->getPartnerInTerritoryOrFirstOne($signalement->getAddress()->getTerritory()),
            user: $user,
            isVisibleForUsager: true,
            subscriptionCreated: $subscriptionCreated
        );

        return $subscriptionCreated;
    }

    public function addAccepteInvitationSuivi(Signalement $signalement): void
    {
        $this->createSuivi(
            signalement: $signalement,
            description: $this->buildTiersInvitationDescription($signalement, SuiviDescriptionVariant::INVITATION_TIERS_ACCEPTEE),
            category: SuiviCategory::SIGNALEMENT_EDITED_FO,
            user: $this->userManager->getSystemUser(),
            isVisibleForUsager: true,
        );
    }

    public function addRefuseInvitationSuivi(Signalement $signalement): void
    {
        $this->createSuivi(
            signalement: $signalement,
            description: $this->buildTiersInvitationDescription($signalement, SuiviDescriptionVariant::INVITATION_TIERS_REFUSEE),
            category: SuiviCategory::SIGNALEMENT_EDITED_FO,
            user: $this->userManager->getSystemUser(),
            isVisibleForUsager: true,
        );
    }

    private function buildTiersInvitationDescription(Signalement $signalement, SuiviDescriptionVariant $variant): string
    {
        return $this->suiviDescriptionHelper->buildDescriptionForCreation(
            SuiviCategory::SIGNALEMENT_EDITED_FO,
            [
                'nom' => $signalement->getNomDeclarant(),
                'prenom' => $signalement->getPrenomDeclarant(),
                'email' => $signalement->getMailDeclarant(),
                'telephone' => $signalement->getTelDeclarantDecoded(),
            ],
            $variant,
        );
    }

    /**
     * @param array<int, File> $files
     */
    public function createInstanceForFilesSignalement(
        User $user,
        Signalement $signalement,
        array $files,
        ?Partner $partner = null,
        bool &$subscriptionCreated = false,
    ): Suivi {
        $nbDocs = count($files);
        /** @var ?DocumentType $documentType */
        $documentType = null;

        /** @var ?Intervention $intervention */
        $intervention = null;
        /** @var File $file */
        foreach ($files as $file) {
            $documentType = $file->getDocumentType();
            $intervention = $file->getIntervention();
        }
        $isVisibleForUsager = false;
        $context = null;

        if (
            \array_key_exists($documentType?->value, DocumentType::getOrderedProcedureList())
            && null === $intervention
        ) {
            $context = 'procedure';
        }

        if (\array_key_exists($documentType?->value, DocumentType::getOrderedSituationList())) {
            $isVisibleForUsager = true;
            $context = 'situation';
        }

        if (DocumentType::PROCEDURE_RAPPORT_DE_VISITE === $documentType && null !== $intervention) {
            $isVisibleForUsager = true;
            $partner = $user->getPartnerInTerritoryOrFirstOneOrNull($signalement->getAddress()->getTerritory());
            $context = 'rapport_visite';
        }

        if (DocumentType::PHOTO_VISITE === $documentType && null !== $intervention) {
            $isVisibleForUsager = true;
            $partner = $user->getPartnerInTerritoryOrFirstOneOrNull($signalement->getAddress()->getTerritory());
            $context = 'photo_visite';
        }

        $category = SuiviCategory::NEW_DOCUMENT;
        $description = $this->suiviDescriptionHelper->buildDescriptionForCreation($category, [
            'context' => $context,
            'nbDocs' => $nbDocs,
            'partnerName' => $partner?->getNom(),
            'dateVisite' => $intervention?->getScheduledAt()?->format('d/m/Y'),
        ]);

        return $this->createSuivi(
            signalement: $signalement,
            description: $description,
            category: $category,
            partner: $partner,
            user: $user,
            isVisibleForUsager: $isVisibleForUsager,
            isVisibleForBailleur: false,
            files: $files,
            subscriptionCreated: $subscriptionCreated
        );
    }

    /**
     * @param array{
     *     subject: string,
     *     motif_cloture: MotifCloture,
     *     date_depart_occupant?: ?\DateTimeInterface,
     *     motif_suivi: ?string,
     *     travaux_mise_en_conformite?: ?TravauxMiseEnConformite,
     *     procedures?: iterable<SignalementProcedure>,
     * } $params
     */
    public function buildDescriptionClotureSignalement(array $params, SuiviCategory $category = SuiviCategory::SIGNALEMENT_IS_CLOSED): string
    {
        $procedureLabels = [];
        foreach ($params['procedures'] ?? [] as $procedure) {
            $procedureLabels[] = $procedure->getProcedureType()->label();
        }

        return $this->suiviDescriptionHelper->buildDescriptionForCreation($category, [
            'subject' => $params['subject'],
            'motifCloture' => $params['motif_cloture']->label(),
            'dateDepartOccupant' => ($params['date_depart_occupant'] ?? null)?->format('d/m/Y'),
            'travauxMiseEnConformite' => !empty($params['travaux_mise_en_conformite']) ? $params['travaux_mise_en_conformite']->label() : null,
            'procedures' => $procedureLabels,
            'motifSuivi' => Sanitizer::sanitize($params['motif_suivi']),
        ]);
    }

    public function buildDescriptionAnswerAffectation(?string $commentaire, ?MotifRefus $motifRefus): string
    {
        return $this->suiviDescriptionHelper->buildDescriptionForCreation(SuiviCategory::AFFECTATION_IS_REFUSED, [
            'motif' => $motifRefus?->label(),
            'commentaire' => Sanitizer::sanitize($commentaire),
        ]);
    }

    /**
     * @param array<SuiviDelayed> $suivisDelayed
     */
    public function createSuiviFromSuiviDelayedList(array $suivisDelayed): Suivi
    {
        $signalement = $suivisDelayed[0]->getSignalement();
        $user = $suivisDelayed[0]->getUser();
        $category = $suivisDelayed[0]->getSuiviCategory();
        $changesGroupedByType = [];
        $changesCountedByType = [];
        $logementVacant = null;
        $filesToAttach = [];
        foreach ($suivisDelayed as $suiviDelayed) {
            $type = $suiviDelayed->getSuiviDelayedType()->value;
            if ($suiviDelayed->getChanges()) {
                if ($type === SuiviDelayedType::BO_EDIT_OCCUPATION_LOGEMENT->value) {
                    // seul le dernier changement d'occupation compte, l'entrée garde la position du type dans la liste
                    $changesCountedByType[$type] = 1;
                    $logementVacant = (bool) $suiviDelayed->getChanges()['logementVacant'];
                } else {
                    $changesGroupedByType[$type] = array_merge($changesGroupedByType[$type] ?? [], $suiviDelayed->getChanges());
                }
            } elseif (count($suiviDelayed->getFiles())) {
                $filesToAttach = array_merge($filesToAttach, $suiviDelayed->getFiles()->toArray());
            } else {
                if (!isset($changesCountedByType[$type])) {
                    $changesCountedByType[$type] = 1;
                } else {
                    ++$changesCountedByType[$type];
                }
            }
        }

        $groupedChanges = [];
        foreach ($changesGroupedByType as $type => $changes) {
            $groupedChanges[] = [
                'label' => SuiviDelayedType::from($type)->label(),
                'changes' => array_map(fn (mixed $value): ?string => $this->formatValue($value), $changes),
            ];
        }

        $otherChanges = [];
        foreach ($changesCountedByType as $type => $count) {
            $suiviDelayedType = SuiviDelayedType::from($type);
            $otherChanges[] = [
                'type' => $suiviDelayedType->value,
                'label' => $suiviDelayedType->label(),
                'count' => SuiviDelayedType::FO_FILE_DELETED === $suiviDelayedType ? $count : null,
                'logementVacant' => SuiviDelayedType::BO_EDIT_OCCUPATION_LOGEMENT === $suiviDelayedType ? $logementVacant : null,
            ];
        }

        $description = $this->suiviDescriptionHelper->buildDescriptionForCreation($category, [
            'nomComplet' => $user->getNomComplet(true),
            'groupedChanges' => $groupedChanges,
            'otherChanges' => $otherChanges,
            'showOtherChangesTitle' => SuiviCategory::SIGNALEMENT_EDITED_BO !== $category,
        ]);

        $partner = null;
        $isVisibleForUsager = true;
        if (SuiviCategory::SIGNALEMENT_EDITED_BO === $category) {
            $partner = $user->getPartnerInTerritoryOrFirstOneOrNull($signalement->getAddress()->getTerritory());
            $isVisibleForUsager = false;
        }

        return $this->createSuivi(
            signalement: $signalement,
            description: $description,
            category: $category,
            partner: $partner,
            user: $user,
            isVisibleForUsager: $isVisibleForUsager,
            files: $filesToAttach,
            recalculateRelanceState: false,
        );
    }

    /**
     * Valeur lisible (texte brut) d'un champ modifié, ou null si la valeur a été supprimée.
     * La mise en forme (échappement, retours à la ligne) est faite dans suivi/signalement_edited.html.twig.
     */
    private function formatValue(mixed $value): ?string
    {
        // Si c'est un champ de type DateTimeInterface, on formate la date pour que ce soit plus lisible dans le suivi
        if ($value instanceof \DateTimeInterface) {
            return $value->format('d/m/Y');
        }
        $dateFormatted = empty($value) ? false : DateHelper::formatDateString($value, 'Y-m-d', self::DATE_FORMAT);
        if (false !== $dateFormatted) {
            return $dateFormatted;
        }
        if (null === $value || '' === $value) {
            return null;
        }

        return $this->dictionaryProvider->translate($value, 'suivi');
    }
}
