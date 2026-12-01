<?php

namespace App\Service\Interconnection\Esabora;

use App\Entity\Partner;

class AffectationEsaboraPolicy
{
    /**
     * @param array<int, Partner> $partners
     */
    public function hasUrlConflict(array $partners): bool
    {
        if ([] === $partners) {
            return false;
        }
        $countByUrl = [];

        foreach ($partners as $partner) {
            if (!$partner->canSyncWithEsabora()) {
                continue;
            }

            $url = $partner->getEsaboraUrl();
            if (!$url) {
                continue;
            }

            $countByUrl[$url] = ($countByUrl[$url] ?? 0) + 1;

            if ($countByUrl[$url] > 1) {
                return true;
            }
        }

        return false;
    }
}
