<?php

namespace App\EventListener;

use App\Service\Mailer\NotificationMail;
use App\Service\Mailer\NotificationMailerRegistry;
use App\Service\Mailer\NotificationMailerType;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Security\Core\Exception\InsufficientAuthenticationException;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;

readonly class ExceptionListener
{
    /**
     * @var array<class-string>
     */
    private const array IGNORED_EXCEPTIONS = [
        MethodNotAllowedException::class,
        NotFoundHttpException::class,
        AccessDeniedHttpException::class,
        SuspiciousOperationException::class,
        InsufficientAuthenticationException::class,
    ];

    public function __construct(
        private NotificationMailerRegistry $notificationMailerRegistry,
        private ParameterBagInterface $params,
        private LoggerInterface $logger,
    ) {
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if ($exception instanceof NotEncodableValueException) {
            $this->logger->error(sprintf('Format json incorrect : %s', $exception->getMessage()));

            $response = new JsonResponse([
                'success' => false,
                'label' => 'Erreur',
                'message' => 'Le format JSON est incorrect',
            ], Response::HTTP_BAD_REQUEST);

            $event->setResponse($response);
        }

        if ($this->shouldNotifyForException($exception)) {
            if ('histologe' === getenv('APP')) {
                $this->notificationMailerRegistry->send(
                    new NotificationMail(
                        type: NotificationMailerType::TYPE_ERROR_SIGNALEMENT,
                        to: $this->params->get('monitoring_email'),
                        event: $event
                    )
                );
            }
        }
    }

    private function shouldNotifyForException(\Throwable $exception): bool
    {
        return !in_array($exception::class, self::IGNORED_EXCEPTIONS, true);
    }
}
