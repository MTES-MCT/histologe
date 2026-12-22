<?php

namespace App\Entity\Model;

class SuiviMetaData
{
    /** @param array<mixed>|null $esaboraOriginalData */
    public function __construct(
        private ?array $esaboraOriginalData = null,
        private ?string $commentaireProcedureEngagee = null,
        private ?string $createdByNomComplet = null,
        private ?string $createdByUserCategory = null,
        private ?string $createdByUserEmail = null,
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

    public function getCreatedByNomComplet(): ?string
    {
        return $this->createdByNomComplet;
    }

    public function setCreatedByNomComplet(?string $createdByNomComplet): self
    {
        $this->createdByNomComplet = $createdByNomComplet;

        return $this;
    }

    public function getCreatedByUserCategory(): ?string
    {
        return $this->createdByUserCategory;
    }

    public function setCreatedByUserCategory(?string $createdByUserCategory): self
    {
        $this->createdByUserCategory = $createdByUserCategory;

        return $this;
    }

    public function getCreatedByUserEmail(): ?string
    {
        return $this->createdByUserEmail;
    }

    public function setCreatedByUserEmail(?string $createdByUserEmail): self
    {
        $this->createdByUserEmail = $createdByUserEmail;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'esabora_original_data' => $this->esaboraOriginalData,
            'commentaire_procedure_engagee' => $this->commentaireProcedureEngagee,
            'created_by_nom_complet' => $this->createdByNomComplet,
            'created_by_user_category' => $this->createdByUserCategory,
            'created_by_user_email' => $this->createdByUserEmail,
        ];
    }
}
