<?php

namespace App\Command\Cron;

use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Suivi;
use App\Manager\SuiviManager;
use App\Repository\Query\EmailAlert\AskFeedbackUsagerQuery;
use App\Repository\SignalementRelanceStateRepository;
use App\Repository\SignalementRepository;
use App\Service\Mailer\NotificationMail;
use App\Service\Mailer\NotificationMailerRegistry;
use App\Service\Mailer\NotificationMailerType;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

#[AsCommand(
    name: 'app:ask-feedback-usager',
    description: 'Ask feedback to usagers on signalements that have been inactive for a certain period',
)]
class AskFeedbackUsagerCommand extends AbstractCronCommand
{
    private SymfonyStyle $io;
    private const int FLUSH_COUNT = 1000;
    public const string FIRST_RELANCE_LOG_MESSAGE = 'signalement(s) en première relance (dont le dernier suivi public a plus de '.Suivi::DEFAULT_PERIOD_RELANCE.' jours)';
    public const string SECOND_RELANCE_LOG_MESSAGE = 'signalement(s) en 2è relance (dont le dernier suivi est un suivi technique demande de feedback et date de plus de '.Suivi::DEFAULT_PERIOD_INACTIVITY.' jours)';
    public const string THIRD_RELANCE_LOG_MESSAGE = 'signalement(s) en 3è relance (dont les deux derniers suivis sont des suivis techniques demande de feedback et le dernier a plus de '.Suivi::DEFAULT_PERIOD_INACTIVITY.' jours)';
    public const string LOOP_LOG_MESSAGE = 'signalement(s) en phase “boucle” (dont les trois derniers suivis sont des suivis techniques demande de feedback et le dernier a plus de '.Suivi::DEFAULT_PERIOD_BOUCLE.' jours)';

    public function __construct(
        private readonly SuiviManager $suiviManager,
        private readonly NotificationMailerRegistry $notificationMailerRegistry,
        private readonly ParameterBagInterface $parameterBag,
        private readonly AskFeedbackUsagerQuery $askFeedbackUsagerQuery,
        private readonly SignalementRepository $signalementRepository,
        private readonly SignalementRelanceStateRepository $signalementRelanceStateRepository,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(env: 'LIMIT_DAILY_RELANCES_BY_REQUEST')]
        private readonly int $limitDailyRelancesByRequest,
    ) {
        parent::__construct($this->parameterBag);
    }

    protected function configure(): void
    {
        $this->addOption(
            '--debug',
            null,
            InputOption::VALUE_NONE,
            'Check how many emails will be sent'
        );
        $this->addOption(
            '--use-relance-state',
            null,
            InputOption::VALUE_NONE,
            'Select signalements from their persisted relance state'
        );
    }

    /**
     * @throws Exception
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->io = new SymfonyStyle($input, $output);

        // histologe is the name of the production scalingo app
        // test is injected in AskFeedbackUsagerCommandTest
        // dev is for local development
        if ('histologe' !== getenv('APP') && 'test' !== getenv('APP') && 'dev' !== $_ENV['APP_ENV']) {
            $this->io->error('This command is only available on production environment, test environment and dev environment');

            return Command::FAILURE;
        }
        $useRelanceState = (bool) $input->getOption('use-relance-state');
        $this->io->comment('Mode de sélection utilisé : '.($useRelanceState ? 'état de relance persistant' : 'historique'));

        $nbSignalementsLoopRelance = $this->processSignalementsLoopRelance($input);
        $nbSignalementsThirdRelance = $this->processSignalementsThirdRelance($input);
        $nbSignalementsSecondRelance = $this->processSignalementsSecondRelance($input);
        $nbSignalementsFirstRelance = $this->processSignalementsFirstRelance($input);
        $nbSignalements = $nbSignalementsThirdRelance + $nbSignalementsSecondRelance + $nbSignalementsFirstRelance + $nbSignalementsLoopRelance;

        if ($input->getOption('debug')) {
            $this->io->info(\sprintf(
                '%s signalement(s) pour lesquels une demande de feedback sera envoyée à l\'usager répartis comme suit :
                    %s '.self::FIRST_RELANCE_LOG_MESSAGE.', 
                    %s '.self::SECOND_RELANCE_LOG_MESSAGE.',
                    %s '.self::THIRD_RELANCE_LOG_MESSAGE.',
                    %s '.self::LOOP_LOG_MESSAGE,
                $nbSignalements,
                $nbSignalementsFirstRelance,
                $nbSignalementsSecondRelance,
                $nbSignalementsThirdRelance,
                $nbSignalementsLoopRelance
            ));

            return Command::SUCCESS;
        }

        $this->notificationMailerRegistry->send(
            new NotificationMail(
                type: NotificationMailerType::TYPE_CRON,
                to: (string) $this->parameterBag->get('admin_email'),
                message: \sprintf(
                    '%s signalement(s) pour lesquels une demande de feedback a été envoyée à l\'usager répartis comme suit :<ul>
                        <li>%s '.self::FIRST_RELANCE_LOG_MESSAGE.',</li>
                        <li>%s '.self::SECOND_RELANCE_LOG_MESSAGE.',</li>
                        <li>%s '.self::THIRD_RELANCE_LOG_MESSAGE.',</li>
                        <li>%s '.self::LOOP_LOG_MESSAGE.'.</li></ul>',
                    $nbSignalements,
                    $nbSignalementsFirstRelance,
                    $nbSignalementsSecondRelance,
                    $nbSignalementsThirdRelance,
                    $nbSignalementsLoopRelance
                ),
                cronLabel: 'demande de feedback à l\'usager',
            )
        );

        return Command::SUCCESS;
    }

    /**
     * @throws Exception
     */
    protected function processSignalementsLoopRelance(
        InputInterface $input,
    ): int {
        $signalementsIds = $this->findSignalementIds($input, RelanceType::RELANCE_LOOP);
        $nbSignalements = $this->sendMailAndCreateSuiviIfNoDebug(
            $input,
            $signalementsIds,
            NotificationMailerType::TYPE_SIGNALEMENT_FEEDBACK_USAGER_THIRD,
        );
        if (!$input->getOption('debug')) {
            $this->io->success(sprintf(
                '%s '.self::LOOP_LOG_MESSAGE,
                $nbSignalements
            ));
        }

        return $nbSignalements;
    }

    /**
     * @throws Exception
     */
    protected function processSignalementsThirdRelance(
        InputInterface $input,
    ): int {
        $signalementsIds = $this->findSignalementIds($input, RelanceType::RELANCE_3);
        $nbSignalements = $this->sendMailAndCreateSuiviIfNoDebug(
            $input,
            $signalementsIds,
            NotificationMailerType::TYPE_SIGNALEMENT_FEEDBACK_USAGER_THIRD,
        );
        if (!$input->getOption('debug')) {
            $this->io->success(\sprintf(
                '%s '.self::THIRD_RELANCE_LOG_MESSAGE,
                $nbSignalements
            ));
        }

        return $nbSignalements;
    }

    /**
     * @throws Exception
     */
    protected function processSignalementsSecondRelance(
        InputInterface $input,
    ): int {
        $signalementsIds = $this->findSignalementIds($input, RelanceType::RELANCE_2);
        $nbSignalements = $this->sendMailAndCreateSuiviIfNoDebug(
            $input,
            $signalementsIds,
            NotificationMailerType::TYPE_SIGNALEMENT_FEEDBACK_USAGER_WITHOUT_RESPONSE,
        );
        if (!$input->getOption('debug')) {
            $this->io->success(\sprintf(
                '%s '.self::SECOND_RELANCE_LOG_MESSAGE,
                $nbSignalements
            ));
        }

        return $nbSignalements;
    }

    /**
     * @throws Exception
     */
    protected function processSignalementsFirstRelance(
        InputInterface $input,
    ): int {
        $signalementsIds = $this->findSignalementIds($input, RelanceType::RELANCE_1);
        $nbSignalements = $this->sendMailAndCreateSuiviIfNoDebug(
            $input,
            $signalementsIds,
            NotificationMailerType::TYPE_SIGNALEMENT_FEEDBACK_USAGER_WITH_RESPONSE,
        );
        if (!$input->getOption('debug')) {
            $this->io->success(\sprintf(
                '%s '.self::FIRST_RELANCE_LOG_MESSAGE,
                $nbSignalements
            ));
        }

        return $nbSignalements;
    }

    /**
     * @return array<int, int|string>
     *
     * @throws Exception
     */
    private function findSignalementIds(InputInterface $input, RelanceType $relanceType): array
    {
        if ($input->getOption('use-relance-state')) {
            return $this->signalementRelanceStateRepository->findSignalementIdsToRelance(
                $relanceType,
                new \DateTimeImmutable(),
                $this->limitDailyRelancesByRequest,
            );
        }

        return match ($relanceType) {
            RelanceType::RELANCE_LOOP => $this->askFeedbackUsagerQuery->findSignalementsForLoopAskFeedbackRelance(),
            RelanceType::RELANCE_3 => $this->askFeedbackUsagerQuery->findSignalementsForThirdAskFeedbackRelance(),
            RelanceType::RELANCE_2 => $this->askFeedbackUsagerQuery->findSignalementsForSecondAskFeedbackRelance(),
            RelanceType::RELANCE_1 => $this->askFeedbackUsagerQuery->findSignalementsForFirstAskFeedbackRelance(),
        };
    }

    /** @param array<int, int|string> $signalementsIds */
    protected function sendMailAndCreateSuiviIfNoDebug(
        InputInterface $input,
        array $signalementsIds,
        NotificationMailerType $notificationMailerType,
    ): int {
        $totalRead = 0;
        $signalements = $this->signalementRepository->findAllByIds($signalementsIds);
        $nbSignalements = \count($signalements);
        if ($input->getOption('debug')) {
            return $nbSignalements;
        }

        foreach ($signalements as $signalement) {
            ++$totalRead;
            $toRecipients = $signalement->getMailUsagers();
            if (!empty($toRecipients)) {
                foreach ($toRecipients as $toRecipient) {
                    $this->notificationMailerRegistry->send(
                        new NotificationMail(
                            type: $notificationMailerType,
                            to: $toRecipient,
                            territory: $signalement->getAddress()->getTerritory(),
                            signalement: $signalement,
                        )
                    );
                }
            }

            $suivi = $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: '',
                category: SuiviCategory::ASK_FEEDBACK_SENT,
                sendMail: false,
            );

            $this->entityManager->persist($suivi);

            if (0 === $totalRead % self::FLUSH_COUNT) {
                $this->entityManager->flush();
            }
        }

        $this->entityManager->flush();

        return $nbSignalements;
    }
}
