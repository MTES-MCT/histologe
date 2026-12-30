<?php

namespace App\Command\Cron;

use App\Entity\Enum\SuiviCategory;
use App\Entity\JobEvent;
use App\Entity\Partner;
use App\Entity\User;
use App\Manager\AffectationManager;
use App\Manager\SuiviManager;
use App\Manager\UserSignalementSubscriptionManager;
use App\Repository\AffectationRepository;
use App\Repository\PartnerRepository;
use App\Repository\SignalementRepository;
use App\Repository\UserRepository;
use App\Service\Interconnection\Idoss\IdossService;
use App\Service\Mailer\NotificationMail;
use App\Service\Mailer\NotificationMailerRegistry;
use App\Service\Mailer\NotificationMailerType;
use App\Service\Signalement\Suivi\SuiviDescriptionHelper;
use App\Service\Signalement\Suivi\SuiviDescriptionVariant;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

#[AsCommand(
    name: 'app:sync-idoss',
    description: 'Update idoss status and upload files'
)]
class SynchronizeIdossCommand extends AbstractCronCommand
{
    private SymfonyStyle $io;
    /** @var array<string> */
    private array $errors = [];
    /** @var array<Partner> */
    private array $partners;
    private User $adminUser;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SignalementRepository $signalementRepository,
        private readonly AffectationRepository $affectationRepository,
        private readonly PartnerRepository $partnerRepository,
        private readonly UserRepository $userRepository,
        private readonly SuiviManager $suiviManager,
        private readonly NotificationMailerRegistry $notificationMailerRegistry,
        private readonly ParameterBagInterface $parameterBag,
        private readonly IdossService $idossService,
        private readonly UserSignalementSubscriptionManager $userSignalementSubscriptionManager,
        private readonly AffectationManager $affectationManager,
        private readonly SuiviDescriptionHelper $suiviDescriptionHelper,
    ) {
        parent::__construct($this->parameterBag);
    }

    /**
     * @throws FilesystemException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->io = new SymfonyStyle($input, $output);
        $this->partners = $this->partnerRepository->findBy(['isIdossActive' => true]);
        $this->adminUser = $this->userRepository->findOneBy(['email' => $this->parameterBag->get('user_system_email')]);

        $nbStatusUpdated = 0;
        foreach ($this->partners as $partner) {
            $jobEvent = $this->idossService->listStatuts($partner);
            $nbStatusUpdated += $this->updateStatusFromJobEvent($jobEvent);
        }
        $this->entityManager->flush();

        $nbFilesUploaded = $this->uploadFilesOnIdoss();
        $this->entityManager->flush();

        $message = '';
        foreach ($this->errors as $error) {
            $this->io->error($error);
            $message .= $error.' - ';
        }
        if ($nbStatusUpdated) {
            $message .= 'Statut mis à jour: '.$nbStatusUpdated.' - ';
        }
        if ($nbFilesUploaded) {
            $message .= 'Fichiers uploadés: '.$nbFilesUploaded.' - ';
        }

        if ('' !== $message) {
            $this->notificationMailerRegistry->send(
                new NotificationMail(
                    type: NotificationMailerType::TYPE_CRON,
                    to: (string) $this->parameterBag->get('monitoring_email'),
                    message: $message,
                    cronLabel: 'Synchronisation IDOSS',
                )
            );
        }

        $this->io->success(\sprintf('Status updated: %d, Files uploaded: %d', $nbStatusUpdated, $nbFilesUploaded));

        return Command::SUCCESS;
    }

    private function updateStatusFromJobEvent(JobEvent $jobEvent): int
    {
        $nbStatusUpdated = 0;
        if (JobEvent::STATUS_SUCCESS === $jobEvent->getStatus()) {
            $items = json_decode($jobEvent->getResponse(), true);
            foreach ($items['statuts'] as $item) {
                $signalement = $this->signalementRepository->findOneBy(['uuid' => $item['uuid']]);
                if (!$signalement) {
                    $this->errors[] = \sprintf('Signalement "%s" not found', $item['uuid']);
                    continue;
                }
                $idossData = $signalement->getSynchroData(IdossService::TYPE_SERVICE);
                if (!$idossData) {
                    $this->errors[] = \sprintf('Signalement "%s" has no synchro idoss data', $item['uuid']);
                    continue;
                }
                if ($idossData['id'] != $item['id']) {
                    $this->errors[] = \sprintf('Signalement "%s" has not the expected idoss id "%s"', $item['uuid'], $item['id']);
                    continue;
                }
                $idossData['updated_at'] = $jobEvent->getCreatedAt()?->format('Y-m-d H:i:s');
                $idossData['updated_job_event_id'] = $jobEvent->getId();
                $idossData['updated_status'] = $item['statut'];
                if ($item['motif']) {
                    $idossData['motif'] = $item['motif'];
                }
                $signalement->setSynchroData($idossData, IdossService::TYPE_SERVICE);
                $affectation = $this->affectationRepository->findOneBy(['signalement' => $signalement, 'partner' => $jobEvent->getPartnerId()]);
                if ($affectation && $affectation->getStatut() != IdossService::MAPPING_STATUS[$item['statut']]) {
                    $affectation->setStatut(IdossService::MAPPING_STATUS[$item['statut']]);
                    switch ($item['statut']) {
                        case IdossService::STATUS_ACCEPTED:
                        case IdossService::STATUS_IN_PROGRESS:
                            $action = 'accepted';
                            $this->userSignalementSubscriptionManager->createDefaultSubscriptionsForAffectation($affectation);
                            $this->entityManager->flush();
                            break;
                        case IdossService::STATUS_CLOSED:
                            $action = 'closed';
                            $this->affectationManager->removeSubscriptionsOfAffectation($affectation);
                            break;
                        default:
                            $action = 'updated';
                    }
                    $category = SuiviCategory::SIGNALEMENT_STATUS_IS_SYNCHRO;
                    $this->suiviManager->createSuivi(
                        signalement: $signalement,
                        description: $this->suiviDescriptionHelper->buildDescriptionForCreation(
                            $category,
                            ['action' => $action, 'motif' => $item['motif'], 'statut' => $item['statut']],
                            SuiviDescriptionVariant::IDOSS,
                        ),
                        category: $category,
                        sendMail: false,
                        partner: $affectation->getPartner(),
                        user: $this->adminUser,
                    );
                }
                ++$nbStatusUpdated;
            }
        }

        return $nbStatusUpdated;
    }

    /**
     * @throws FilesystemException
     */
    private function uploadFilesOnIdoss(): int
    {
        $nbFilesUploaded = 0;
        foreach ($this->partners as $partner) {
            $signalements = $this->signalementRepository->findSignalementsWithFilesToUploadOnIdoss($partner);
            foreach ($signalements as $signalement) {
                $jobEvent = $this->idossService->uploadFiles($partner, $signalement);
                if ($jobEvent && JobEvent::STATUS_FAILED === $jobEvent->getStatus()) {
                    $this->errors[] = \sprintf('Error while uploading files for signalement "%s"', $signalement->getUuid());
                    continue;
                }
                $nbFilesUploaded += \count($signalement->getFiles());
            }
        }

        return $nbFilesUploaded;
    }
}
