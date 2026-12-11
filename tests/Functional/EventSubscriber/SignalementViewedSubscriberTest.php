<?php

namespace App\Tests\Functional\EventSubscriber;

use App\Entity\Enum\NotificationType;
use App\Entity\Notification;
use App\Entity\Signalement;
use App\Entity\User;
use App\Event\SignalementViewedEvent;
use App\Event\SuiviViewedEvent;
use App\EventSubscriber\SignalementViewedSubscriber;
use App\Manager\SuiviViewedManager;
use App\Manager\UserManager;
use App\Repository\NotificationRepository;
use App\Repository\UserRepository;
use App\Security\User\SignalementUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

class SignalementViewedSubscriberTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;
    private ?Signalement $signalement = null;
    private ?UserRepository $userRepository = null;
    private ?NotificationRepository $notificationRepository = null;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        static::createClient();
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->entityManager = $em;
        $this->signalement = $this->entityManager->getRepository(Signalement::class)->findOneBy([
            'uuid' => '00000000-0000-0000-2025-000000000007',
        ]);
        $this->userRepository = static::getContainer()->get(UserRepository::class);

        $this->notificationRepository = static::getContainer()->get(NotificationRepository::class);
    }

    public function testEventSubscription(): void
    {
        $this->assertArrayHasKey(SignalementViewedEvent::NAME, SignalementViewedSubscriber::getSubscribedEvents());
    }

    public function testOnSignalementViewed(): void
    {
        $user = $this->userRepository->findOneBy(['email' => 'user-partenaire-multi-ter-34-30@signal-logement.fr']);

        $notifications = $this->notificationRepository->findUnseenNotificationsBy($this->signalement, $user, NotificationType::getForAgent());
        foreach ($notifications as $notification) {
            $this->assertFalse($notification->getIsSeen());
            $this->assertTrue(NotificationType::SUIVI_USAGER !== $notification->getType());
        }

        $signalementViewedEvent = new SignalementViewedEvent($this->signalement, $user);

        $signalementViewedSubscriber = new SignalementViewedSubscriber(
            $this->entityManager,
            $this->notificationRepository,
            new SuiviViewedManager($this->entityManager),
        );

        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber($signalementViewedSubscriber);
        $dispatcher->dispatch($signalementViewedEvent, SignalementViewedEvent::NAME);

        /** @var Notification $notification */
        $notifications = $this->notificationRepository->findUnseenNotificationsBy($this->signalement, $user, NotificationType::getForAgent());
        foreach ($notifications as $notification) {
            $this->assertTrue($notification->getIsSeen());
        }
    }

    public function testOnSuiviViewed(): void
    {
        /** @var User $user */
        $user = $this->userRepository->findOneBy(['email' => 'user-partenaire-multi-ter-34-30@signal-logement.fr']);
        $notifications = $this->notificationRepository->findUnseenNotificationsBy($this->signalement, $user, NotificationType::getForUsager());
        foreach ($notifications as $notification) {
            $this->assertFalse($notification->getIsSeen());
            $this->assertTrue(NotificationType::SUIVI_USAGER === $notification->getType());
        }

        $signalementViewedSubscriber = new SignalementViewedSubscriber(
            $this->entityManager,
            $this->notificationRepository,
            new SuiviViewedManager($this->entityManager),
        );

        $signalementUser = new SignalementUser(
            $this->signalement->getCodeSuivi().':'.UserManager::DECLARANT,
            $user,
            $this->signalement->getMailDeclarant(),
        );

        $suiviViewedEvent = new SuiviViewedEvent($this->signalement, $signalementUser);
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber($signalementViewedSubscriber);
        $dispatcher->dispatch($suiviViewedEvent, SuiviViewedEvent::NAME);

        $user = $signalementUser->getUser();
        $notifications = $this->notificationRepository->findUnseenNotificationsBy($this->signalement, $user, NotificationType::getForUsager());
        foreach ($notifications as $notification) {
            $this->assertTrue($notification->getIsSeen());
        }
    }
}
