<?php

namespace App\Entity;

use App\Entity\Enum\HealthCheckScope;
use App\Entity\Enum\HealthCheckStatus;
use App\Repository\HealthCheckResultRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: HealthCheckResultRepository::class)]
class HealthCheckResult
{
    public const string EXPIRATION_PERIOD_DEFAULT = '- 1 month';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $service;

    #[ORM\Column(enumType: HealthCheckScope::class)]
    private HealthCheckScope $scope;

    #[ORM\Column(enumType: HealthCheckStatus::class)]
    private HealthCheckStatus $status;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $version;

    #[ORM\Column(length: 255)]
    private string $container;

    #[ORM\Column]
    private int $durationMs;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $message;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getService(): string
    {
        return $this->service;
    }

    public function setService(string $service): static
    {
        $this->service = $service;

        return $this;
    }

    public function getScope(): HealthCheckScope
    {
        return $this->scope;
    }

    public function setScope(HealthCheckScope $scope): static
    {
        $this->scope = $scope;

        return $this;
    }

    public function getStatus(): HealthCheckStatus
    {
        return $this->status;
    }

    public function setStatus(HealthCheckStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getVersion(): ?string
    {
        return $this->version;
    }

    public function setVersion(?string $version): static
    {
        $this->version = $version;

        return $this;
    }

    public function getContainer(): string
    {
        return $this->container;
    }

    public function setContainer(string $container): static
    {
        $this->container = $container;

        return $this;
    }

    public function getDurationMs(): int
    {
        return $this->durationMs;
    }

    public function setDurationMs(int $durationMs): static
    {
        $this->durationMs = $durationMs;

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

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): static
    {
        $this->message = $message;

        return $this;
    }
}
