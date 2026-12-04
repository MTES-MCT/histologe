<?php

namespace App\Entity\Enum;

use App\Entity\Behaviour\EnumTrait;
use App\Entity\Suivi;

enum SuiviCategory: string
{
    use EnumTrait;
    case ASK_DOCUMENT = 'ASK_DOCUMENT';
    case ASK_FEEDBACK_SENT = 'ASK_FEEDBACK_SENT';
    case SIGNALEMENT_IS_INJONCTION = 'SIGNALEMENT_IS_INJONCTION';
    case SIGNALEMENT_IS_ACTIVE = 'SIGNALEMENT_IS_ACTIVE';
    case SIGNALEMENT_IS_CLOSED = 'SIGNALEMENT_IS_CLOSED';
    case SIGNALEMENT_IS_REFUSED = 'SIGNALEMENT_IS_REFUSED';
    case SIGNALEMENT_IS_REOPENED = 'SIGNALEMENT_IS_REOPENED';
    case SIGNALEMENT_EDITED_BO = 'SIGNALEMENT_EDITED_BO';
    case SIGNALEMENT_STATUS_IS_SYNCHRO = 'SIGNALEMENT_STATUS_IS_SYNCHRO';
    case AFFECTATION_IS_ACCEPTED = 'AFFECTATION_IS_ACCEPTED';
    case AFFECTATION_IS_REFUSED = 'AFFECTATION_IS_REFUSED';
    case AFFECTATION_IS_CLOSED = 'AFFECTATION_IS_CLOSED';
    case INTERVENTION_IS_REQUIRED = 'INTERVENTION_IS_REQUIRED';
    case INTERVENTION_IS_CREATED = 'INTERVENTION_IS_CREATED';
    case INTERVENTION_IS_CANCELED = 'INTERVENTION_IS_CANCELED';
    case INTERVENTION_IS_ABORTED = 'INTERVENTION_IS_ABORTED';
    case INTERVENTION_HAS_CONCLUSION = 'INTERVENTION_HAS_CONCLUSION';
    case INTERVENTION_HAS_CONCLUSION_EDITED = 'INTERVENTION_HAS_CONCLUSION_EDITED';
    case INTERVENTION_IS_RESCHEDULED = 'INTERVENTION_IS_RESCHEDULED';
    case INTERVENTION_PLANNED_REMINDER = 'INTERVENTION_PLANNED_REMINDER';
    case INTERVENTION_IS_DONE = 'INTERVENTION_IS_DONE';
    case INTERVENTION_CONTROLE_IS_CREATED = 'INTERVENTION_CONTROLE_IS_CREATED';
    case INTERVENTION_CONTROLE_IS_RESCHEDULED = 'INTERVENTION_CONTROLE_IS_RESCHEDULED';
    case INTERVENTION_CONTROLE_IS_DONE = 'INTERVENTION_CONTROLE_IS_DONE';
    case INTERVENTION_ARRETE_IS_CREATED = 'INTERVENTION_ARRETE_IS_CREATED';
    case INTERVENTION_ARRETE_IS_RESCHEDULED = 'INTERVENTION_ARRETE_IS_RESCHEDULED';
    case NEW_DOCUMENT = 'NEW_DOCUMENT';
    case DOCUMENT_DELETED_BY_PARTNER = 'DOCUMENT_DELETED_BY_PARTNER';
    case MESSAGE_USAGER = 'MESSAGE_USAGER';
    case MESSAGE_BAILLEUR = 'MESSAGE_BAILLEUR';
    case MESSAGE_USAGER_POST_CLOTURE = 'MESSAGE_USAGER_POST_CLOTURE';
    case MESSAGE_USAGER_TRAVAUX_MISE_EN_CONFORMITE = 'MESSAGE_USAGER_TRAVAUX_MISE_EN_CONFORMITE';
    case SIGNALEMENT_EDITED_FO = 'SIGNALEMENT_EDITED_FO';
    case DEMANDE_ABANDON_PROCEDURE = 'DEMANDE_ABANDON_PROCEDURE';
    case DEMANDE_POURSUITE_PROCEDURE = 'DEMANDE_POURSUITE_PROCEDURE';
    case MESSAGE_ESABORA_SCHS = 'MESSAGE_ESABORA_SCHS';
    case MESSAGE_PARTNER = 'MESSAGE_PARTNER';
    case ADD_OR_EDIT_PROCEDURE_ENGAGEE = 'ADD_OR_EDIT_PROCEDURE_ENGAGEE';
    case DELETE_PROCEDURE_ENGAGEE = 'DELETE_PROCEDURE_ENGAGEE';

    // cas liés à l'injonction bailleur
    case INJONCTION_BAILLEUR_RAPPEL_REPONSE_BAILLEUR = 'INJONCTION_BAILLEUR_RAPPEL_REPONSE_BAILLEUR';
    case INJONCTION_BAILLEUR_REPONSE_OUI = 'INJONCTION_BAILLEUR_REPONSE_OUI';
    case INJONCTION_BAILLEUR_REPONSE_OUI_AVEC_AIDE = 'INJONCTION_BAILLEUR_REPONSE_OUI_AVEC_AIDE';
    case INJONCTION_BAILLEUR_REPONSE_OUI_DEMARCHES_COMMENCEES = 'INJONCTION_BAILLEUR_REPONSE_OUI_DEMARCHES_COMMENCEES';
    case INJONCTION_BAILLEUR_REPONSE_NON = 'INJONCTION_BAILLEUR_REPONSE_NON';
    case INJONCTION_BAILLEUR_REPONSE_COMMENTAIRE = 'INJONCTION_BAILLEUR_REPONSE_COMMENTAIRE';
    case INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_ADMIN = 'INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_ADMIN';
    case INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_USAGER = 'INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_USAGER';
    case INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR = 'INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR';
    case INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR_COMMENTAIRE = 'INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR_COMMENTAIRE';
    case INJONCTION_BAILLEUR_EXPIREE = 'INJONCTION_BAILLEUR_EXPIREE';
    case INJONCTION_BAILLEUR_CLOTURE_PAR_USAGER = 'INJONCTION_BAILLEUR_CLOTURE_PAR_USAGER';
    case INJONCTION_BAILLEUR_CLOTURE_PAR_ADMIN = 'INJONCTION_BAILLEUR_CLOTURE_PAR_ADMIN';
    case INJONCTION_BAILLEUR_REMINDER_FOR_USAGER = 'INJONCTION_BAILLEUR_REMINDER_FOR_USAGER';
    case INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS = 'INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS';
    case INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR = 'INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR';
    case INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR = 'INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR';
    case INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR_COMMENTAIRE = 'INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR_COMMENTAIRE';
    case INJONCTION_BAILLEUR_LOGIN_BAILLEUR = 'INJONCTION_BAILLEUR_LOGIN_BAILLEUR';
    case INJONCTION_BAILLEUR_RELANCE_USAGER_CLOTURE = 'INJONCTION_BAILLEUR_RELANCE_USAGER_CLOTURE';
    case INJONCTION_BAILLEUR_CLOTURE_SANS_ACTIVITE = 'INJONCTION_BAILLEUR_CLOTURE_SANS_ACTIVITE';

    public function labelReponseBailleur(): string
    {
        $reponseList = [
            self::INJONCTION_BAILLEUR_REPONSE_OUI->name => 'Oui',
            self::INJONCTION_BAILLEUR_REPONSE_OUI_AVEC_AIDE->name => 'Oui avec aide',
            self::INJONCTION_BAILLEUR_REPONSE_OUI_DEMARCHES_COMMENCEES->name => 'Oui, les démarches ont commencé',
            self::INJONCTION_BAILLEUR_REPONSE_NON->name => 'Non',
        ];

        return $reponseList[$this->name] ?? '';
    }

    /** @return array<string, string> */
    public static function getLabelList(): array
    {
        return [
            'ASK_DOCUMENT' => 'Demande de document',
            'ASK_FEEDBACK_SENT' => 'Demande de feedback envoyée à l\'usager',
            'SIGNALEMENT_IS_INJONCTION' => 'Dépôt de dossier en démarche accélérée',
            'SIGNALEMENT_IS_ACTIVE' => 'Validation du dossier',
            'SIGNALEMENT_IS_CLOSED' => 'Fermeture du dossier',
            'SIGNALEMENT_IS_REFUSED' => 'Refus du dossier',
            'SIGNALEMENT_IS_REOPENED' => 'Réouverture du dossier',
            'SIGNALEMENT_EDITED_BO' => 'Edition du dossier',
            'SIGNALEMENT_STATUS_IS_SYNCHRO' => 'Statut du signalement synchronisé depuis une interconnexion',
            'AFFECTATION_IS_ACCEPTED' => 'Affectation acceptée',
            'AFFECTATION_IS_REFUSED' => 'Affectation refusée',
            'AFFECTATION_IS_CLOSED' => 'Affectation clôturée',
            'INTERVENTION_IS_REQUIRED' => 'Visite requise',
            'INTERVENTION_IS_CREATED' => 'Visite programmée',
            'INTERVENTION_IS_CANCELED' => 'Annulation de la visite programmée',
            'INTERVENTION_IS_ABORTED' => 'La visite n\'a pas pu avoir lieu',
            'INTERVENTION_HAS_CONCLUSION' => 'Conclusion de visite ajoutée',
            'INTERVENTION_HAS_CONCLUSION_EDITED' => 'Edition de la conclusion de visite',
            'INTERVENTION_IS_RESCHEDULED' => 'Changement de date de visite',
            'INTERVENTION_PLANNED_REMINDER' => 'Rappel de visite envoyé',
            'INTERVENTION_IS_DONE' => 'Visite réalisée',
            'INTERVENTION_CONTROLE_IS_CREATED' => 'Visite de contrôle programmée',
            'INTERVENTION_CONTROLE_IS_RESCHEDULED' => 'Changement de date de visite de contrôle',
            'INTERVENTION_CONTROLE_IS_DONE' => 'Visite de contrôle réalisée',
            'INTERVENTION_ARRETE_IS_CREATED' => 'Prise d\'arrêté',
            'INTERVENTION_ARRETE_IS_RESCHEDULED' => 'Modification d\'arrêté',
            'NEW_DOCUMENT' => 'Ajout de documents',
            'DOCUMENT_DELETED_BY_PARTNER' => 'Document supprimé par le partenaire',
            'MESSAGE_USAGER' => 'Message de l\'usager',
            'MESSAGE_BAILLEUR' => 'Message du bailleur',
            'MESSAGE_USAGER_POST_CLOTURE' => 'Message de l\'usager après clôture',
            'MESSAGE_USAGER_TRAVAUX_MISE_EN_CONFORMITE' => 'Message de l\'usager concernant les travaux de mise en conformité',
            'SIGNALEMENT_EDITED_FO' => 'Édition du dossier par l\'usager',
            'DEMANDE_ABANDON_PROCEDURE' => 'Demande d\'abandon de procédure par l\'usager',
            'DEMANDE_POURSUITE_PROCEDURE' => 'Demande de poursuite de procédure par l\'usager',
            'MESSAGE_ESABORA_SCHS' => 'Message Esabora SCHS',
            'MESSAGE_PARTNER' => 'Suivi du partenaire',
            'ADD_OR_EDIT_PROCEDURE_ENGAGEE' => 'Ajout ou édition des procédures à engager',
            'DELETE_PROCEDURE_ENGAGEE' => 'Suppression des procédures à engager',
            'INJONCTION_BAILLEUR_REPONSE_OUI' => 'Réponse du bailleur : Oui',
            'INJONCTION_BAILLEUR_REPONSE_OUI_AVEC_AIDE' => 'Réponse du bailleur : Oui avec aide',
            'INJONCTION_BAILLEUR_REPONSE_OUI_DEMARCHES_COMMENCEES' => 'Réponse du bailleur : Oui, les démarches ont commencé',
            'INJONCTION_BAILLEUR_REPONSE_NON' => 'Réponse du bailleur : Non',
            'INJONCTION_BAILLEUR_REPONSE_COMMENTAIRE' => 'Commentaire du bailleur',
            'INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_ADMIN' => 'Bascule en procédure administrative par un administrateur',
            'INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_USAGER' => 'Bascule en procédure administrative par l\'usager',
            'INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR' => 'Le bailleur a souhaité arrêter l\'injonction et basculer en procédure classique',
            'INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR_COMMENTAIRE' => 'Commentaire du bailleur sur l\'arrêt de l\'injonction',
            'INJONCTION_BAILLEUR_EXPIREE' => 'Démarche accélérée expirée',
            'INJONCTION_BAILLEUR_CLOTURE_PAR_USAGER' => 'Clôture du dossier en démarche accélérée par l\'usager',
            'INJONCTION_BAILLEUR_CLOTURE_PAR_ADMIN' => 'Clôture du dossier en démarche accélérée par l\'administration',
            'INJONCTION_BAILLEUR_REMINDER_FOR_USAGER' => 'Rappel pour l\'usager',
            'INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS' => 'Rappel pour l\'usager au bout de deux mois',
            'INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR' => 'Rappel pour le bailleur',
            'INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR' => 'Le bailleur a souhaité arrêter l\'injonction pour travaux effectués',
            'INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR_COMMENTAIRE' => 'Commentaire du bailleur sur la demande de clôture de l\'injonction',
            'INJONCTION_BAILLEUR_LOGIN_BAILLEUR' => 'Connexion du bailleur',
            'INJONCTION_BAILLEUR_RELANCE_USAGER_CLOTURE' => 'Relance automatique de l\'usager suite à une demande de clôture du bailleur',
            'INJONCTION_BAILLEUR_CLOTURE_SANS_ACTIVITE' => 'Clôture du dossier en démarche accélérée suite à l\'absence de suivi de travaux de la part du bailleur ou de l\'usager',
        ];
    }

    /** @return array<SuiviCategory> */
    public static function categoriesNotifyUsagerOnly(): array
    {
        return [
            self::ASK_DOCUMENT,
            self::AFFECTATION_IS_ACCEPTED,
        ];
    }

    /** @return array<SuiviCategory> */
    public static function categoriesSubmittedByBailleur(): array
    {
        return [
            self::MESSAGE_BAILLEUR,
            self::INJONCTION_BAILLEUR_REPONSE_OUI,
            self::INJONCTION_BAILLEUR_REPONSE_OUI_AVEC_AIDE,
            self::INJONCTION_BAILLEUR_REPONSE_OUI_DEMARCHES_COMMENCEES,
            self::INJONCTION_BAILLEUR_REPONSE_NON,
            self::INJONCTION_BAILLEUR_REPONSE_COMMENTAIRE,
            self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR,
            self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR_COMMENTAIRE,
            self::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR,
            self::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR_COMMENTAIRE,
        ];
    }

    /** @return array<SuiviCategory> */
    public static function categoriesSubmittedByUsager(): array
    {
        return [
            self::MESSAGE_USAGER,
            self::MESSAGE_USAGER_POST_CLOTURE,
            self::MESSAGE_USAGER_TRAVAUX_MISE_EN_CONFORMITE,
            self::DEMANDE_POURSUITE_PROCEDURE,
            self::DEMANDE_ABANDON_PROCEDURE,
            self::SIGNALEMENT_EDITED_FO,
            self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_USAGER,
            self::INJONCTION_BAILLEUR_CLOTURE_PAR_USAGER,
        ];
    }

    /**
     * Suivis affichés comme "Suivi automatique" et masquables via le toggle "Cacher les suivis automatiques".
     *
     * @return array<SuiviCategory>
     */
    public static function automaticCategories(): array
    {
        return [
            // Crons / système
            self::INJONCTION_BAILLEUR_RAPPEL_REPONSE_BAILLEUR,
            self::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER,
            self::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS,
            self::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR,
            self::INJONCTION_BAILLEUR_EXPIREE,
            self::INJONCTION_BAILLEUR_RELANCE_USAGER_CLOTURE,
            self::INJONCTION_BAILLEUR_CLOTURE_SANS_ACTIVITE,
            self::ASK_FEEDBACK_SENT,
            self::INTERVENTION_PLANNED_REMINDER,
            self::INTERVENTION_IS_REQUIRED,
            self::SIGNALEMENT_STATUS_IS_SYNCHRO,
            // Actions d'un agent
            self::SIGNALEMENT_IS_ACTIVE,
            self::SIGNALEMENT_IS_REFUSED,
            self::SIGNALEMENT_IS_REOPENED,
            self::SIGNALEMENT_EDITED_BO,
            self::NEW_DOCUMENT,
            self::DOCUMENT_DELETED_BY_PARTNER,
            self::AFFECTATION_IS_REFUSED,
            self::AFFECTATION_IS_ACCEPTED,
            self::INTERVENTION_IS_ABORTED,
            self::INTERVENTION_IS_CANCELED,
            self::INTERVENTION_IS_DONE,
            self::INTERVENTION_IS_CREATED,
            self::INTERVENTION_CONTROLE_IS_DONE,
            self::INTERVENTION_CONTROLE_IS_CREATED,
            self::INTERVENTION_ARRETE_IS_CREATED,
            self::INTERVENTION_IS_RESCHEDULED,
            self::INTERVENTION_CONTROLE_IS_RESCHEDULED,
            self::INTERVENTION_ARRETE_IS_RESCHEDULED,
            self::ASK_DOCUMENT,
            self::ADD_OR_EDIT_PROCEDURE_ENGAGEE,
            self::DELETE_PROCEDURE_ENGAGEE,
            // Actions du bailleur
            self::SIGNALEMENT_IS_INJONCTION,
            self::INJONCTION_BAILLEUR_REPONSE_OUI,
            self::INJONCTION_BAILLEUR_REPONSE_OUI_AVEC_AIDE,
            self::INJONCTION_BAILLEUR_REPONSE_OUI_DEMARCHES_COMMENCEES,
            self::INJONCTION_BAILLEUR_REPONSE_NON,
            self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR,
            self::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR,
            self::INJONCTION_BAILLEUR_LOGIN_BAILLEUR,
        ];
    }

    /** @return array<SuiviCategory> */
    public static function injonctionBailleurCategories(): array
    {
        return [
            self::SIGNALEMENT_IS_INJONCTION,
            self::INJONCTION_BAILLEUR_REPONSE_OUI,
            self::INJONCTION_BAILLEUR_REPONSE_OUI_AVEC_AIDE,
            self::INJONCTION_BAILLEUR_REPONSE_OUI_DEMARCHES_COMMENCEES,
            self::INJONCTION_BAILLEUR_REPONSE_NON,
            self::INJONCTION_BAILLEUR_REPONSE_COMMENTAIRE,
            self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_ADMIN,
            self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_USAGER,
            self::INJONCTION_BAILLEUR_CLOTURE_PAR_USAGER,
            self::INJONCTION_BAILLEUR_CLOTURE_PAR_ADMIN,
            self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR,
            self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR_COMMENTAIRE,
            self::INJONCTION_BAILLEUR_EXPIREE,
            self::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER,
            self::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS,
            self::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR,
            self::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR,
            self::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR_COMMENTAIRE,
            self::INJONCTION_BAILLEUR_LOGIN_BAILLEUR,
            self::INJONCTION_BAILLEUR_RELANCE_USAGER_CLOTURE,
            self::INJONCTION_BAILLEUR_CLOTURE_SANS_ACTIVITE,
        ];
    }

    /** @return array<SuiviCategory> */
    public static function injonctionBailleurReponseCategories(): array
    {
        return [
            self::INJONCTION_BAILLEUR_REPONSE_OUI,
            self::INJONCTION_BAILLEUR_REPONSE_OUI_AVEC_AIDE,
            self::INJONCTION_BAILLEUR_REPONSE_OUI_DEMARCHES_COMMENCEES,
            self::INJONCTION_BAILLEUR_REPONSE_NON,
        ];
    }

    /**
     * Rappels de suivi des travaux envoyés à l'usager (classique et « 2 mois »).
     *
     * @return array<SuiviCategory>
     */
    public static function injonctionReminderUsagerCategories(): array
    {
        return [
            self::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER,
            self::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS,
        ];
    }

    public static function getSuiviTypeForSuiviCategory(SuiviCategory $category): int
    {
        switch ($category) {
            case self::INJONCTION_BAILLEUR_RAPPEL_REPONSE_BAILLEUR:
            case self::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER:
            case self::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS:
            case self::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR:
            case self::INJONCTION_BAILLEUR_EXPIREE:
            case self::SIGNALEMENT_IS_ACTIVE:
            case self::SIGNALEMENT_IS_REFUSED:
            case self::SIGNALEMENT_IS_REOPENED:
            case self::SIGNALEMENT_EDITED_BO:
            case self::NEW_DOCUMENT:
            case self::DOCUMENT_DELETED_BY_PARTNER:
            case self::AFFECTATION_IS_REFUSED:
            case self::AFFECTATION_IS_ACCEPTED:
            case self::INTERVENTION_IS_ABORTED:
            case self::INTERVENTION_IS_CANCELED:
            case self::INTERVENTION_IS_DONE:
            case self::INTERVENTION_IS_CREATED:
            case self::INTERVENTION_CONTROLE_IS_DONE:
            case self::INTERVENTION_CONTROLE_IS_CREATED:
            case self::INTERVENTION_ARRETE_IS_CREATED:
            case self::INTERVENTION_IS_RESCHEDULED:
            case self::INTERVENTION_CONTROLE_IS_RESCHEDULED:
            case self::INTERVENTION_ARRETE_IS_RESCHEDULED:
            case self::ADD_OR_EDIT_PROCEDURE_ENGAGEE:
            case self::DELETE_PROCEDURE_ENGAGEE:
            case self::SIGNALEMENT_IS_INJONCTION:
            case self::INJONCTION_BAILLEUR_REPONSE_OUI:
            case self::INJONCTION_BAILLEUR_REPONSE_OUI_AVEC_AIDE:
            case self::INJONCTION_BAILLEUR_REPONSE_OUI_DEMARCHES_COMMENCEES:
            case self::INJONCTION_BAILLEUR_REPONSE_NON:
            case self::INJONCTION_BAILLEUR_REPONSE_COMMENTAIRE:
            case self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR:
            case self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_BAILLEUR_COMMENTAIRE:
            case self::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR:
            case self::INJONCTION_BAILLEUR_DEMANDE_CLOTURE_PAR_BAILLEUR_COMMENTAIRE:
            case self::INJONCTION_BAILLEUR_RELANCE_USAGER_CLOTURE:
            case self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_ADMIN:
            case self::ASK_DOCUMENT:
            case self::INJONCTION_BAILLEUR_CLOTURE_SANS_ACTIVITE:
                return Suivi::TYPE_AUTO;
            case self::ASK_FEEDBACK_SENT:
            case self::INTERVENTION_PLANNED_REMINDER:
            case self::INTERVENTION_IS_REQUIRED:
            case self::SIGNALEMENT_STATUS_IS_SYNCHRO:
            case self::INJONCTION_BAILLEUR_LOGIN_BAILLEUR:
                return Suivi::TYPE_TECHNICAL;
            case self::SIGNALEMENT_EDITED_FO:
            case self::MESSAGE_USAGER:
            case self::MESSAGE_USAGER_TRAVAUX_MISE_EN_CONFORMITE:
            case self::INJONCTION_BAILLEUR_CLOTURE_PAR_USAGER:
            case self::DEMANDE_ABANDON_PROCEDURE:
            case self::DEMANDE_POURSUITE_PROCEDURE:
            case self::INJONCTION_BAILLEUR_BASCULE_PROCEDURE_PAR_USAGER:
            case self::MESSAGE_BAILLEUR:
                return Suivi::TYPE_USAGER;
            case self::MESSAGE_USAGER_POST_CLOTURE:
                return Suivi::TYPE_USAGER_POST_CLOTURE;
            case self::MESSAGE_PARTNER:
            case self::AFFECTATION_IS_CLOSED:
            case self::SIGNALEMENT_IS_CLOSED:
            case self::MESSAGE_ESABORA_SCHS:
            case self::INJONCTION_BAILLEUR_CLOTURE_PAR_ADMIN:
            case self::INTERVENTION_HAS_CONCLUSION:
            case self::INTERVENTION_HAS_CONCLUSION_EDITED:
                return Suivi::TYPE_PARTNER;
            default:
                throw new \LogicException(sprintf('La catégorie de suivi %s n\'a pas de type de suivi défini.', $category->name));
        }
    }

    /** @return array<SuiviCategory> */
    public static function getSuiviTypeActivitePartenaire(): array
    {
        return [
            SuiviCategory::MESSAGE_PARTNER,
            SuiviCategory::SIGNALEMENT_EDITED_BO,
            SuiviCategory::SIGNALEMENT_IS_ACTIVE,
            SuiviCategory::SIGNALEMENT_IS_REOPENED,
            SuiviCategory::INTERVENTION_IS_CREATED,
            SuiviCategory::INTERVENTION_IS_CANCELED,
            SuiviCategory::INTERVENTION_IS_ABORTED,
            SuiviCategory::INTERVENTION_HAS_CONCLUSION,
            SuiviCategory::INTERVENTION_HAS_CONCLUSION_EDITED,
            SuiviCategory::INTERVENTION_IS_RESCHEDULED,
            SuiviCategory::INTERVENTION_IS_DONE,
            SuiviCategory::INTERVENTION_CONTROLE_IS_CREATED,
            SuiviCategory::INTERVENTION_CONTROLE_IS_RESCHEDULED,
            SuiviCategory::INTERVENTION_CONTROLE_IS_DONE,
            SuiviCategory::INTERVENTION_ARRETE_IS_CREATED,
            SuiviCategory::INTERVENTION_ARRETE_IS_RESCHEDULED,
            SuiviCategory::NEW_DOCUMENT,
            SuiviCategory::AFFECTATION_IS_CLOSED,
        ];
    }

    /** @return array<SuiviCategory> */
    public static function getSuiviTypeActiviteUsager(): array
    {
        return [
            SuiviCategory::MESSAGE_USAGER_POST_CLOTURE,
            SuiviCategory::MESSAGE_USAGER_TRAVAUX_MISE_EN_CONFORMITE,
            SuiviCategory::MESSAGE_USAGER,
        ];
    }
}
