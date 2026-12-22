<?php

namespace App\Entity;

use App\Entity\Behaviour\EntityHistoryInterface;
use App\Entity\Enum\HistoryEntryEvent;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Model\SuiviMetaData;
use App\Repository\SuiviRepository;
use App\Service\Signalement\Suivi\SuiviRecipient;
use App\Service\Signalement\Suivi\SuiviTransformerService;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SuiviRepository::class)]
#[ORM\Index(columns: ['type'], name: 'idx_suivi_type')]
#[ORM\Index(columns: ['created_at'], name: 'idx_suivi_created_at')]
#[ORM\Index(columns: ['signalement_id', 'type', 'created_at'], name: 'idx_suivi_signalement_type_created_at')]
#[ORM\Index(columns: ['category', 'signalement_id', 'created_at'], name: 'idx_suivi_category_signalement_created_at')]
#[ORM\Index(columns: ['is_visible_for_usager', 'signalement_id', 'created_at'], name: 'idx_suivi_is_visible_for_usager_signalement_created_at')]
#[ORM\Index(columns: ['signalement_id', 'created_at'], name: 'idx_suivi_signalement_created_at')]
#[ORM\Index(columns: ['category'], name: 'idx_suivi_category')]
#[ORM\Index(columns: ['signalement_id', 'category', 'created_at'], name: 'idx_suivi_signalement_category_created_at')]
#[ORM\Index(columns: ['signalement_id', 'is_visible_for_usager', 'created_at', 'category'], name: 'idx_suivi_signalement_is_visible_for_usager_created_at_category')]
#[ORM\Index(columns: ['is_visible_for_usager', 'signalement_id', 'created_at', 'type'], name: 'idx_suivi_is_visible_for_usager_signalement_created_at_type')]
#[ORM\Index(columns: ['signalement_id', 'category', 'created_at', 'is_visible_for_usager', 'created_by_id'], name: 'idx_suivi_signid_cat_createdat_is_visible_for_usager_createdby')]
#[ORM\Index(columns: ['waiting_notification'], name: 'idx_suivi_waiting_notification')]
class Suivi implements EntityHistoryInterface
{
    public const int TYPE_AUTO = 1;
    public const int TYPE_USAGER = 2;
    public const int TYPE_PARTNER = 3;
    public const int TYPE_TECHNICAL = 4;
    public const int TYPE_USAGER_POST_CLOTURE = 5;

    public const string CREATED_BY_USER_CATEGORY_ADMIN = 'admin';
    public const string CREATED_BY_USER_CATEGORY_AGENT = 'agent';
    public const string CREATED_BY_USER_CATEGORY_OCCUPANT = 'occupant';
    public const string CREATED_BY_USER_CATEGORY_DECLARANT = 'declarant';
    public const string CREATED_BY_USER_CATEGORY_USAGER = 'usager';
    public const string CREATED_BY_USER_CATEGORY_BAILLEUR = 'bailleur';
    public const string CREATED_BY_USER_CATEGORY_AUTO = 'auto';
    public const string CREATED_BY_USER_CATEGORY_API = 'api';

    public const int DEFAULT_PERIOD_INACTIVITY = 30;
    public const int DEFAULT_PERIOD_RELANCE = 45;
    public const int DEFAULT_PERIOD_BOUCLE = 90;
    public const int NB_ASK_FEEDBACK_LOOP_THRESHOLD = 3;

    public const string DESCRIPTION_DELETED = 'Ce suivi a été supprimé par un administrateur le ';

    private ?SuiviTransformerService $suiviTransformerService = null;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'suivis')]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $createdBy = null;

    #[ORM\Column(type: 'text')]
    private string $description;

    #[ORM\Column(type: 'boolean')]
    private bool $isVisibleForUsager;

    #[ORM\Column(type: 'boolean')]
    private bool $isVisibleForBailleur;

    #[ORM\Column(type: 'integer')]
    private int $type;

    #[ORM\ManyToOne(targetEntity: Signalement::class, inversedBy: 'suivis')]
    #[ORM\JoinColumn(nullable: false)]
    private Signalement $signalement;

    private bool $sendMail = true;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $deletedBy = null;

    #[ORM\Column(type: 'suivi_meta_data', nullable: true)]
    private ?SuiviMetaData $metaData = null;

    #[ORM\Column]
    private bool $isSanitized;

    #[ORM\Column(
        type: 'string',
        enumType: SuiviCategory::class,
        options: ['comment' => 'Value possible enum SuiviCategory']
    )]
    private SuiviCategory $category;

    private ?bool $seenByUsager = null;

    /**
     * @var Collection<int, SuiviFile>
     */
    #[ORM\OneToMany(mappedBy: 'suivi', targetEntity: SuiviFile::class, orphanRemoval: true)]
    private Collection $suiviFiles;

    #[ORM\ManyToOne]
    private ?Partner $partner = null;

    #[ORM\Column]
    private bool $waitingNotification;

    /**
     * @var Collection<int, SuiviView>
     */
    #[ORM\OneToMany(targetEntity: SuiviView::class, mappedBy: 'suivi', orphanRemoval: true)]
    private Collection $suiviViews;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->isVisibleForUsager = false;
        $this->isVisibleForBailleur = false;
        $this->isSanitized = true;
        $this->suiviFiles = new ArrayCollection();
        $this->waitingNotification = false;
        $this->suiviViews = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->createdAt->format('d/m/y H:i').' '.$this->getCategory()->value;
    }

    public function setSuiviTransformerService(?SuiviTransformerService $suiviTransformerService): void
    {
        $this->suiviTransformerService = $suiviTransformerService;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): self
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): self
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function isCreatedByOccupant(): bool
    {
        if ($this->getCreatedBy()
            && in_array($this->getCategory(), SuiviCategory::categoriesSubmittedByUsager())
            && $this->getCreatedBy() === $this->getSignalement()->getSignalementUsager()?->getOccupant()
        ) {
            return true;
        }

        return false;
    }

    public function isCreatedByDeclarant(): bool
    {
        if ($this->getCreatedBy()
            && in_array($this->getCategory(), SuiviCategory::categoriesSubmittedByUsager())
            && $this->getCreatedBy() === $this->getSignalement()->getSignalementUsager()?->getDeclarant()
        ) {
            return true;
        }

        return false;
    }

    public function getCreatedByNomComplet(bool $firstNameFirst = false): ?string
    {
        if ($metaDataValue = $this->getMetaData()?->getCreatedByNomComplet()) {
            return $metaDataValue;
        }

        if ($this->isCreatedByOccupant()) {
            return $this->getSignalement()->getNomOccupantComplet($firstNameFirst);
        } elseif ($this->isCreatedByDeclarant()) {
            return $this->getSignalement()->getNomDeclarantComplet($firstNameFirst);
        }

        return $this->getCreatedBy()?->getNomComplet($firstNameFirst);
    }

    public function getCreatedByEmail(): ?string
    {
        if ($metaDataValue = $this->getMetaData()?->getCreatedByUserEmail()) {
            return $metaDataValue;
        }

        if ($this->isCreatedByOccupant()) {
            return $this->getSignalement()->getMailOccupant();
        } elseif ($this->isCreatedByDeclarant()) {
            return $this->getSignalement()->getMailDeclarant();
        }

        return $this->getCreatedBy()?->getEmail();
    }

    public function getCreatedByUserCategory(): ?string
    {
        if ($metaDataValue = $this->getMetaData()?->getCreatedByUserCategory()) {
            return $metaDataValue;
        }

        if ($this->isAutomatic()) {
            return self::CREATED_BY_USER_CATEGORY_AUTO;
        }
        if ($this->getCreatedBy()?->isApiUser()) {
            return self::CREATED_BY_USER_CATEGORY_API;
        }
        if (
            in_array($this->getCategory(), SuiviCategory::categoriesSubmittedByBailleur())
            || SuiviCategory::INJONCTION_BAILLEUR_LOGIN_BAILLEUR === $this->getCategory()
        ) {
            return self::CREATED_BY_USER_CATEGORY_BAILLEUR;
        } elseif ($this->getCreatedBy() && in_array($this->getCategory(), SuiviCategory::categoriesSubmittedByUsager())) {
            return $this->getCreatedBy() === $this->getSignalement()->getSignalementUsager()?->getOccupant() ? self::CREATED_BY_USER_CATEGORY_OCCUPANT : self::CREATED_BY_USER_CATEGORY_DECLARANT;
        } elseif ($this->getCreatedBy() && !$this->getCreatedBy()->isApiUser()) {
            if ($this->getCreatedBy()->isSuperAdmin()) {
                return self::CREATED_BY_USER_CATEGORY_ADMIN;
            }

            return self::CREATED_BY_USER_CATEGORY_AGENT;
        } elseif (!$this->getCreatedBy() && in_array($this->getCategory(), SuiviCategory::categoriesSubmittedByUsager())) {
            return self::CREATED_BY_USER_CATEGORY_USAGER;
        }

        return self::CREATED_BY_USER_CATEGORY_AGENT;
    }

    public function getCreatedByLabel(
        string $separator = ' : ',
        bool $forBailleur = false,
        bool $withAgentName = true,
        bool $withAgentFonction = false,
    ): ?string {
        $mention = '';
        if (self::CREATED_BY_USER_CATEGORY_AUTO === $this->getCreatedByUserCategory()) {
            $mention = '(Suivi automatique)';
        }
        if (self::CREATED_BY_USER_CATEGORY_API === $this->getCreatedByUserCategory()) {
            $mention = '(Suivi créé par API)';
        }

        $partnerOrType = null;
        $partner = $this->getPartner() ?: $this->getCreatedBy()?->getPartnerInTerritoryOrFirstOneOrNull($this->getSignalement()->getAddress()->getTerritory());
        if ($partner) {
            if ($partner->getIsArchive()) {
                $partnerOrType = 'Partenaire supprimé';
            } else {
                $partnerOrType = $partner->getNom();
            }
        }

        $author = null;
        if (self::CREATED_BY_USER_CATEGORY_BAILLEUR === $this->getCreatedByUserCategory()) {
            $author = $forBailleur ? 'Vous (bailleur)' : 'BAILLEUR';
        } elseif (in_array($this->getCreatedByUserCategory(), [self::CREATED_BY_USER_CATEGORY_OCCUPANT, self::CREATED_BY_USER_CATEGORY_DECLARANT], true)) {
            $partnerOrType = self::CREATED_BY_USER_CATEGORY_OCCUPANT === $this->getCreatedByUserCategory() ? 'OCCUPANT' : 'DECLARANT';
            $author = $this->getCreatedByNomComplet(true);
        } elseif (in_array($this->getCreatedByUserCategory(), [self::CREATED_BY_USER_CATEGORY_AGENT, self::CREATED_BY_USER_CATEGORY_ADMIN], true)) {
            if ($withAgentName) {
                $author = $this->getCreatedByNomComplet(true);
                if ($withAgentFonction && $this->getCreatedBy()->getFonction()) {
                    $author .= ' ('.$this->getCreatedBy()->getFonction().')';
                }
            }
        } elseif (self::CREATED_BY_USER_CATEGORY_USAGER === $this->getCreatedByUserCategory()) {
            // Suivi usager sans compte associé : impossible de savoir si c'est l'occupant ou le déclarant
            $partnerOrType = 'OCCUPANT/DECLARANT';
        }

        $label = implode($separator, array_filter([$partnerOrType, $author]));
        // La mention est accolée avec un espace, sauf si le séparateur est un retour à la ligne
        $mentionSeparator = str_contains($separator, "\n") ? $separator : ' ';

        return implode($mentionSeparator, array_filter([$label, $mention]));
    }

    public function getDescription(bool $transformHtml = true, bool $raw = false, SuiviRecipient $recipient = SuiviRecipient::DEFAULT): string
    {
        if (null !== $this->deletedAt) {
            return self::DESCRIPTION_DELETED.' '.$this->deletedAt->format('d/m/Y');
        }

        if ($raw) {
            return $this->description;
        }

        if ($this->suiviTransformerService) {
            return $this->suiviTransformerService->transformDescription($this, $transformHtml, $recipient);
        }

        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getIsVisibleForUsager(): bool
    {
        return $this->isVisibleForUsager;
    }

    public function setIsVisibleForUsager(bool $isVisibleForUsager): self
    {
        $this->isVisibleForUsager = $isVisibleForUsager;

        return $this;
    }

    public function getIsVisibleForBailleur(): bool
    {
        return $this->isVisibleForBailleur;
    }

    public function setIsVisibleForBailleur(bool $isVisibleForBailleur): self
    {
        $this->isVisibleForBailleur = $isVisibleForBailleur;

        return $this;
    }

    public function getSignalement(): Signalement
    {
        return $this->signalement;
    }

    public function setSignalement(Signalement $signalement): self
    {
        $this->signalement = $signalement;

        return $this;
    }

    public function getType(): int
    {
        return $this->type;
    }

    public function setType(int $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getSendMail(): bool
    {
        return $this->sendMail;
    }

    public function setSendMail(bool $sendMail): self
    {
        $this->sendMail = $sendMail;

        return $this;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(\DateTimeImmutable $deletedAt): self
    {
        $this->deletedAt = $deletedAt;

        return $this;
    }

    public function getDeletedBy(): ?User
    {
        return $this->deletedBy;
    }

    public function setDeletedBy(?User $deletedBy): self
    {
        $this->deletedBy = $deletedBy;

        return $this;
    }

    public function getMetaData(): ?SuiviMetaData
    {
        return $this->metaData;
    }

    public function setMetaData(?SuiviMetaData $metaData): static
    {
        $this->metaData = $metaData;

        return $this;
    }

    /** @return array<HistoryEntryEvent> */
    public function getHistoryRegisteredEvent(): array
    {
        return [HistoryEntryEvent::CREATE, HistoryEntryEvent::UPDATE, HistoryEntryEvent::DELETE];
    }

    public function getIsSanitized(): bool
    {
        return $this->isSanitized;
    }

    public function setIsSanitized(bool $isSanitized): static
    {
        $this->isSanitized = $isSanitized;

        return $this;
    }

    public function getCategory(): SuiviCategory
    {
        return $this->category ?? throw new \LogicException('Category is not set');
    }

    public function setCategory(SuiviCategory $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function isSubmittedByBailleur(): bool
    {
        return in_array($this->category, SuiviCategory::categoriesSubmittedByBailleur(), true);
    }

    public function isAutomatic(): bool
    {
        return in_array($this->category, SuiviCategory::automaticCategories(), true);
    }

    public function setSeenByUsager(bool $seen): void
    {
        $this->seenByUsager = $seen;
    }

    /**
     * @see templates/back/signalement/view/suivis.html.twig
     */
    public function isSeenByUsager(): ?bool
    {
        return $this->seenByUsager;
    }

    /**
     * @return Collection<int, SuiviFile>
     */
    public function getSuiviFiles(): Collection
    {
        return $this->suiviFiles;
    }

    public function addSuiviFile(SuiviFile $suiviFile): static
    {
        if (!$this->suiviFiles->contains($suiviFile)) {
            $this->suiviFiles->add($suiviFile);
            $suiviFile->setSuivi($this);
        }

        return $this;
    }

    public function removeSuiviFile(SuiviFile $suiviFile): static
    {
        $this->suiviFiles->removeElement($suiviFile);

        return $this;
    }

    public function getPartner(): ?Partner
    {
        return $this->partner;
    }

    public function setPartner(?Partner $partner): static
    {
        $this->partner = $partner;

        return $this;
    }

    public function isWaitingNotification(): bool
    {
        return $this->waitingNotification;
    }

    public function setWaitingNotification(?bool $waitingNotification): static
    {
        $this->waitingNotification = $waitingNotification;

        return $this;
    }

    /**
     * @return Collection<int, SuiviView>
     */
    public function getSuiviViews(): Collection
    {
        return $this->suiviViews;
    }

    public function addSuiviView(SuiviView $suiviView): static
    {
        if (!$this->suiviViews->contains($suiviView)) {
            $this->suiviViews->add($suiviView);
            $suiviView->setSuivi($this);
        }

        return $this;
    }

    /**
     * @return array{
     *     partnerIds: array<array-key, int|null>,
     *     partners: array<array-key, array{partner: Partner, users: array<array-key, User>}>
     * }
     */
    public function getSeenByPartnerData(): array
    {
        $data = [
            'partnerIds' => [],
            'partners' => [],
        ];
        foreach ($this->suiviViews as $suiviView) {
            if ($suiviView->isUsager()) {
                continue;
            }
            $user = $suiviView->getUser();
            $partner = $user->getPartnerInTerritoryOrNull($this->getSignalement()->getAddress()->getTerritory());
            if (!$partner) {
                // exclus les SA (qui ont un partenaire sans territoire)
                continue;
            }
            if (!isset($data['partners'][$partner->getId()])) {
                $data['partnerIds'][$partner->getId()] = $partner->getId();
                $data['partners'][$partner->getId()] = [
                    'partner' => $partner,
                    'users' => [],
                ];
            }
            $data['partners'][$partner->getId()]['users'][$user->getId()] = $user;
        }

        return $data;
    }
}
