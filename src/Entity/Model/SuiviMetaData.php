<?php

namespace App\Entity\Model;

class SuiviMetaData
{
    /** @param array<mixed>|null $esaboraOriginalData */
    public function __construct(
        private ?array $esaboraOriginalData = null,
        private ?string $commentaireProcedureEngagee = null,
    ) {
    }

    /** @return array<mixed>|null */
    public function getEsaboraOriginalData(): ?array
    {
        return $this->esaboraOriginalData;
    }

    /** @param array<mixed>|null $esaboraOriginalData */
    public function setEsaboraOriginalData(?array $esaboraOriginalData): self
    {
        $this->esaboraOriginalData = $esaboraOriginalData;

        return $this;
    }

    public function getCommentaireProcedureEngagee(): ?string
    {
        return $this->commentaireProcedureEngagee;
    }

    public function setCommentaireProcedureEngagee(?string $commentaireProcedureEngagee): self
    {
        $this->commentaireProcedureEngagee = $commentaireProcedureEngagee;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'esabora_original_data' => $this->esaboraOriginalData,
            'commentaire_procedure_engagee' => $this->commentaireProcedureEngagee,
        ];
    }
}
