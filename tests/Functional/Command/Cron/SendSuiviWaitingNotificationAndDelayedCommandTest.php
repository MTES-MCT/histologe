<?php

namespace App\Tests\Functional\Command\Cron;

use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Enum\SuiviDelayedType;
use App\Entity\SignalementRelanceState;
use App\Entity\Suivi;
use App\Entity\SuiviDelayed;
use App\Repository\SignalementRepository;
use App\Repository\SignalementRelanceStateRepository;
use App\Repository\SuiviRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class SendSuiviWaitingNotificationAndDelayedCommandTest extends KernelTestCase
{
    public function testDisplayMessageSuccessfully(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);

        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+30 minutes'));
        $container->set(ClockInterface::class, $mockClock);

        $entityManager = $container->get(EntityManagerInterface::class);
        $signalementRepository = $container->get(SignalementRepository::class);
        $signalement2025_09 = $signalementRepository->findOneBy(['reference' => '2025-09']);
        $signalement2024_08 = $signalementRepository->findOneBy(['reference' => '2024-08']);
        $signalement2024_12 = $signalementRepository->findOneBy(['reference' => '2024-12']);
        $signalement2025_09->setIsImported(false)->setStatut(SignalementStatus::ACTIVE);
        $signalement2024_08->setIsImported(false)->setStatut(SignalementStatus::ACTIVE);
        $signalement2024_12->setIsImported(false)->setStatut(SignalementStatus::ACTIVE);

        /** @var SignalementRelanceStateRepository $relanceStateRepository */
        $relanceStateRepository = $container->get(SignalementRelanceStateRepository::class);
        foreach ([$signalement2025_09, $signalement2024_08, $signalement2024_12] as $signalement) {
            $existingState = $relanceStateRepository->findOneBy(['signalement' => $signalement]);
            if (null !== $existingState) {
                $entityManager->remove($existingState);
            }
        }
        $entityManager->flush();

        $command = $application->find('app:send-suivi-waiting-notification-and-delayed');
        $commandTester = new CommandTester($command);
        $commandTester->execute([]);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();

        $this->assertStringStartsWith('[OK] Les notifications de 6 suivis ont été envoyées avec succès.', trim($output));
        $this->assertEmailCount(11);

        $suiviRepository = static::getContainer()->get(SuiviRepository::class);

        /** @var HtmlSanitizerInterface $htmlSanitizer */
        $htmlSanitizer = static::getContainer()->get('html_sanitizer.sanitizer.app.message_sanitizer');

        $this->assertEquals(0, $suiviRepository->count(['waitingNotification' => 1]));

        $this->assertStringEndsWith('[OK] 3 suivis générés pour 7 suivi différés traités.', trim($output));

        $userRepository = $this->getContainer()->get(UserRepository::class);
        $user2025_09 = $userRepository->findOneBy(['email' => 'm.assin@yopmail.com']);
        $user2024_08 = $userRepository->findOneBy(['email' => 'georges.brassens34300@yopmail.com']);
        $user2024_12 = $userRepository->findOneBy(['email' => 'admin-territoire-30@signal-logement.fr']);
        $suivi2025_09 = $signalement2025_09->getSuivis()->last();
        $suivi2024_08 = $signalement2024_08->getSuivis()->last();
        $suivi2024_12 = $signalement2024_12->getSuivis()->last();

        $this->assertInstanceOf(Suivi::class, $suivi2025_09);
        $this->assertInstanceOf(Suivi::class, $suivi2024_08);
        $this->assertInstanceOf(Suivi::class, $suivi2024_12);

        $this->assertEquals($user2025_09, $suivi2025_09->getCreatedBy());
        $this->assertEquals($user2024_08, $suivi2024_08->getCreatedBy());
        $this->assertEquals($user2024_12, $suivi2024_12->getCreatedBy());
        $this->assertEquals($user2024_12->getPartnerInTerritoryOrFirstOne($signalement2024_12->getAddress()->getTerritory()), $suivi2024_12->getPartner());
        $this->assertEquals(SuiviCategory::SIGNALEMENT_EDITED_FO, $suivi2025_09->getCategory());
        $this->assertEquals(SuiviCategory::SIGNALEMENT_EDITED_FO, $suivi2024_08->getCategory());
        $this->assertEquals(SuiviCategory::SIGNALEMENT_EDITED_BO, $suivi2024_12->getCategory());
        $this->assertTrue($suivi2025_09->getIsVisibleForUsager());
        $this->assertTrue($suivi2024_08->getIsVisibleForUsager());
        $this->assertFalse($suivi2024_12->getIsVisibleForUsager());
        $this->assertFalse($suivi2025_09->getIsVisibleForBailleur());
        $this->assertFalse($suivi2024_08->getIsVisibleForBailleur());
        $this->assertFalse($suivi2024_12->getIsVisibleForBailleur());

        $this->assertInstanceOf(SignalementRelanceState::class, $relanceStateRepository->findOneBy(['signalement' => $signalement2025_09]));
        $this->assertInstanceOf(SignalementRelanceState::class, $relanceStateRepository->findOneBy(['signalement' => $signalement2024_08]));
        $this->assertNull($relanceStateRepository->findOneBy(['signalement' => $signalement2024_12]));

        $description2025_09 = $suivi2025_09->getDescription();
        $this->assertStringContainsString($htmlSanitizer->sanitize('Des modifications ont été apportées par '.$user2025_09->getNomComplet(true).'.'), $description2025_09);
        $this->assertStringContainsString('Situation du foyer', $description2025_09);
        $this->assertStringContainsString('Date de naissance de l&#039;occupant : 10/06/1986', $description2025_09);
        $this->assertStringContainsString('Allocataire / Caisse d&#039;allocation : CAF', $description2025_09);
        $this->assertStringContainsString('Envoi d&#039;une invitation à un tiers par l&#039;usager', $description2025_09);
        $this->assertStringContainsString('Allocataire / Caisse d&#039;allocation : CAF', $description2025_09);
        $this->assertStringContainsString('Nom : Puche', $description2025_09);

        $description2024_08 = $suivi2024_08->getDescription();
        $this->assertStringContainsString($htmlSanitizer->sanitize('Des modifications ont été apportées par '.$user2024_08->getNomComplet(true).'.'), $description2024_08);
        $this->assertStringContainsString('Coordonnées de l&#039;occupant', $description2024_08);
        $this->assertStringContainsString('Civilité : Monsieur', $description2024_08);
        $this->assertStringContainsString('Informations sur l&#039;assurance', $description2024_08);
        $this->assertStringContainsString('Assurance contactée : Oui', $description2024_08);

        $description2024_12 = $suivi2024_12->getDescription();
        $this->assertStringContainsString($htmlSanitizer->sanitize('Des modifications ont été apportées par '.$user2024_12->getNomComplet(true).'.'), $description2024_12);
        $this->assertStringContainsString('Édition des coordonnées du foyer', $description2024_12);
        $this->assertStringContainsString('Édition des informations sur le logement', $description2024_12);
    }

    public function testRelevantDelayedSuivisForSameSignalementAreRecalculatedTogether(): void
    {
        $kernel = self::bootKernel();
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+30 minutes'));
        $container->set(ClockInterface::class, $mockClock);
        $entityManager = $container->get(EntityManagerInterface::class);
        $signalement = $container->get(SignalementRepository::class)->findOneBy(['reference' => '2025-09']);
        self::assertNotNull($signalement);
        $signalement->setIsImported(false)->setStatut(SignalementStatus::ACTIVE);

        $user = $container->get(UserRepository::class)->findOneBy(['email' => 'admin-territoire-30@signal-logement.fr']);
        self::assertNotNull($user);

        $additionalSuiviDelayed = (new SuiviDelayed())
            ->setUser($user)
            ->setSignalement($signalement)
            ->setSuiviCategory(SuiviCategory::SIGNALEMENT_EDITED_FO)
            ->setSuiviDelayedType(SuiviDelayedType::FO_EDIT_SITUATION_FOYER)
            ->setChanges(['Montant de l’allocation' => '1'])
            ->setCreatedAt($mockClock->now()->modify('-3 hours'));
        $entityManager->persist($additionalSuiviDelayed);

        /** @var SignalementRelanceStateRepository $stateRepository */
        $stateRepository = $container->get(SignalementRelanceStateRepository::class);
        $existingState = $stateRepository->findOneBy(['signalement' => $signalement]);
        if (null !== $existingState) {
            $entityManager->remove($existingState);
        }
        $entityManager->flush();

        $suiviRepository = $container->get(SuiviRepository::class);
        $initialRelevantSuiviCount = $suiviRepository->count([
            'signalement' => $signalement,
            'category' => SuiviCategory::SIGNALEMENT_EDITED_FO,
        ]);

        $commandTester = new CommandTester((new Application($kernel))->find('app:send-suivi-waiting-notification-and-delayed'));
        $commandTester->execute([]);
        $commandTester->assertCommandIsSuccessful();

        self::assertSame($initialRelevantSuiviCount + 2, $suiviRepository->count([
            'signalement' => $signalement,
            'category' => SuiviCategory::SIGNALEMENT_EDITED_FO,
        ]));
        self::assertCount(1, $stateRepository->findBy(['signalement' => $signalement]));
    }

    public function testDelayedSuiviForNonActiveSignalementDoesNotUpdateExistingState(): void
    {
        $kernel = self::bootKernel();
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+30 minutes'));
        $container->set(ClockInterface::class, $mockClock);
        $entityManager = $container->get(EntityManagerInterface::class);
        $signalement = $container->get(SignalementRepository::class)->findOneBy(['reference' => '2025-09']);
        self::assertNotNull($signalement);
        $signalement->setIsImported(false)->setStatut(SignalementStatus::CLOSED);

        $stateRepository = $container->get(SignalementRelanceStateRepository::class);
        $existingState = $stateRepository->findOneBy(['signalement' => $signalement]);
        if (null !== $existingState) {
            $entityManager->remove($existingState);
        }
        $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_2))
            ->setNextRelanceAt(new \DateTimeImmutable('2099-01-01 12:00:00'))
            ->setLastRelanceAt(new \DateTimeImmutable('2098-12-01 12:00:00'));
        $entityManager->persist($state);

        $user = $container->get(UserRepository::class)->findOneBy(['email' => 'admin-territoire-30@signal-logement.fr']);
        self::assertNotNull($user);
        $entityManager->persist((new SuiviDelayed())
            ->setUser($user)
            ->setSignalement($signalement)
            ->setSuiviCategory(SuiviCategory::SIGNALEMENT_EDITED_FO)
            ->setSuiviDelayedType(SuiviDelayedType::FO_EDIT_SITUATION_FOYER)
            ->setChanges(['Montant de l’allocation' => '1'])
            ->setCreatedAt($mockClock->now()->modify('-3 hours')));
        $entityManager->flush();

        $suiviRepository = $container->get(SuiviRepository::class);
        $initialSuiviCount = $suiviRepository->count([
            'signalement' => $signalement,
            'category' => SuiviCategory::SIGNALEMENT_EDITED_FO,
        ]);
        $commandTester = new CommandTester((new Application($kernel))->find('app:send-suivi-waiting-notification-and-delayed'));
        $commandTester->execute([]);
        $commandTester->assertCommandIsSuccessful();

        self::assertGreaterThan($initialSuiviCount, $suiviRepository->count([
            'signalement' => $signalement,
            'category' => SuiviCategory::SIGNALEMENT_EDITED_FO,
        ]));
        $stateAfter = $stateRepository->findOneBy(['signalement' => $signalement]);
        self::assertInstanceOf(SignalementRelanceState::class, $stateAfter);
        self::assertSame($state->getId(), $stateAfter->getId());
        self::assertSame(RelanceType::RELANCE_2, $stateAfter->getNextRelanceType());
        self::assertEquals(new \DateTimeImmutable('2099-01-01 12:00:00'), $stateAfter->getNextRelanceAt());
        self::assertEquals(new \DateTimeImmutable('2098-12-01 12:00:00'), $stateAfter->getLastRelanceAt());
    }
}
