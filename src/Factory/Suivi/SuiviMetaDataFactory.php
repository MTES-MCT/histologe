<?php

namespace App\Factory\Suivi;

use App\Entity\Model\SuiviMetaData;

class SuiviMetaDataFactory
{
    /**
     * @param array<string, mixed> $data
     */
    public static function createFromArray(array $data): SuiviMetaData
    {
        return new SuiviMetaData(
            esaboraOriginalData: $data['esabora_original_data'] ?? null,
            commentaireProcedureEngagee: $data['commentaire_procedure_engagee'] ?? null,
        );
    }
}
