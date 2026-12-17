<?php

namespace App\Factory;

use App\Dto\Request\Signalement\SignalementDraftRequest;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\SignalementDraft;
use App\Service\Signalement\SignalementDraftHelper;

class SignalementDraftFactory
{
    /**
     * @param array<string, mixed> $payload
     */
    public function createInstanceFrom(
        SignalementDraftRequest $signalementDraftRequest,
        array $payload,
    ): SignalementDraft {
        $signalementDraft = new SignalementDraft();
        $bailleurPrevenuAt = SignalementDraftHelper::computeBailleurPrevenuAtFromRequest(
            $signalementDraftRequest
        );
        $signalementDraft->setBailleurPrevenuAt($bailleurPrevenuAt);
        /** @var string $emailDeclarant */
        $emailDeclarant = SignalementDraftHelper::getEmailDeclarant($signalementDraftRequest);
        /** @var string $currentStep */
        $currentStep = $signalementDraftRequest->getCurrentStep();

        return $signalementDraft
            ->setPayload($payload)
            ->setAddressComplete($signalementDraftRequest->getAdresseLogementAdresse())
            ->setEmailDeclarant($emailDeclarant)
            ->setCurrentStep($currentStep)
            ->setProfileDeclarant(ProfileDeclarant::from(strtoupper((string) $signalementDraftRequest->getProfil())));
    }
}
