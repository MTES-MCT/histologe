<?php

namespace App\Service\Signalement\Suivi;

use App\Entity\Affectation;
use App\Entity\Enum\AffectationStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Partner;
use App\Entity\Signalement;
use App\Entity\Suivi;
use App\Repository\PartnerRepository;

readonly class SuiviMentionExtractor
{
    private const array MENTIONABLE_CATEGORIES = [
        SuiviCategory::MESSAGE_PARTNER,
        SuiviCategory::ADD_OR_EDIT_PROCEDURE_ENGAGEE,
    ];

    public function __construct(
        private readonly PartnerRepository $partnerRepository,
    ) {
    }

    /**
     * Partenaires proposés dans le menu de mention de l'éditeur (affectation acceptée uniquement).
     *
     * @return array<int, array{id: ?int, nom: string}>
     */
    public function getMentionablePartners(Signalement $signalement): array
    {
        $mentionablePartners = [];
        foreach ($signalement->getAffectations() as $affectation) {
            if (AffectationStatus::ACCEPTED === $affectation->getStatut()) {
                $mentionablePartners[] = [
                    'id' => $affectation->getPartner()->getId(),
                    'nom' => $affectation->getPartner()->getNom(),
                ];
            }
        }

        return $mentionablePartners;
    }

    /**
     * @return array<int, Partner>
     */
    public function extract(Suivi $suivi): array
    {
        if ($suivi->getIsVisibleForUsager() || $suivi->getIsVisibleForBailleur()) {
            return []; // pas de notification de mention si le suivi est visible usager/bailleur
        }
        if (!in_array($suivi->getCategory(), self::MENTIONABLE_CATEGORIES, true)) {
            return [];
        }

        preg_match_all('/data-partner-id="(\d+)"/', $suivi->getDescription(raw: true), $matches);

        $mentionedPartnersId = array_unique(array_map('intval', $matches[1]));
        $mentionedPartners = [];

        foreach ($mentionedPartnersId as $partnerId) {
            $partner = $this->partnerRepository->find($partnerId);
            if (!$partner instanceof Partner) {
                continue;
            }
            $affectation = $suivi->getSignalement()->getAffectationForPartner($partner);
            if ($affectation instanceof Affectation && AffectationStatus::ACCEPTED === $affectation->getStatut()) {
                $mentionedPartners[$partner->getId()] = $partner;
            }
        }

        return array_values($mentionedPartners);
    }
}
