<?php

namespace App\Entity;

use App\Entity\Enum\RelanceType;
use App\Repository\SignalementRelanceStateRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SignalementRelanceStateRepository::class)]
#[ORM\Index(name: 'idx_relance_state_type_at', columns: ['next_relance_type', 'next_relance_at'])]
class SignalementRelanceState
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Signalement::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Signalement $signalement;

    #[ORM\Column(type: 'string', enumType: RelanceType::class)]
    private RelanceType $nextRelanceType;

    /** Une échéance nulle indique qu'aucune relance n'est programmée, sans nécessairement terminer le cycle. */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $nextRelanceAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastRelanceAt = null;

    public function __construct(Signalement $signalement, RelanceType $nextRelanceType)
    {
        $this->signalement = $signalement;
        $this->nextRelanceType = $nextRelanceType;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSignalement(): Signalement
    {
        return $this->signalement;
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
}
