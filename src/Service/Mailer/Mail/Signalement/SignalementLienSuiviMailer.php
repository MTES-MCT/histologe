<?php

namespace App\Service\Mailer\Mail\Signalement;

use App\Service\Mailer\Mail\AbstractNotificationMailer;
use App\Service\Mailer\NotificationMail;
use App\Service\Mailer\NotificationMailerType;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class SignalementLienSuiviMailer extends AbstractNotificationMailer
{
    public const MAILER_SUBJECT = '[%s] Lien vers votre page de suivi';
    protected ?NotificationMailerType $mailerType = NotificationMailerType::TYPE_SIGNALEMENT_LIEN_SUIVI_TO_USAGER;
    protected ?string $mailerTemplate = 'lien_suivi_signalement_email';
    protected ?string $tagHeader = 'Lien de suivi du signalement';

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
            'signalement_addressHousenumberAndStreet' => $notificationMail->getSignalement()->getAddress()->getHousenumberAndStreet(),
            'signalement_addressPostCode' => $notificationMail->getSignalement()->getAddress()->getPostCode(),
            'signalement_addressCity' => $notificationMail->getSignalement()->getAddress()->getCity(),
            'lien_suivi' => $this->generateLink(
                'front_suivi_signalement',
                ['code' => $notificationMail->getSignalement()->getCodeSuivi()]
            ),
        ];
    }

    public function updateMailerSubjectFromNotification(NotificationMail $notificationMail): void
    {
        $signalement = $notificationMail->getSignalement();
        $this->mailerSubject = \sprintf(self::MAILER_SUBJECT, $signalement->getReference());
    }
}
