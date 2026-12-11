<?php

namespace App\Specification\Signalement;

use App\Entity\Enum\SignalementStatus;
use App\Entity\Signalement;

class RelanceUsagerEligibilitySpecification
{
    public function isSatisfiedBy(Signalement $signalement): bool
    {
        return SignalementStatus::ACTIVE === $signalement->getStatut()
            && false === $signalement->getIsImported()
            && true !== $signalement->getIsLogementVacant()
            && true !== $signalement->getIsUsagerAbandonProcedure();
    }
}
