<?php

namespace App\Entity;

use App\Repository\SuiviViewRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SuiviViewRepository::class)]
#[ORM\UniqueConstraint(name: 'unique_suivi_user_usager', columns: ['suivi_id', 'user_id', 'usager'])]
class SuiviView
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'suiviViews')]
    #[ORM\JoinColumn(nullable: false)]
    private Suivi $suivi;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column]
    private bool $usager = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSuivi(): Suivi
    {
        return $this->suivi;
    }

    public function setSuivi(Suivi $suivi): static
    {
        $this->suivi = $suivi;

        return $this;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function isUsager(): bool
    {
        return $this->usager;
    }

    public function setUsager(bool $usager): static
    {
        $this->usager = $usager;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }
}
