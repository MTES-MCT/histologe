<?php

namespace App\Service\Import\Arrete;

use App\Entity\Enum\ArreteType;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

class ArreteImportRow
{
    public const int FIRST_LINE = 2;
    public const string DATE_FORMAT = 'd/m/Y';
    public const string DATE_FORMAT_SHORT = 'd/m/y';

    #[Assert\NotBlank(message: 'La date d\'arrêté est obligatoire.')]
    #[Assert\LessThanOrEqual('today', message: 'La date d\'arrêté ne peut pas être dans le futur.')]
    #[Assert\GreaterThan('1900-01-01', message: 'La date d\'arrêté est invalide.')]
    #[Context([
        DateTimeNormalizer::FORMAT_KEY => self::DATE_FORMAT,
    ])]
    private ?\DateTimeImmutable $dateArrete = null;

    #[Assert\NotBlank(message: 'La classification de l\'arrêté est obligatoire.')]
    #[Assert\Choice(callback: [ArreteType::class, 'getLabelList'], message: 'La classification de l\'arrêté est invalide.')]
    private ?string $classificationArrete = null;

    #[Assert\GreaterThan(
        propertyPath: 'dateArrete',
        message: 'La date de main levée doit être postérieure à la date d\'arrêté.'
    )]
    #[Assert\LessThanOrEqual('today', message: 'La date de main levée ne peut pas être dans le futur.')]
    #[Assert\GreaterThan('1900-01-01', message: 'La date de main levée est invalide.')]
    #[Context([
        DateTimeNormalizer::FORMAT_KEY => self::DATE_FORMAT,
    ])]
    private ?\DateTimeImmutable $dateArreteMainLevee = null;

    private ?string $numeroVoie = null;

    #[Assert\NotBlank(message: 'Le nom de la voie est obligatoire.')]
    private ?string $nomVoie = null;

    #[Assert\NotBlank(message: 'Le code postal est obligatoire.')]
    private ?string $codePostal = null;

    #[Assert\NotBlank(message: 'La commune est obligatoire.')]
    private ?string $commune = null;

    private ?string $denominationSyndic = null;

    #[Assert\NotBlank(message: 'L\'identifiant parcellaire est obligatoire.')]
    private ?string $identifiantParcellaire = null;

    private ?string $rnbId = null;

    private ?bool $addressToValidate = false;

    private ?int $lineNumber = null;

    #[Assert\Length(max: 255, maxMessage: 'Le numéro d\'arrêté ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $numeroArrete = null;

    public function getAddress(): ?string
    {
        return $this->numeroVoie.' '.$this->nomVoie.' '.$this->codePostal.' '.$this->commune;
    }

    public function getDateArrete(): ?\DateTimeImmutable
    {
        return $this->dateArrete;
    }

    public function setDateArrete(string|\DateTimeImmutable|null $dateArrete): self
    {
        if (is_string($dateArrete)) {
            $this->dateArrete = self::parseDate($dateArrete);
        } elseif ($dateArrete instanceof \DateTimeImmutable) {
            $this->dateArrete = $dateArrete->setTime(0, 0);
        } else {
            $this->dateArrete = $dateArrete;
        }

        return $this;
    }

    public function getClassificationArrete(): ?string
    {
        return $this->classificationArrete;
    }

    public function setClassificationArrete(?string $classificationArrete): self
    {
        $this->classificationArrete = $classificationArrete;

        return $this;
    }

    public function getDateArreteMainLevee(): ?\DateTimeImmutable
    {
        return $this->dateArreteMainLevee;
    }

    public function setDateArreteMainLevee(string|\DateTimeImmutable|null $dateArreteMainLevee): self
    {
        if (is_string($dateArreteMainLevee)) {
            $this->dateArreteMainLevee = self::parseDate($dateArreteMainLevee);
        } elseif ($dateArreteMainLevee instanceof \DateTimeImmutable) {
            $this->dateArreteMainLevee = $dateArreteMainLevee->setTime(0, 0);
        } else {
            $this->dateArreteMainLevee = $dateArreteMainLevee;
        }

        return $this;
    }

    public function getNumeroVoie(): ?string
    {
        return $this->numeroVoie;
    }

    public function setNumeroVoie(?string $numeroVoie): self
    {
        $this->numeroVoie = $numeroVoie;

        return $this;
    }

    public function getNomVoie(): ?string
    {
        return $this->nomVoie;
    }

    public function setNomVoie(?string $nomVoie): self
    {
        $this->nomVoie = $nomVoie;

        return $this;
    }

    public function getCodePostal(): ?string
    {
        return $this->codePostal;
    }

    public function setCodePostal(?string $codePostal): self
    {
        $this->codePostal = $codePostal;

        return $this;
    }

    public function getCommune(): ?string
    {
        return $this->commune;
    }

    public function setCommune(?string $commune): self
    {
        $this->commune = $commune;

        return $this;
    }

    public function getDenominationSyndic(): ?string
    {
        return $this->denominationSyndic;
    }

    public function setDenominationSyndic(?string $denominationSyndic): self
    {
        $this->denominationSyndic = $denominationSyndic;

        return $this;
    }

    public function getIdentifiantParcellaire(): ?string
    {
        return $this->identifiantParcellaire;
    }

    public function setIdentifiantParcellaire(?string $identifiantParcellaire): self
    {
        $this->identifiantParcellaire = $identifiantParcellaire;

        return $this;
    }

    public function getRnbId(): ?string
    {
        return $this->rnbId;
    }

    public function setRnbId(?string $rnbId): self
    {
        $this->rnbId = $rnbId;

        return $this;
    }

    public function getAddressToValidate(): ?bool
    {
        return $this->addressToValidate;
    }

    public function setAddressToValidate(?bool $addressToValidate): self
    {
        $this->addressToValidate = $addressToValidate;

        return $this;
    }

    public function getLineNumber(): ?int
    {
        return $this->lineNumber;
    }

    public function setLineNumber(?int $lineNumber): self
    {
        $this->lineNumber = $lineNumber;

        return $this;
    }

    public function getNumeroArrete(): ?string
    {
        return $this->numeroArrete;
    }

    public function setNumeroArrete(?string $numeroArrete): self
    {
        $numeroArrete = null !== $numeroArrete ? trim($numeroArrete) : null;
        $this->numeroArrete = '' !== $numeroArrete ? $numeroArrete : null;

        return $this;
    }

    private static function parseDate(string $date): ?\DateTimeImmutable
    {
        $date = trim($date);
        $format = preg_match('#^\d{1,2}/\d{1,2}/\d{2}$#', $date) ? self::DATE_FORMAT_SHORT : self::DATE_FORMAT;

        return \DateTimeImmutable::createFromFormat('!'.$format, $date) ?: null;
    }
}
