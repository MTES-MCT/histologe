<?php

namespace App\Factory;

use App\Dto\SignalementExport;
use App\Entity\Enum\MotifCloture;
use App\Entity\Enum\MoyenContact;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\ProfileOccupant;
use App\Entity\Enum\TravauxMiseEnConformite;
use App\Entity\Enum\VisiteStatus;
use App\Entity\Intervention;
use App\Entity\Model\InformationProcedure;
use App\Entity\Model\TypeCompositionLogement;
use App\Entity\User;
use App\Service\Signalement\SignalementAffectationHelper;
use App\Utils\DateHelper;
use App\Utils\HtmlCleaner;

class SignalementExportFactory
{
    public const string OUI = 'Oui';
    public const string NON = 'Non';
    public const string NON_RENSEIGNE = 'Non renseigné';
    /**
     * @var array<int, int|string>
     */
    public const array ALLOCATAIRE = ['CAF', 'MSA', 'oui', 1];
    public const string DATE_FORMAT = 'd/m/Y';

    /**
     * @param array<string, mixed> $data
     */
    public function createInstanceFrom(User $user, array $data): SignalementExport
    {
        // on s'assure que les clés attendues sont présentes dans le tableau de données pour éviter les erreurs d'accès aux clés manquantes.
        $data += array_fill_keys([
            'createdAt', 'modifiedAt', 'closedAt', 'motifCloture', 'profileDeclarant',
            'profileOccupant', 'statut', 'geoloc', 'interventionScheduledAt', 'interventionStatus',
            'interventionOccupantPresent', 'typeCompositionLogement', 'nbEnfantsM6',
            'nbEnfantsP6', 'proprioAvertiAt', 'informationProcedure', 'autresOccupantsDesordre',
            'reference', 'details', 'nomOccupant', 'prenomOccupant', 'telOccupant',
            'telOccupantBis', 'mailOccupant', 'addressHousenumber', 'addressStreet', 'addressPostcode',
            'addressCity', 'addressCityCode', 'epciNom', 'etageOccupant',
            'escalierOccupant', 'numAppartOccupant', 'adresseAutreOccupant',
            'listDesordreCategories', 'oldSituations', 'listDesordreCriteres', 'oldCriteres',
            'score', 'debutDesordres', 'etiquettes', 'photosName', 'documentsName',
            'nomProprio', 'prenomProprio', 'denominationProprio', 'adresseProprio',
            'codePostalProprio', 'villeProprio', 'telProprio', 'telProprioSecondaire',
            'mailProprio', 'isProprioAverti', 'nbOccupantsLogement', 'autreSituationVulnerabilite',
            'isAllocataire', 'numAllocataire', 'natureLogement', 'superficie',
            'isLogementSocial', 'isPreavisDepart', 'isRelogement', 'isNotOccupant',
            'tiersDeclarantNom', 'tiersDeclarantMatricule', 'tiersDeclarantMail', 'tiersDeclarantStructure',
            'tiersDeclarantLien', 'tiersAidantNom', 'tiersAidantPrenom', 'tiersAidantMail',
            'interventionNbVisites', 'interventionConcludeProcedure',
            'interventionDetails', 'comCloture', 'zones', 'addressPoint',
            'travauxMiseEnConformite', 'proceduresAEngager', 'proceduresRetenues',
        ], null);

        $createdAt = $data['createdAt'] instanceof \DateTimeImmutable
            ? $data['createdAt']->format(self::DATE_FORMAT)
            : null;

        $modifiedAt = $data['modifiedAt'] && $data['modifiedAt'] instanceof \DateTimeImmutable
            ? $data['modifiedAt']->format(self::DATE_FORMAT)
            : null;

        $closedAt = $data['closedAt'] instanceof \DateTimeImmutable
            ? $data['closedAt']->format(self::DATE_FORMAT)
            : null;

        $motifCloture = $data['motifCloture'] instanceof MotifCloture ? $data['motifCloture']->label() : null;
        $typeDeclarant = $data['profileDeclarant'] instanceof ProfileDeclarant ? $data['profileDeclarant']->label() : null;
        $profileOccupant = $data['profileOccupant'] instanceof ProfileOccupant ? $data['profileOccupant']->label() : null;
        $status = SignalementAffectationHelper::getStatusLabelFrom($user, $data);

        $geoloc = $data['geoloc'];
        $addressPoint = $data['addressPoint'];

        $longitude = '';
        $latitude = '';
        if (!empty($geoloc)) {
            $longitude = $geoloc['lng'] ?? '';
            $latitude = $geoloc['lat'] ?? '';
        }
        if (!empty($addressPoint) && '' === $longitude && '' === $latitude) {
            $longitude = $addressPoint->getX();
            $latitude = $addressPoint->getY();
        }

        $dateVisite = $data['interventionScheduledAt'];
        $dateVisite = (!empty($dateVisite) && DateHelper::isValidDate($dateVisite)) ? (new \DateTime($dateVisite))->format(self::DATE_FORMAT) : '';
        $interventionStatus = $this->mapInterventionStatus($dateVisite, $data['interventionStatus']);
        $isOccupantPresentVisite = $data['interventionOccupantPresent'];

        $nbEnfants = null;
        if (isset($data['typeCompositionLogement']) && $data['typeCompositionLogement'] instanceof TypeCompositionLogement) {
            $nbEnfants = $data['typeCompositionLogement']->getCompositionLogementNombreEnfants();
        } elseif (isset($data['nbEnfantsM6']) && isset($data['nbEnfantsP6'])) {
            $nbEnfantsM6 = (int) str_replace('+', '', $data['nbEnfantsM6'] ?? 0);
            $nbEnfantsP6 = (int) str_replace('+', '', $data['nbEnfantsP6'] ?? 0);
            $nbEnfants = $nbEnfantsM6 + $nbEnfantsP6;
        }

        $enfantsM6 = null;
        if (isset($data['typeCompositionLogement']) && $data['typeCompositionLogement'] instanceof TypeCompositionLogement) {
            $enfantsM6 = $data['typeCompositionLogement']->getCompositionLogementEnfants();
        } elseif (isset($data['nbEnfantsM6'])) {
            $enfantsM6 = ($data['nbEnfantsM6'] > 0) ? 'oui' : 'non';
        }

        $infoProcedureBailDate = $data['proprioAvertiAt'] ? $data['proprioAvertiAt']->format('m/Y') : null;

        $infoProcedureBailMoyen = $infoProcedureBailMoyenLabel = null;
        if (isset($data['informationProcedure'])
                && $data['informationProcedure'] instanceof InformationProcedure
                && !empty($data['informationProcedure']->getInfoProcedureBailMoyen())) {
            $infoProcedureBailMoyen = strtoupper($data['informationProcedure']->getInfoProcedureBailMoyen());
            $infoProcedureBailMoyenLabel = MoyenContact::tryFrom($infoProcedureBailMoyen)?->label();
        }

        $autresOccupantsDesordre = self::NON_RENSEIGNE;
        $autresOccupantsDesordreRaw = $data['autresOccupantsDesordre'] ?? null;
        if ('oui' === $autresOccupantsDesordreRaw) {
            $autresOccupantsDesordre = self::OUI;
        } elseif ('non' === $autresOccupantsDesordreRaw) {
            $autresOccupantsDesordre = self::NON;
        } elseif ('nsp' === $autresOccupantsDesordreRaw) {
            $autresOccupantsDesordre = 'NSP';
        } else {
            $autresOccupantsDesordre = self::NON_RENSEIGNE;
        }

        return new SignalementExport(
            reference: $data['reference'],
            createdAt: $createdAt,
            statut: $status,
            description: $data['details'],
            typeDeclarant: $typeDeclarant,
            nomOccupant: $data['nomOccupant'],
            prenomOccupant: $data['prenomOccupant'],
            telephoneOccupant: '\''.$data['telOccupant'].'\'',
            telephoneOccupantBis: $data['telOccupantBis'] ?? self::NON_RENSEIGNE,
            emailOccupant: $data['mailOccupant'],
            addressHousenumberAndStreet: mb_trim($data['addressHousenumber'].' '.$data['addressStreet']),
            addressPostcode: $data['addressPostcode'],
            addressCity: $data['addressCity'],
            addressCityCode: $data['addressCityCode'],
            epciNom: $data['epciNom'] ?? '-',
            etageOccupant: $data['etageOccupant'] ?? self::NON_RENSEIGNE,
            escalierOccupant: $data['escalierOccupant'] ?? self::NON_RENSEIGNE,
            numAppartOccupant: $data['numAppartOccupant'] ?? self::NON_RENSEIGNE,
            adresseAutreOccupant: $data['adresseAutreOccupant'] ?? self::NON_RENSEIGNE,
            profileOccupant: $profileOccupant ?? self::NON_RENSEIGNE,
            situations: $data['listDesordreCategories'] ?? $data['oldSituations'] ?? null,
            desordres: $data['listDesordreCriteres'] ?? $data['oldCriteres'] ?? null,
            score: $data['score'],
            debutDesordres: $this->mapData($data, 'debutDesordres'),
            etiquettes: $data['etiquettes'] ?? null,
            photos: $this->extractBasenames($data['photosName'] ?? null) ?? self::NON,
            documents: $this->extractBasenames($data['documentsName'] ?? null) ?? self::NON,
            nomProprio: $data['nomProprio'] ?? '-',
            prenomProprio: $data['prenomProprio'] ?? '-',
            denominationProprio: $data['denominationProprio'] ?? '-',
            adresseProprio: $data['adresseProprio'] ?? '-',
            codePostalProprio: $data['codePostalProprio'] ?? '-',
            villeProprio: $data['villeProprio'] ?? '-',
            telProprio: $data['telProprio'] ?? '-',
            telProprioSecondaire: $data['telProprioSecondaire'] ?? '-',
            mailProprio: $data['mailProprio'] ?? '-',
            isProprioAverti: $this->mapData($data, 'isProprioAverti'),
            infoProcedureBailDate: $infoProcedureBailDate,
            infoProcedureBailMoyen: $infoProcedureBailMoyenLabel,
            nbPersonnes: $data['nbOccupantsLogement'],
            nbEnfants: $nbEnfants,
            enfantsM6: $enfantsM6,
            autreSituationVulnerabilite: $data['autreSituationVulnerabilite'] ?? '-',
            isAllocataire: $this->mapData($data, 'isAllocataire'),
            numAllocataire: $data['numAllocataire'] ?? self::NON_RENSEIGNE,
            natureLogement: $data['natureLogement'] ?? self::NON_RENSEIGNE,
            autresOccupantsDesordre: $autresOccupantsDesordre,
            superficie: $data['superficie'] ?? self::NON_RENSEIGNE,
            isLogementSocial: $this->mapData($data, 'isLogementSocial'),
            isPreavisDepart: $this->mapData($data, 'isPreavisDepart'),
            isRelogement: $this->mapData($data, 'isRelogement'),
            isNotOccupant: 1 == $data['isNotOccupant'] ? self::OUI : self::NON,
            tiersDeclarantNom: $data['tiersDeclarantNom'] ?? '-',
            tiersDeclarantMatricule: $data['tiersDeclarantMatricule'] ?? '-',
            tiersDeclarantMail: $data['tiersDeclarantMail'] ?? '-',
            tiersDeclarantStructure: $data['tiersDeclarantStructure'] ?? '-',
            tiersDeclarantLien: $data['tiersDeclarantLien'] ?? '-',
            tiersAidantNom: $data['tiersAidantNom'] ?? '-',
            tiersAidantPrenom: $data['tiersAidantPrenom'] ?? '-',
            tiersAidantMail: $data['tiersAidantMail'] ?? '-',
            proceduresAEngager: $data['proceduresAEngager'] ?? '-',
            nbVisites: $data['interventionNbVisites'],
            dateVisite: $dateVisite,
            isOccupantPresentVisite: ($isOccupantPresentVisite && '-' !== $isOccupantPresentVisite) ? self::OUI : ('0' === $isOccupantPresentVisite ? self::NON : ''),
            interventionStatus: $interventionStatus,
            interventionConcludeProcedure: $data['interventionConcludeProcedure'],
            interventionDetails: $data['interventionDetails'] ? HtmlCleaner::clean($data['interventionDetails']) : '',
            modifiedAt: $modifiedAt,
            closedAt: $closedAt,
            motifCloture: $motifCloture,
            travauxMiseEnConformite: $data['travauxMiseEnConformite'] instanceof TravauxMiseEnConformite ? $data['travauxMiseEnConformite']->labelForExport() : '',
            comCloture: $data['comCloture'] ? HtmlCleaner::clean($data['comCloture']) : '',
            proceduresRetenues: $data['proceduresRetenues'] ? HtmlCleaner::clean($data['proceduresRetenues']) : '',
            longitude: $longitude,
            latitude: $latitude,
            zones: $data['zones'] ?? null,
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function mapData(array $data, string $keyColumn): ?string
    {
        $value = null;
        switch ($keyColumn) {
            case 'isProprioAverti':
            case 'isLogementSocial':
            case 'isPreavisDepart':
            case 'isRelogement':
                $value = null === $data[$keyColumn]
                    ? self::NON_RENSEIGNE
                    : (1 == $data[$keyColumn] ? self::OUI : self::NON);
                break;
            case 'isAllocataire':
                $value = null === $data[$keyColumn] || '' === $data[$keyColumn]
                    ? self::NON_RENSEIGNE
                    : (\in_array($data[$keyColumn], self::ALLOCATAIRE) ? self::OUI : self::NON);
                break;
            case 'debutDesordres':
                $debutDesordres = $data[$keyColumn];
                if (null !== $debutDesordres) {
                    $value = $debutDesordres->label();
                } else {
                    $value = self::NON_RENSEIGNE;
                }
                break;
            default:
                break;
        }

        return $value;
    }

    private function extractBasenames(?string $filenames): ?string
    {
        if (null === $filenames) {
            return null;
        }

        return implode(SignalementExport::SEPARATOR_GROUP_CONCAT, array_map('basename', explode(SignalementExport::SEPARATOR_GROUP_CONCAT, $filenames)));
    }

    private function mapInterventionStatus(?string $scheduledAt = null, ?string $status = null): string
    {
        if (empty($status)) {
            return VisiteStatus::NON_PLANIFIEE->value;
        }

        if (Intervention::STATUS_PLANNED === $status) {
            $todayDatetime = new \DateTime();
            if ($scheduledAt > $todayDatetime->format('Y-m-d')) {
                $statusVisite = VisiteStatus::PLANIFIEE->value;
            } else {
                $statusVisite = VisiteStatus::CONCLUSION_A_RENSEIGNER->value;
            }
        } elseif (Intervention::STATUS_CANCELED === $status) {
            $statusVisite = 'Annulée';
        } elseif (Intervention::STATUS_NOT_DONE === $status) {
            $statusVisite = 'Non effectuée';
        } else {
            $statusVisite = VisiteStatus::TERMINEE->value;
        }

        return $statusVisite;
    }
}
