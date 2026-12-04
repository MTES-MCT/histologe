<?php

namespace App\Service\Notification;

use App\Entity\Affectation;
use App\Entity\Enum\AffectationStatus;
use App\Entity\Enum\NotificationType;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Enum\UserStatus;
use App\Entity\Partner;
use App\Entity\Signalement;
use App\Entity\Suivi;
use App\Entity\Territory;
use App\Entity\User;
use App\Entity\UserSignalementSubscription;
use App\Factory\NotificationFactory;
use App\Repository\UserRepository;
use App\Repository\UserSignalementSubscriptionRepository;
use App\Service\InjonctionBailleur\CourrierBailleurGenerator;
use App\Service\Mailer\NotificationMail;
use App\Service\Mailer\NotificationMailerRegistry;
use App\Service\Mailer\NotificationMailerType;
use App\Service\Signalement\Suivi\SuiviMentionExtractor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

class NotificationAndMailSender
{
    private ?Signalement $signalement = null;
    private ?Suivi $suivi = null;
    private ?Affectation $affectation = null;
    private ?User $user = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly NotificationFactory $notificationFactory,
        private readonly NotificationMailerRegistry $notificationMailerRegistry,
        private readonly Security $security,
        private readonly CourrierBailleurGenerator $courrierBailleurGenerator,
        private readonly UserSignalementSubscriptionRepository $userSignalementSubscriptionRepository,
        private readonly SuiviMentionExtractor $suiviMentionExtractor,
    ) {
        $this->suivi = null;
        $user = $this->security->getUser();
        if ($user instanceof User) {
            $this->user = $user;
        }
    }

    public function sendNewSignalement(Signalement $signalement): void
    {
        $mailerType = NotificationMailerType::TYPE_SIGNALEMENT_NEW;
        $this->signalement = $signalement;
        $territory = $this->signalement->getAddress()->getTerritory();
        $recipients = $this->getRecipientsAdmin($territory);
        $this->sendMail($recipients, $mailerType);
        $this->createInAppNotifications(recipients: $recipients, type: NotificationType::NOUVEAU_SIGNALEMENT, signalement: $signalement);
    }

    public function sendNewSignalementInjonction(Signalement $signalement): void
    {
        $mailerType = NotificationMailerType::TYPE_CONFIRM_INJONCTION_TO_BAILLEUR;
        $this->signalement = $signalement;
        $mailProprio = $signalement->getMailProprio();

        if ($mailProprio) {
            $pdfContent = $this->courrierBailleurGenerator->generate($signalement);

            $this->notificationMailerRegistry->send(
                new NotificationMail(
                    type: $mailerType,
                    to: $mailProprio,
                    territory: $this->signalement->getAddress()->getTerritory(),
                    signalement: $this->signalement,
                    attachment: $pdfContent,
                    isReminder: true,
                )
            );
        }
    }

    public function sendUsagerCloseInjonctionToBailleur(Signalement $signalement, ?string $motifCloture = null): void
    {
        $mailerType = NotificationMailerType::TYPE_USAGER_CLOSE_INJONCTION_TO_BAILLEUR;
        $this->signalement = $signalement;
        $mailProprio = $signalement->getMailProprio();

        if ($mailProprio) {
            $this->notificationMailerRegistry->send(
                new NotificationMail(
                    type: $mailerType,
                    to: $mailProprio,
                    territory: $this->signalement->getAddress()->getTerritory(),
                    signalement: $this->signalement,
                    isReminder: true,
                    params: ['motif_cloture' => $motifCloture]
                )
            );
        }
    }

    public function sendNewAffectation(Affectation $affectation): void
    {
        $mailerType = NotificationMailerType::TYPE_AFFECTATION_NEW;
        $this->affectation = $affectation;
        $this->signalement = $affectation->getSignalement();
        $recipients = $this->getRecipientsPartner($affectation->getPartner());
        $this->sendMail($recipients, $mailerType);
        $this->createInAppNotifications(recipients: $recipients, type: NotificationType::NOUVELLE_AFFECTATION, affectation: $affectation);
    }

    /**
     * Affectation en masse : une notification in-app par affectation (comme sendNewAffectation)
     * mais un seul mail récapitulatif au partenaire.
     *
     * @param array<Affectation> $affectations
     */
    public function sendMassAffectation(Partner $partner, array $affectations): void
    {
        if (empty($affectations)) {
            return;
        }
        // Le service est réutilisé d'un message à l'autre dans le worker : on repart d'un état propre.
        // isUserNotified() exige qu'une affectation soit renseignée.
        $this->suivi = null;
        $this->affectation = $affectations[array_key_first($affectations)];
        $this->signalement = $this->affectation->getSignalement();
        $recipients = $this->getRecipientsPartner($partner);

        $signalements = [];
        foreach ($affectations as $affectation) {
            $this->createInAppNotifications(
                recipients: $recipients,
                type: NotificationType::NOUVELLE_AFFECTATION,
                affectation: $affectation
            );
            $signalements[] = [
                'reference' => $affectation->getSignalement()->getReference(),
                'uuid' => $affectation->getSignalement()->getUuid(),
            ];
        }

        $recipientsEmails = $this->getRecipientsFilteredEmail($recipients);
        if (empty($recipientsEmails)) {
            return;
        }
        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_MASS_AFFECTATION_TO_PARTNER,
                to: $recipientsEmails,
                territory: $partner->getTerritory(),
                isRecipientVisible: false,
                params: ['signalements' => $signalements],
            )
        );
    }

    public function sendNewSubscription(UserSignalementSubscription $subscription, Affectation $affectation): void
    {
        if ($subscription->getUser() !== $subscription->getCreatedBy()) {
            $currentUser = $subscription->getCreatedBy();
            $this->signalement = $affectation->getSignalement();
            $description = sprintf(
                '%s vous a attribué le dossier #%s. Vous recevrez les mises à jour pour ce dossier.',
                $currentUser->getNomComplet(),
                $this->signalement->getReference()
            );
            $recipients = new ArrayCollection();
            $recipients->add($subscription->getUser());
            // pas d'email unitaire pour ce type de notification (notification email uniquement pour les agents ayant l'option isMailingSummary)
            $this->createInAppNotifications(
                recipients: $recipients,
                type: NotificationType::NOUVEL_ABONNEMENT,
                affectation: $affectation,
                description: $description
            );
        }
    }

    public function sendAffectationClosed(Affectation $affectation): void
    {
        $mailerType = NotificationMailerType::TYPE_SIGNALEMENT_CLOSED_TO_PARTNER;
        $this->affectation = $affectation;
        $this->signalement = $affectation->getSignalement();
        $userList = $this->userRepository->findUsersSubscribedToSignalement($this->signalement);

        $recipients = new ArrayCollection($userList);
        $this->sendMail($recipients, $mailerType);
        $this->createInAppNotifications(recipients: $recipients, type: NotificationType::CLOTURE_PARTENAIRE, affectation: $affectation);
    }

    public function sendNewSuiviToAdminsAndPartners(Suivi $suivi, bool $sendEmail): void
    {
        $mailerType = $sendEmail ? NotificationMailerType::TYPE_NEW_COMMENT_BACK : null;
        $this->suivi = $suivi;
        $this->signalement = $suivi->getSignalement();
        $mentionedPartners = $this->suiviMentionExtractor->extract($suivi);
        $userList = $this->userRepository->findUsersSubscribedToSignalement($this->signalement);
        if (empty($mentionedPartners)) {
            $adminList = $this->userRepository->findActiveAdmins();
            $partnerList = $this->getPartnersWithEmailNotifiable(isFilteredAffectationStatus: true);
            $recipients = new ArrayCollection(array_merge($userList, $adminList, $partnerList));
            $description = null;
            $notificationType = NotificationType::NOUVEAU_SUIVI;
        } else {
            $recipients = new ArrayCollection();
            $rtAndSa = [];
            foreach ($userList as $user) {
                $isInPartners = false;
                foreach ($mentionedPartners as $partner) {
                    if ($user->hasPartner($partner)) {
                        $isInPartners = true;
                        $recipients->add($user);
                        break;
                    }
                }
                if (!$isInPartners && ($user->isTerritoryAdmin() || $user->isSuperAdmin())) {
                    $rtAndSa[] = $user;
                }
            }
            $adminList = $this->userRepository->findActiveAdmins();
            $recipientsRtAndSa = new ArrayCollection(array_merge($rtAndSa, $adminList));
            if (!$recipientsRtAndSa->isEmpty()) {
                $this->sendMail($recipientsRtAndSa, $mailerType, $suivi);
                $this->createInAppNotifications(recipients: $recipientsRtAndSa, type: NotificationType::NOUVEAU_SUIVI, suivi: $suivi);
            }
            $notificationType = NotificationType::NOUVELLE_MENTION;

            $description = sprintf(
                '%s - %s vous a mentionné dans un suivi sur le dossier #%s.',
                $suivi->getCreatedBy()?->getNomComplet(),
                $suivi->getPartner()?->getNom(),
                $this->signalement->getReference()
            );
        }
        $this->sendMail($recipients, $mailerType, $suivi);
        $this->createInAppNotifications(recipients: $recipients, type: $notificationType, suivi: $suivi, description: $description);
    }

    public function sendDemandeAbandonProcedureToAdminsAndPartners(Suivi $suivi): void
    {
        $this->suivi = $suivi;
        $this->signalement = $suivi->getSignalement();

        $userList = $this->userRepository->findUsersSubscribedToSignalement($this->signalement);
        $adminList = $this->userRepository->findActiveAdmins();
        $partnerList = $this->getPartnersWithEmailNotifiable(isFilteredAffectationStatus: true);
        $recipients = new ArrayCollection(array_merge($userList, $adminList, $partnerList));

        $this->sendMail($recipients, NotificationMailerType::TYPE_DEMANDE_ABANDON_PROCEDURE_TO_ADMIN);
        $this->createInAppNotifications(recipients: $recipients, type: NotificationType::DEMANDE_ABANDON_PROCEDURE, suivi: $suivi);
    }

    public function sendNewSuiviToUsagers(Suivi $suivi): void
    {
        $this->suivi = $suivi;
        $this->signalement = $suivi->getSignalement();
        $this->sendMailToUsagers(NotificationMailerType::TYPE_NEW_COMMENT_FRONT_TO_USAGER);
    }

    public function sendInjonctionReminder2MonthsToUsagers(Suivi $suivi): void
    {
        $this->suivi = $suivi;
        $this->signalement = $suivi->getSignalement();
        $this->sendMailToUsagers(NotificationMailerType::TYPE_INJONCTION_REMINDER_2_MONTHS_TO_USAGER);
    }

    public function sendNewSuiviToBailleur(Suivi $suivi): void
    {
        $this->suivi = $suivi;
        $this->signalement = $suivi->getSignalement();
        $this->sendMailToBailleur();
    }

    public function sendDemandeAbandonProcedureToUsager(Suivi $suivi): void
    {
        $this->suivi = $suivi;
        $this->signalement = $suivi->getSignalement();
        if ($this->suivi->getCreatedBy()) {
            $this->notificationMailerRegistry->send(
                new NotificationMail(
                    type: NotificationMailerType::TYPE_DEMANDE_ABANDON_PROCEDURE_TO_USAGER,
                    // TODO : #6778 il faudrait utilise l'email enregistré dasn le signalement (mais il faut pouvoir déterminer le type d'usager connecté)
                    to: $this->suivi->getCreatedBy()->getEmail(),
                    territory: $this->signalement->getAddress()->getTerritory(),
                    signalement: $this->signalement,
                    suivi: $this->suivi,
                    motif: null,
                )
            );
        }

        if ($this->signalement->isTiersDeclarant()) {
            $recipients = new ArrayCollection($this->signalement->getMailUsagers());
            if (!$recipients->isEmpty()) {
                $recipients->removeElement($this->suivi->getCreatedBy()?->getEmail());
                foreach ($recipients as $recipient) {
                    $this->notificationMailerRegistry->send(
                        new NotificationMail(
                            type: NotificationMailerType::TYPE_DEMANDE_ABANDON_PROCEDURE_TO_OTHER_USAGER,
                            to: $recipient,
                            territory: $this->signalement->getAddress()->getTerritory(),
                            signalement: $this->signalement,
                            suivi: $this->suivi,
                            motif: null,
                            params: ['demandeur_abandon' => $this->suivi->getCreatedBy()?->getNomComplet()]
                        )
                    );
                }
            }
        }
    }

    public function sendSignalementIsAcceptedToUsager(Suivi $suivi): void
    {
        $this->suivi = $suivi;
        $this->signalement = $suivi->getSignalement();
        $this->sendMailToUsagers(NotificationMailerType::TYPE_SIGNALEMENT_VALIDATION_TO_USAGER);
    }

    public function sendSignalementIsRefusedToUsager(Suivi $suivi, string $motif): void
    {
        $this->suivi = $suivi;
        $this->signalement = $suivi->getSignalement();
        $this->sendMailToUsagers(NotificationMailerType::TYPE_SIGNALEMENT_REFUSAL_TO_USAGER, $motif);
    }

    public function sendSignalementIsClosedToUsager(Suivi $suivi): void
    {
        $this->suivi = $suivi;
        $this->signalement = $suivi->getSignalement();
        $this->sendMailToUsagers(NotificationMailerType::TYPE_SIGNALEMENT_CLOSED_TO_USAGER);
    }

    public function sendSignalementIsClosedToPartners(Suivi $suivi): void
    {
        $this->suivi = $suivi;
        $this->signalement = $this->suivi->getSignalement();
        $userList = $this->userRepository->findUsersSubscribedToSignalement($this->signalement);
        $adminList = $this->userRepository->findActiveAdmins();
        $partnerList = $this->getPartnersWithEmailNotifiable(isFilteredAffectationStatus: false);
        $recipients = new ArrayCollection(array_merge($userList, $adminList, $partnerList));

        $this->sendMail($recipients, NotificationMailerType::TYPE_SIGNALEMENT_CLOSED_TO_PARTNERS);
        $this->createInAppNotifications(recipients: $recipients, type: NotificationType::CLOTURE_SIGNALEMENT, suivi: $suivi);
    }

    /**
     * @param iterable<User|Partner> $recipients
     */
    private function createInAppNotifications(
        iterable $recipients,
        NotificationType $type,
        ?Suivi $suivi = null,
        ?Affectation $affectation = null,
        ?Signalement $signalement = null,
        ?string $description = null,
    ): void {
        foreach ($recipients as $user) {
            if (!$user instanceof User) {
                continue;
            }
            if (in_array($type, [NotificationType::NOUVEAU_SUIVI, NotificationType::CLOTURE_SIGNALEMENT]) && $user === $suivi->getCreatedBy()) {
                continue;
            }
            $this->createInAppNotification(
                user: $user,
                type: $type,
                suivi: $suivi,
                affectation: $affectation,
                signalement: $signalement,
                description: $description
            );
        }
    }

    private function createInAppNotification(
        User $user,
        NotificationType $type,
        ?Suivi $suivi = null,
        ?Affectation $affectation = null,
        ?Signalement $signalement = null,
        ?string $description = null,
    ): void {
        if (NotificationType::NOUVEAU_SUIVI === $type) {
            if (SuiviCategory::SIGNALEMENT_IS_ACTIVE === $this->suivi->getCategory()) {
                return;
            }
        }
        $notification = $this->notificationFactory->createInstanceFrom(
            user: $user,
            type: $type,
            suivi: $suivi,
            affectation: $affectation,
            signalement: $signalement,
            description: $description
        );
        if ($affectation) {
            $this->entityManager->persist($affectation);
        }
        $this->entityManager->persist($notification);
    }

    private function sendMailToUsagers(NotificationMailerType $mailType, ?string $motif = null): void
    {
        if ($this->signalement->getIsLogementVacant()) {
            return;
        }
        $recipients = new ArrayCollection($this->signalement->getMailUsagers());
        if (!$recipients->isEmpty()) {
            $recipients->removeElement($this->suivi->getCreatedBy()?->getEmail());
            foreach ($recipients as $recipient) {
                if ($this->signalement->isTiersDeclarant() && $recipient === $this->signalement->getMailDeclarant()) {
                    if ($this->isAgentSubscribedToSignalement($recipient)) {
                        continue;
                    }
                }
                $this->notificationMailerRegistry->send(
                    new NotificationMail(
                        type: $mailType,
                        to: $recipient,
                        territory: $this->signalement->getAddress()->getTerritory(),
                        signalement: $this->signalement,
                        suivi: $this->suivi,
                        motif: $motif,
                    )
                );
            }
        }
    }

    private function sendMailToBailleur(): void
    {
        if ($this->signalement->getMailProprio()) {
            $this->notificationMailerRegistry->send(
                new NotificationMail(
                    type: NotificationMailerType::TYPE_NEW_COMMENT_FOR_BAILLEUR,
                    to: $this->signalement->getMailProprio(),
                    signalement: $this->signalement
                )
            );
        }
    }

    /**
     * @param ArrayCollection<int, mixed> $recipients
     */
    private function sendMail(ArrayCollection $recipients, ?NotificationMailerType $mailType, ?Suivi $suivi = null): void
    {
        if (!$recipients->isEmpty() && $mailType) {
            $recipientsEmails = $this->getRecipientsFilteredEmail($recipients, $suivi);

            if (!empty($recipientsEmails)) {
                $this->notificationMailerRegistry->send(
                    new NotificationMail(
                        type: $mailType,
                        to: $recipientsEmails,
                        territory: $this->signalement->getAddress()->getTerritory(),
                        signalement: $this->signalement,
                        suivi: $this->suivi,
                        isRecipientVisible: false,
                    )
                );
            }
        }
    }

    /**
     * @return ArrayCollection<int, User>
     */
    private function getRecipientsAdmin(?Territory $territory): ArrayCollection
    {
        $recipients = new ArrayCollection();

        $users = $this->userRepository->findActiveAdminsAndTerritoryAdmins($territory);

        foreach ($users as $user) {
            $recipients->add($user);
        }

        return $recipients;
    }

    /**
     * @return array<int, Partner>
     */
    private function getPartnersWithEmailNotifiable(bool $isFilteredAffectationStatus): array
    {
        $partners = [];
        foreach ($this->signalement->getAffectations() as $affectation) {
            if (!$isFilteredAffectationStatus || AffectationStatus::WAIT === $affectation->getStatut() || AffectationStatus::ACCEPTED === $affectation->getStatut()) {
                $partner = $affectation->getPartner();
                if ($partner->getEmail() && $partner->isEmailNotifiable() && !$partner->getIsArchive()) {
                    // on ne notifie pas l'email générique du partenaire si l'utilisateur courant en fait partie
                    if (!$this->user || !$this->user->hasPartner($partner)) {
                        $partners[] = $partner;
                    }
                }
            }
        }

        return $partners;
    }

    /**
     * @return ArrayCollection<int, User|Partner>
     */
    private function getRecipientsPartner(Partner $partner): ArrayCollection
    {
        $recipients = new ArrayCollection();
        if ($partner->getEmail() && $partner->isEmailNotifiable()) {
            // on ne notifie pas l'email générique du partenaire si l'utilisateur courant en fait partie
            if (!$this->user || !$this->user->hasPartner($partner)) {
                $recipients->add($partner);
            }
        }

        foreach ($partner->getUsers() as $user) {
            if ($this->isUserNotified($partner, $user)) {
                $recipients->add($user);
            }
        }

        return $recipients;
    }

    /**
     * @param ArrayCollection<int, mixed> $recipients
     *
     * @return array<int, string>
     */
    private function getRecipientsFilteredEmail(ArrayCollection $recipients, ?Suivi $suivi = null): array
    {
        $copyRecipients = clone $recipients;
        if ($this->user) {
            $copyRecipients->removeElement($this->user);
        } elseif ($suivi && $suivi->getCreatedBy()) {
            $copyRecipients->removeElement($suivi->getCreatedBy());
        }

        $recipientsEmails = [];
        foreach ($copyRecipients as $recipientUserOrPartner) {
            if ($recipientUserOrPartner instanceof User) {
                if (!$recipientUserOrPartner->getIsMailingActive()) {
                    continue;
                }
                if ($recipientUserOrPartner->getIsMailingSummary()) {
                    continue;
                }
            }
            if (null !== $recipientUserOrPartner->getEmail() && '' !== mb_trim($recipientUserOrPartner->getEmail())) {
                $recipientsEmails[] = $recipientUserOrPartner->getEmail();
            }
        }

        return array_unique($recipientsEmails);
    }

    private function isUserNotified(Partner $partner, User $user): bool
    {
        // To be notified
        // - the user must be active and not an admin
        // - if entity is Affectation
        // - if entity is Suivi: we check that the partner of the user is different from the partner of the user who created the suivi
        $suiviPartner = null;
        if (!empty($this->suivi)) {
            $suiviPartner = $this->suivi->getPartner();
        }

        return UserStatus::ACTIVE === $user->getStatut()
            && !$user->isSuperAdmin() && !$user->isTerritoryAdmin()
            && (!empty($this->affectation) || ($this->suivi->getCreatedBy() && $partner !== $suiviPartner));
    }

    public function createInAppUsagersNotifications(Suivi $suivi): void
    {
        $this->signalement = $suivi->getSignalement();
        $usagers = $this->signalement->getUsagers();
        $recipients = new ArrayCollection($usagers);
        $this->createInAppNotifications(recipients: $recipients, type: NotificationType::SUIVI_USAGER, suivi: $suivi);
    }

    public function sendReminderToBailleur(Signalement $signalement): void
    {
        if (empty($signalement->getMailProprio())) {
            return;
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_REMINDER_TO_BAILLEUR,
                to: $signalement->getMailProprio(),
                territory: $signalement->getAddress()->getTerritory(),
                signalement: $signalement,
                isRecipientVisible: false,
            )
        );
    }

    public function sendReminderClotureToUsager(Signalement $signalement): void
    {
        if (empty($signalement->getMailOccupant())) {
            return;
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_REMINDER_CLOTURE_TO_USAGER,
                to: $signalement->getMailOccupant(),
                territory: $signalement->getAddress()->getTerritory(),
                signalement: $signalement,
                isRecipientVisible: true,
            )
        );
    }

    public function sendReminderClotureAndCloseToUsager(Signalement $signalement): void
    {
        if (empty($signalement->getMailOccupant())) {
            return;
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_REMINDER_CLOTURE_AND_CLOSE_TO_USAGER,
                to: $signalement->getMailOccupant(),
                territory: $signalement->getAddress()->getTerritory(),
                signalement: $signalement,
                isRecipientVisible: true,
            )
        );
    }

    public function sendReminderClotureAndCloseToBailleur(Signalement $signalement): void
    {
        if (empty($signalement->getMailProprio())) {
            return;
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_REMINDER_CLOTURE_AND_CLOSE_TO_BAILLEUR,
                to: $signalement->getMailProprio(),
                territory: $signalement->getAddress()->getTerritory(),
                signalement: $signalement,
                isRecipientVisible: true,
            )
        );
    }

    public function sendBailleurAskForClotureToUsager(Signalement $signalement): void
    {
        if (empty($signalement->getMailOccupant())) {
            return;
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_BAILLEUR_CLOSE_INJONCTION_TO_USAGER,
                to: $signalement->getMailOccupant(),
                territory: $signalement->getAddress()->getTerritory(),
                signalement: $signalement,
                isRecipientVisible: true,
            )
        );
    }

    public function sendSignalementClosedToBailleurAndUsager(Signalement $signalement): void
    {
        if (!empty($signalement->getMailProprio())) {
            $this->notificationMailerRegistry->send(
                new NotificationMail(
                    type: NotificationMailerType::TYPE_SIGNALEMENT_INJONCTION_CLOSED_TO_BAILLEUR,
                    to: $signalement->getMailProprio(),
                    territory: $signalement->getAddress()->getTerritory(),
                    signalement: $signalement,
                    isRecipientVisible: false,
                )
            );
        }
        if (!empty($signalement->getMailOccupant())) {
            $this->notificationMailerRegistry->send(
                new NotificationMail(
                    type: NotificationMailerType::TYPE_SIGNALEMENT_INJONCTION_CLOSED_TO_USAGER,
                    to: $signalement->getMailOccupant(),
                    territory: $signalement->getAddress()->getTerritory(),
                    signalement: $signalement,
                    isRecipientVisible: false,
                )
            );
        }
    }

    private function isAgentSubscribedToSignalement(string $recipient): bool
    {
        $agent = $this->userRepository->findAgentByEmail(
            email: $recipient,
            userStatus: UserStatus::ACTIVE,
            acceptRoleApi: false
        );

        if (!$agent) {
            return false;
        }

        return null !== $this->userSignalementSubscriptionRepository->findOneBy([
            'user' => $agent,
            'signalement' => $this->signalement,
        ]);
    }
}
