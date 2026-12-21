<?php

namespace App\Dto\Request\Signalement;

use Symfony\Component\Validator\Constraints as Assert;

class AdresseOccupantRequest implements RequestInterface
{
    public function __construct(
        #[Assert\NotBlank(message: 'Merci de saisir une adresse.')]
        #[Assert\Length(min: 6, max: 100, minMessage: 'L\'adresse n\'est pas au bon format.', maxMessage: 'L\'adresse ne peut pas dépasser {{ limit }} caractères.')]
        #[Assert\Regex('/.*[^0-9].*/')]
        private readonly ?string $adresse = null,
        #[Assert\NotBlank(message: 'Merci de saisir un code postal.')]
        #[Assert\Regex(pattern: '/^[0-9]{5}$/', message: 'Le code postal doit être composé de 5 chiffres.')]
        private readonly ?string $codePostal = null,
        #[Assert\NotBlank(message: 'Merci de saisir une ville.')]
        #[Assert\Length(max: 100, maxMessage: 'La ville ne peut pas dépasser {{ limit }} caractères.')]
        private readonly ?string $ville = null,
        #[Assert\Choice(
            choices: ['', 'RDC', 'DERNIER_ETAGE', 'SOUSSOL', 'AUTRE'],
            message: 'Le champ "Etage" est incorrect.'
        )]
        private readonly ?string $etage = null,
        #[Assert\When(
            expression: 'this.getEtage() == "AUTRE"',
            constraints: [
                new Assert\NotBlank(message: 'Merci de préciser l\'étage.'),
            ],
        )]
        #[Assert\Length(max: 2, maxMessage: 'La précision de l\'étage ne doit pas dépasser {{ limit }} caractères.')]
        #[Assert\Regex(pattern: '/^[0-9]{1,2}$/', message: 'La précision de l\'étage doit être un numéro d\'étage à 1 ou 2 chiffres.')]
        private readonly ?string $etagePrecision = null,
        #[Assert\Length(max: 3, maxMessage: 'L\'escalier ne peut pas dépasser {{ limit }} caractères.')]
        private readonly ?string $escalier = null,
        #[Assert\Length(max: 5, maxMessage: 'Le numéro d\'appartement ne peut pas dépasser {{ limit }} caractères.')]
        private readonly ?string $numAppart = null,
        #[Assert\Length(max: 255, maxMessage: 'Le champ Autre ne peut pas dépasser {{ limit }} caractères.')]
        private readonly ?string $autre = null,
        #[Assert\Regex(pattern: '/^[0-9][0-9A-Za-z][0-9]{3}$/', message: 'Le code insee doit être composé de 5 caractères.')]
        private readonly ?string $insee = null,
        #[Assert\Choice(choices: ['1'], message: 'Le champ "manual" est incorrect.')]
        private readonly ?string $manual = null,
        #[Assert\Choice(choices: ['1'], message: 'Le champ "needResetInsee" est incorrect.')]
        private readonly ?string $needResetInsee = null,
    ) {
    }

    public function getAdresse(): string
    {
        if (null === $this->adresse) {
            throw new \LogicException('adresse is not set');
        }

        return $this->adresse;
    }

    public function getCodePostal(): string
    {
        if (null === $this->codePostal) {
            throw new \LogicException('codePostal is not set');
        }

        return $this->codePostal;
    }

    public function getVille(): string
    {
        if (null === $this->ville) {
            throw new \LogicException('ville is not set');
        }

        return $this->ville;
    }

    public function getEtage(): ?string
    {
        return $this->etage;
    }

    public function getEtagePrecision(): ?string
    {
        return $this->etagePrecision;
    }

    public function getEscalier(): ?string
    {
        return $this->escalier;
    }

    public function getNumAppart(): ?string
    {
        return $this->numAppart;
    }

    public function getAutre(): ?string
    {
        return $this->autre;
    }

    public function getInsee(): ?string
    {
        return $this->insee;
    }

    public function getManual(): ?string
    {
        return $this->manual;
    }

    public function getNeedResetInsee(): ?string
    {
        return $this->needResetInsee;
    }
}
