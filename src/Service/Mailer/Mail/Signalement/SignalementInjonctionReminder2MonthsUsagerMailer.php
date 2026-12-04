<?php

namespace App\Service\Mailer\Mail\Signalement;

use App\Service\Mailer\Mail\AbstractNotificationMailer;
use App\Service\Mailer\NotificationMail;
use App\Service\Mailer\NotificationMailerType;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class SignalementInjonctionReminder2MonthsUsagerMailer extends AbstractNotificationMailer
{
    public const string MAILER_SUBJECT = '[%s] Où en sont les travaux dans votre logement ?';
    protected ?NotificationMailerType $mailerType = NotificationMailerType::TYPE_INJONCTION_REMINDER_2_MONTHS_TO_USAGER;
    protected ?string $mailerButtonText = 'Accéder à mon dossier';
    protected ?string $mailerTemplate = 'injonction_reminder_2_months_to_usager_email';
    protected ?string $tagHeader = 'Usager Rappel 2 Mois Signalement Injonction';

    public function __construct(
        protected MailerInterface $mailer,
        protected ParameterBagInterface $parameterBag,
        protected LoggerInterface $logger,
        protected UrlGeneratorInterface $urlGenerator,
    ) {
        parent::__construct($this->mailer, $this->parameterBag, $this->logger, $this->urlGenerator);
    }

    /**
     * @return array<mixed>
     */
    public function getMailerParamsFromNotification(NotificationMail $notificationMail): array
    {
        return [
            'lien_suivi' => $this->generateLink(
                'front_suivi_signalement',
                ['code' => $notificationMail->getSignalement()->getCodeSuivi()]
            ),
        ];
    }

    public function updateMailerSubjectFromNotification(NotificationMail $notificationMail): void
    {
        $this->mailerSubject = \sprintf(self::MAILER_SUBJECT, $notificationMail->getSignalement()->getReferenceInjonction());
    }
}
