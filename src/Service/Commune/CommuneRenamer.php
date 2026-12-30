<?php

namespace App\Service\Commune;

use App\Entity\Commune;
use App\Repository\AddressRepository;

/**
 * Renomme une commune et propage le nouveau nom aux adresses du même code INSEE,
 * pour que les filtres basés sur address.city (communes, EPCI, statistiques) restent cohérents.
 * Ne flush pas : c'est à l'appelant de le faire.
 */
class CommuneRenamer
{
    /** Aucune adresse modifiée */
    public const string ADDRESSES_NONE = 'none';
    /** Adresses du même code INSEE dont la ville est égale à l'ancien nom */
    public const string ADDRESSES_OLD_NAME = 'old-name';
    /** Adresses du même code INSEE dont la ville est différente du nouveau nom (comme l'écran d'édition d'une commune) */
    public const string ADDRESSES_ALL = 'all';

    public const array ADDRESSES_MODES = [self::ADDRESSES_NONE, self::ADDRESSES_OLD_NAME, self::ADDRESSES_ALL];

    public function __construct(
        private readonly AddressRepository $addressRepository,
    ) {
    }

    /**
     * @return int nombre d'adresses modifiées
     */
    public function rename(Commune $commune, string $newName, string $addressesMode = self::ADDRESSES_OLD_NAME): int
    {
        if ($commune->getNom(true) === $newName) {
            return 0;
        }

        // Les adresses sont enregistrées avec le nom sans arrondissement
        $oldAddressCity = $commune->getNom();
        $commune->setNom($newName);
        $newAddressCity = $commune->getNom();

        $addresses = match ($addressesMode) {
            self::ADDRESSES_OLD_NAME => $this->addressRepository->findBy(['cityCode' => $commune->getCodeInsee(), 'city' => $oldAddressCity]),
            self::ADDRESSES_ALL => $this->addressRepository->findWithInconsistentCommuneName($commune),
            default => [],
        };

        $nbUpdated = 0;
        foreach ($addresses as $address) {
            // Plusieurs communes (une par code postal) peuvent partager un code INSEE : les adresses déjà mises à jour en mémoire ne sont pas recomptées
            if ($address->getCity() === $newAddressCity) {
                continue;
            }
            $address->setCity($newAddressCity);
            ++$nbUpdated;
        }

        return $nbUpdated;
    }
}
