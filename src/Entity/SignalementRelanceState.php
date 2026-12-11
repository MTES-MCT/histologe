<?php

namespace App\Entity;

use App\Entity\Behaviour\TimestampableTrait;
use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\RelanceType;
use App\Repository\SignalementRelanceStateRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SignalementRelanceStateRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_relance_state_signalement_context', columns: ['signalement_id', 'relance_context'])]
#[ORM\Index(name: 'idx_relance_state_context_type_at', columns: ['relance_context', 'next_relance_type', 'next_relance_at'])]
#[ORM\HasLifecycleCallbacks]
class SignalementRelanceState
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Signalement::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Signalement $signalement;

    #[ORM\Column(type: 'string', enumType: RelanceContext::class)]
    private RelanceContext $relanceContext;

    #[ORM\Column(type: 'string', enumType: RelanceType::class)]
    private RelanceType $nextRelanceType;

    /** Une échéance nulle indique qu'aucune relance n'est programmée, sans nécessairement terminer le cycle. */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $nextRelanceAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastRelanceAt = null;

    #[ORM\Column(type: 'string', nullable: true, enumType: RelanceType::class)]
    private ?RelanceType $lastRelanceType = null;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $nbRelances = 0;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $firstRelanceAt = null;

    public function __construct(
        Signalement $signalement,
        RelanceType $nextRelanceType,
        RelanceContext $relanceContext = RelanceContext::FEEDBACK_USAGER,
    ) {
        $this->signalement = $signalement;
        $this->nextRelanceType = $nextRelanceType;
        $this->relanceContext = $relanceContext;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSignalement(): Signalement
    {
        return $this->signalement;
    }

    public function getRelanceContext(): RelanceContext
    {
        return $this->relanceContext;
    }

    public function getNextRelanceType(): RelanceType
    {
        return $this->nextRelanceType;
    }

    public function setNextRelanceType(RelanceType $nextRelanceType): static
    {
        $this->nextRelanceType = $nextRelanceType;

        return $this;
    }

    public function getNextRelanceAt(): ?\DateTimeImmutable
    {
        return $this->nextRelanceAt;
    }

    public function setNextRelanceAt(?\DateTimeImmutable $nextRelanceAt): static
    {
        $this->nextRelanceAt = $nextRelanceAt;

        return $this;
    }

    public function getLastRelanceAt(): ?\DateTimeImmutable
    {
        return $this->lastRelanceAt;
    }

    public function setLastRelanceAt(?\DateTimeImmutable $lastRelanceAt): static
    {
        $this->lastRelanceAt = $lastRelanceAt;

        return $this;
    }

    public function getLastRelanceType(): ?RelanceType
    {
        return $this->lastRelanceType;
    }

    public function setLastRelanceType(?RelanceType $lastRelanceType): static
    {
        $this->lastRelanceType = $lastRelanceType;

        return $this;
    }

    public function getNbRelances(): int
    {
        return $this->nbRelances;
    }

    public function setNbRelances(int $nbRelances): static
    {
        $this->nbRelances = $nbRelances;

        return $this;
    }

    public function getFirstRelanceAt(): ?\DateTimeImmutable
    {
        return $this->firstRelanceAt;
    }

    public function setFirstRelanceAt(?\DateTimeImmutable $firstRelanceAt): static
    {
        $this->firstRelanceAt = $firstRelanceAt;

        return $this;
    }
}
