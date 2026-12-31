<?php

namespace App\Command\Cron;

use App\Entity\Enum\MotifCloture;
use App\Entity\Enum\SuiviCategory;
use App\Entity\User;
use App\Manager\AffectationManager;
use App\Manager\SignalementManager;
use App\Manager\SuiviManager;
use App\Repository\SignalementRepository;
use App\Repository\UserRepository;
use App\Service\Mailer\NotificationMail;
use App\Service\Mailer\NotificationMailerRegistry;
use App\Service\Mailer\NotificationMailerType;
use App\Service\Notification\NotificationAndMailSender;
use App\Service\Signalement\Suivi\SuiviDescriptionHelper;
use App\Service\Signalement\Suivi\SuiviDescriptionVariant;
use App\Service\Signalement\Suivi\SuiviRecipient;
use App\Utils\DateHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface;

#[AsCommand(
    name: 'app:remind-injonction-signalement',
    description: 'Every month, remind bailleurs and usagers to give news about injonction signalements')]
class RemindInjonctionSignalementCommand extends AbstractCronCommand
{
    private User $adminUser;

    public function __construct(
        private readonly ParameterBagInterface $parameterBag,
        private readonly SignalementRepository $signalementRepository,
        private readonly SuiviManager $suiviManager,
        #[Autowire(env: 'INJONCTION_REMINDER_THRESHOLD')]
        private readonly string $reminderSuiviTravauxThreshold,
        #[Autowire(env: 'INJONCTION_ANSWER_BAILLEUR_THRESHOLD')]
        private readonly string $answerBailleurThreshold,
        #[Autowire(env: 'INJONCTION_USAGER_CLOTURE_THRESHOLD')]
        private readonly string $usagerClotureThreshold,
        private readonly ClockInterface $clock,
        private readonly NotificationAndMailSender $notificationAndMailSender,
        private readonly NotificationMailerRegistry $notificationMailerRegistry,
        private readonly EntityManagerInterface $entityManager,
        private readonly SignalementManager $signalementManager,
        private readonly AffectationManager $affectationManager,
        private readonly UserRepository $userRepository,
        private readonly SuiviDescriptionHelper $suiviDescriptionHelper,
    ) {
        parent::__construct($this->parameterBag);
    }

    /**
     * @throws \Exception
     * @throws ExceptionInterface
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->adminUser = $this->userRepository->findOneBy(['email' => $this->parameterBag->get('user_system_email')]);

        $this->remindAnswerBailleur($io, $output);
        $this->closeSignalementsWithoutSuiviTravaux($io, $output);
        $this->entityManager->flush();
        $this->remindSuiviTravaux($io, $output);
        $this->remindUsagerForCloture($io, $output);
        $this->remindUsagerForClotureAndClose($io, $output);
        $this->entityManager->flush();

        return Command::SUCCESS;
    }

    private function remindAnswerBailleur(SymfonyStyle $io, OutputInterface $output): void
    {
        $beforeDate = $this->clock->now()->modify('-'.$this->answerBailleurThreshold);
        $signalements = $this->signalementRepository->findInjonctionToRemindAnswerBailleur($beforeDate);
        foreach ($signalements as $signalement) {
            if (!empty($signalement->getMailProprio())) {
                $this->notificationAndMailSender->sendNewSignalementInjonction($signalement);
                $output->writeln(sprintf('#%s bailleur reminded to answer', $signalement->getUuid()));

                // Suivi pour tracer l'envoi
                $this->suiviManager->createSuivi(
                    signalement: $signalement,
                    description: '',
                    category: SuiviCategory::INJONCTION_BAILLEUR_RAPPEL_REPONSE_BAILLEUR,
                );
            }
        }

        $feedbackMsg = '';
        $countSignalement = count($signalements);
        if (count($signalements) > 0) {
            $feedbackMsg = \sprintf(
                '%s rappels faits pour des signalements sans réponse bailleur.',
                $countSignalement
            );
            $io->success($feedbackMsg);
        } else {
            $feedbackMsg = 'Aucun rappel n\'a été envoyé pour les bailleurs.';
            $io->warning($feedbackMsg);
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_CRON,
                to: (string) $this->parameterBag->get('monitoring_email'),
                message: $feedbackMsg,
                cronLabel: 'rappel de réponse du bailleur en cours d\'injonction',
                cronCount: null,
            )
        );
    }

    private function remindSuiviTravaux(SymfonyStyle $io, OutputInterface $output): void
    {
        $beforeDate = $this->clock->now()->modify('-'.$this->reminderSuiviTravauxThreshold);
        $signalementsLastMessageBailleur = $this->signalementRepository->findInjonctionToRemind($beforeDate, 'bailleur');
        foreach ($signalementsLastMessageBailleur as $signalement) {
            if (!empty($signalement->getMailProprio())) {
                $this->notificationAndMailSender->sendReminderToBailleur($signalement);
            }

            $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: '',
                category: SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR,
            );

            $output->writeln(sprintf('#%s reminded', $signalement->getUuid()));
        }
        // Les deux listes sont récupérées avant de créer les suivis, pour éviter d'envoyer 2 rappels pour un même dossier
        $signalementsLastMessageUsager = $this->signalementRepository->findInjonctionToRemind($beforeDate, 'usager');
        $signalementsSecondReminderUsager = $this->signalementRepository->findInjonctionToRemind($beforeDate, 'usager', isUsagerSecondReminder: true);
        // Rappels mensuels aux usagers : création d'un suivi simple
        foreach ($signalementsLastMessageUsager as $signalement) {
            $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: '',
                category: SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER,
                isVisibleForUsager: true
            );

            $output->writeln(sprintf('#%s reminded', $signalement->getUuid()));
        }
        // Cas particulier : rappel aux usagers au bout de 2 mois : création d'un suivi spécifique (sans notification) + envoi d'un mail dédié
        foreach ($signalementsSecondReminderUsager as $signalement) {
            $suivi = $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: '',
                category: SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS,
                isVisibleForUsager: true,
                sendMail: false,
            );
            $this->notificationAndMailSender->sendInjonctionReminder2MonthsToUsagers($suivi);

            $output->writeln(sprintf('#%s reminded (2 months)', $signalement->getUuid()));
        }

        $feedbackMsg = '';
        $countSignalementLastMessageBailleur = count($signalementsLastMessageBailleur);
        if ($countSignalementLastMessageBailleur > 0) {
            $feedbackMsgBailleur = \sprintf(
                '%s rappels faits pour les bailleurs pour des signalements avec suivi travaux.',
                $countSignalementLastMessageBailleur
            );
            $io->success($feedbackMsgBailleur);
            $feedbackMsg = $feedbackMsgBailleur;
        }
        $countSignalementLastMessageUsager = count($signalementsLastMessageUsager);
        if ($countSignalementLastMessageUsager > 0) {
            $feedbackMsgUsager = \sprintf(
                '%s rappels faits pour les usagers pour des signalements avec suivi travaux.',
                $countSignalementLastMessageUsager
            );
            $io->success($feedbackMsgUsager);
            $feedbackMsg .= ' '.$feedbackMsgUsager;
        }
        $countSignalementSecondReminderUsager = count($signalementsSecondReminderUsager);
        if ($countSignalementSecondReminderUsager > 0) {
            $feedbackMsgSecondReminderUsager = \sprintf(
                '%s rappels "2 mois" faits pour les usagers pour des signalements avec suivi travaux.',
                $countSignalementSecondReminderUsager
            );
            $io->success($feedbackMsgSecondReminderUsager);
            $feedbackMsg .= ' '.$feedbackMsgSecondReminderUsager;
        }

        if (0 === $countSignalementLastMessageBailleur && 0 === $countSignalementLastMessageUsager && 0 === $countSignalementSecondReminderUsager) {
            $feedbackMsg = 'Aucun rappel n\'a été envoyé pour le suivi.';
            $io->warning($feedbackMsg);
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_CRON,
                to: (string) $this->parameterBag->get('monitoring_email'),
                message: $feedbackMsg,
                cronLabel: 'rappel de mise à jour en cours d\'injonction',
                cronCount: null,
            )
        );
    }

    private function remindUsagerForCloture(SymfonyStyle $io, OutputInterface $output): void
    {
        // Si le bailleur a demandé la clôture et que 15 jours plus tard il n'y a pas de réponse usager,
        // on relance le déclarant (mail template 318) + suivi automatique dédié.
        $beforeDate = $this->clock->now()->modify('-'.$this->usagerClotureThreshold);
        $signalements = $this->signalementRepository->findInjonctionClotureBailleurToRemindUsager($beforeDate);
        $usagerClotureThresholdFR = DateHelper::translateDurationThresholdToFrench($this->usagerClotureThreshold);
        foreach ($signalements as $signalement) {
            if (!empty($signalement->getMailOccupant())) {
                $this->notificationAndMailSender->sendReminderClotureToUsager($signalement);
            }

            $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: $this->suiviDescriptionHelper->buildDescriptionForCreation(
                    SuiviCategory::INJONCTION_BAILLEUR_RELANCE_USAGER_CLOTURE,
                    ['threshold' => $usagerClotureThresholdFR]
                ),
                category: SuiviCategory::INJONCTION_BAILLEUR_RELANCE_USAGER_CLOTURE,
                sendMail: false,
            );

            $output->writeln(sprintf('#%s reminded', $signalement->getUuid()));
        }

        $countSignalements = count($signalements);
        if ($countSignalements > 0) {
            $feedbackMsgBailleur = \sprintf(
                '%s rappels envoyés à l\'usager suite à une demande de clôture par le bailleur au bout de %s.',
                $countSignalements,
                $usagerClotureThresholdFR
            );
            $io->success($feedbackMsgBailleur);
            $feedbackMsg = $feedbackMsgBailleur;
        } else {
            $feedbackMsg = 'Aucun rappel n\'a été envoyé pour l\'usager suite à une demande de clôture par le bailleur au bout de '.$usagerClotureThresholdFR.'.';
            $io->warning($feedbackMsg);
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_CRON,
                to: (string) $this->parameterBag->get('monitoring_email'),
                message: $feedbackMsg,
                cronLabel: 'rappel usager suite demande de cloture par bailleur au bout de '.$usagerClotureThresholdFR,
                cronCount: null,
            )
        );
    }

    private function remindUsagerForClotureAndClose(SymfonyStyle $io, OutputInterface $output): void
    {
        // Si la relance de clôture a été envoyée à l'usager et que, 15 jours plus tard, il n'y a toujours
        // pas de réponse, on clôture le dossier (motif Résolution), et on notifie l'usager (template 320)
        // et le bailleur (template 319).
        $beforeDate = $this->clock->now()->modify('-'.$this->usagerClotureThreshold);
        $signalements = $this->signalementRepository->findInjonctionClotureBailleurToClose($beforeDate);
        $usagerClotureThresholdFR = DateHelper::translateDurationThresholdToFrench($this->usagerClotureThreshold);
        $closeDescription = $this->suiviDescriptionHelper->buildDescriptionForCreation(
            SuiviCategory::SIGNALEMENT_IS_CLOSED,
            variant: SuiviDescriptionVariant::CLOTURE_AUTOMATIQUE_INJONCTION,
        );
        foreach ($signalements as $signalement) {
            if (!empty($signalement->getMailOccupant())) {
                $this->notificationAndMailSender->sendReminderClotureAndCloseToUsager($signalement);
            }
            if (!empty($signalement->getMailProprio())) {
                $this->notificationAndMailSender->sendReminderClotureAndCloseToBailleur($signalement);
            }

            $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: $closeDescription,
                category: SuiviCategory::SIGNALEMENT_IS_CLOSED,
                user: $this->adminUser,
                isVisibleForUsager: true,
                isVisibleForBailleur: true,
                sendMail: false,
            );

            // On clôture le signalement
            $this->signalementManager->closeInjonction(
                signalement: $signalement,
                closedBy: $this->adminUser,
                motifCloture: MotifCloture::TRAVAUX_FAITS_OU_EN_COURS,
                description: $closeDescription,
            );
            $this->affectationManager->closeBySignalement(
                signalement: $signalement,
                motif: MotifCloture::TRAVAUX_FAITS_OU_EN_COURS,
                user: $this->adminUser,
                partner: null,
            );

            $output->writeln(sprintf('#%s closed', $signalement->getUuid()));
        }

        $countSignalements = count($signalements);
        if ($countSignalements > 0) {
            $feedbackMsgBailleur = \sprintf(
                '%s rappels envoyés à l\'usager et au bailleur suite à une relance de clôture restée sans réponse depuis %s.',
                $countSignalements,
                $usagerClotureThresholdFR
            );
            $io->success($feedbackMsgBailleur);
            $feedbackMsg = $feedbackMsgBailleur;
        } else {
            $feedbackMsg = 'Aucun rappel n\'a été envoyé pour l\'usager ou le bailleur suite à une relance de clôture restée sans réponse depuis '.$usagerClotureThresholdFR.'.';
            $io->warning($feedbackMsg);
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_CRON,
                to: (string) $this->parameterBag->get('monitoring_email'),
                message: $feedbackMsg,
                cronLabel: 'rappel usager et bailleur suite à une relance de clôture restée sans réponse depuis '.$usagerClotureThresholdFR,
                cronCount: null,
            )
        );
    }

    private function closeSignalementsWithoutSuiviTravaux(SymfonyStyle $io, OutputInterface $output): void
    {
        $beforeDate = $this->clock->now()->modify('-'.$this->reminderSuiviTravauxThreshold); // 1 MOIS
        $signalements = $this->signalementRepository->findInjonctionToCloseWithoutActivity($beforeDate);
        $comCloture = (string) $this->suiviDescriptionHelper->getDisplayDescription(SuiviCategory::INJONCTION_BAILLEUR_CLOTURE_SANS_ACTIVITE, SuiviRecipient::DEFAULT);
        foreach ($signalements as $signalement) {
            $this->notificationAndMailSender->sendSignalementClosedToBailleurAndUsager($signalement);
            $output->writeln(sprintf('#%s bailleur reminded to answer', $signalement->getUuid()));

            $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: '',
                isVisibleForBailleur: true,
                isVisibleForUsager: true,
                category: SuiviCategory::INJONCTION_BAILLEUR_CLOTURE_SANS_ACTIVITE,
                sendMail: false, // un mail perso est envoyé
            );

            // On clôture le signalement
            $this->signalementManager->closeInjonction(
                signalement: $signalement,
                closedBy: $this->adminUser,
                motifCloture: MotifCloture::ABANDON_DE_PROCEDURE_ABSENCE_DE_REPONSE,
                description: $comCloture,
            );
            $this->affectationManager->closeBySignalement(
                signalement: $signalement,
                motif: MotifCloture::ABANDON_DE_PROCEDURE_ABSENCE_DE_REPONSE,
                user: $this->adminUser,
                partner: null,
            );
        }

        $feedbackMsg = '';
        $countSignalement = count($signalements);
        if (count($signalements) > 0) {
            $feedbackMsg = \sprintf(
                '%s signalement clôturé pour absence de suivi de travaux.',
                $countSignalement
            );
            $io->success($feedbackMsg);
        } else {
            $feedbackMsg = 'Aucun signalement n\'a été clôturé pour absence de suivi de travaux.';
            $io->warning($feedbackMsg);
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_CRON,
                to: (string) $this->parameterBag->get('monitoring_email'),
                message: $feedbackMsg,
                cronLabel: 'signalement clôturé pour absence de suivi de travaux',
                cronCount: null,
            )
        );
    }
}
