<?php

namespace App\Tests\Functional\Command\Cron;

use App\Entity\Enum\AffectationStatus;
use App\Entity\Enum\MotifCloture;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\Suivi;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Mime\Email;

class RemindInjonctionSignalementCommandTest extends KernelTestCase
{
    protected function setUp(): void
    {
        putenv('APP=test');
        putenv('COLUMNS=200');
    }

    #[DataProvider('provideReminderSentData')]
    public function testReminderSent(string $dateModifier, string $outputSuivi, string $outputReminderBailleurs, int $expectedEmailCount): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);

        $container = static::getContainer();
        if (!empty($dateModifier)) {
            $mockClock = new MockClock(new \DateTimeImmutable($dateModifier));
            $container->set(ClockInterface::class, $mockClock);
        }

        $command = $application->find('app:remind-injonction-signalement');
        $commandTester = new CommandTester($command);
        $commandTester->execute([]);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();

        $this->assertStringContainsString($outputSuivi, $output);
        $this->assertStringContainsString($outputReminderBailleurs, $output);
        $this->assertStringContainsString('Aucun signalement n\'a été clôturé pour absence de suivi de travaux.', $output);
        $this->assertEmailCount($expectedEmailCount);
    }

    public function testReminderSentAfterSecondRelance(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);
        $container = static::getContainer();
        $mockClock = new MockClock(new \DateTimeImmutable('+1 months'));
        $container->set(ClockInterface::class, $mockClock);

        // Les fixtures contiennent déjà un rappel classique à l'usager : le prochain est le rappel « 2 mois »
        $command = $application->find('app:remind-injonction-signalement');
        $commandTester = new CommandTester($command);
        $commandTester->execute([]);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();

        $this->assertStringContainsString('1 rappels faits pour les bailleurs pour des signalements avec suivi travaux.', $output);
        $this->assertStringNotContainsString('rappels faits pour les usagers', $output);
        $this->assertStringContainsString('1 rappels "2 mois" faits pour les usagers pour des signalements avec suivi travaux.', $output);
        $this->assertStringContainsString('1 rappels faits pour des signalements sans réponse bailleur.', $output);
        $this->assertStringContainsString('Aucun signalement n\'a été clôturé pour absence de suivi de travaux.', $output);
        // On exécute le lendemain, aucun rappel ne doit être envoyé
        $mockClock->modify('+1 day');
        $commandTester->execute([]);
        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('Aucun rappel n\'a été envoyé pour le suivi.', $output);
        $this->assertStringContainsString('Aucun rappel n\'a été envoyé pour les bailleurs.', $output);
        $this->assertStringContainsString('Aucun signalement n\'a été clôturé pour absence de suivi de travaux.', $output);
        // On exécute un mois plus tard, les rappels sont à nouveau envoyés (rappel classique pour l'usager, toujours pas assez de relances du bailleur pour clôturer)
        $mockClock->modify('+1 month');
        $commandTester->execute([]);
        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('1 rappels faits pour les bailleurs pour des signalements avec suivi travaux.', $output);
        $this->assertStringContainsString('1 rappels faits pour les usagers pour des signalements avec suivi travaux.', $output);
        $this->assertStringNotContainsString('rappels "2 mois"', $output);
        $this->assertStringContainsString('Aucun rappel n\'a été envoyé pour les bailleurs.', $output);
        $this->assertStringContainsString('Aucun signalement n\'a été clôturé pour absence de suivi de travaux.', $output);
        // Le lendemain, aucun rappel ne doit être envoyé
        $mockClock->modify('+1 day');
        $commandTester->execute([]);
        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('Aucun rappel n\'a été envoyé pour le suivi.', $output);
        $this->assertStringContainsString('Aucun rappel n\'a été envoyé pour les bailleurs.', $output);
        $this->assertStringContainsString('Aucun signalement n\'a été clôturé pour absence de suivi de travaux.', $output);
    }

    public function testUsagerRemindersSequenceUntilClosure(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);
        $container = static::getContainer();
        $now = new \DateTimeImmutable();
        $mockClock = new MockClock($now);
        $container->set(ClockInterface::class, $mockClock);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get('doctrine')->getManager();
        /** @var Signalement $signalement */
        $signalement = $entityManager->getRepository(Signalement::class)->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);
        $signalement->setReferenceInjonction(1234);
        $signalement->setMailDeclarant('tiers.declarant@signal-logement.fr');
        // Message de l'usager : le rappel présent dans les fixtures n'est plus compté
        $entityManager->persist(
            (new Suivi())
                ->setSignalement($signalement)
                ->setDescription('Message de test usager')
                ->setCategory(SuiviCategory::MESSAGE_USAGER)
                ->setType(SuiviCategory::getSuiviTypeForSuiviCategory(SuiviCategory::MESSAGE_USAGER))
                ->setCreatedAt($now)
        );
        $entityManager->flush();
        $mailOccupant = $signalement->getMailOccupant();
        $codeSuivi = $signalement->getCodeSuivi();

        $commandTester = new CommandTester($application->find('app:remind-injonction-signalement'));

        // Rappel classique, puis rappel « 2 mois », puis rappel classique. Marge de 2 jours pour les mois courts.
        foreach ([
            SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER,
            SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS,
            SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER,
        ] as $index => $expectedCategory) {
            $mockClock->modify('+33 days');
            $nbMessagesBefore = count(self::getMailerMessages());
            $commandTester->execute([]);
            $commandTester->assertCommandIsSuccessful();

            $reminders = $this->getUsagerReminders($entityManager, $now);
            $this->assertCount($index + 1, $reminders);
            $this->assertSame($expectedCategory, $reminders[$index]->getCategory());
            $this->assertTrue($reminders[$index]->getIsVisibleForUsager());

            // Un seul mail par usager (occupant et déclarant), avec la référence d'injonction dans l'objet
            $newMessages = array_slice(self::getMailerMessages(), $nbMessagesBefore);
            $expectedSubject = SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS === $expectedCategory
                ? '[INJ-1234] Où en sont les travaux dans votre logement ?'
                : '[INJ-1234] Nouvelle mise à jour de votre signalement !';
            foreach ([$mailOccupant, 'tiers.declarant@signal-logement.fr'] as $mailUsager) {
                $usagerMessages = array_values(array_filter(
                    $newMessages,
                    static fn ($mail) => $mail instanceof Email && in_array($mailUsager, array_map(static fn ($address) => $address->getAddress(), $mail->getTo()), true)
                ));
                $this->assertCount(1, $usagerMessages);
                $this->assertEmailSubjectContains($usagerMessages[0], $expectedSubject);
                if (SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER_2_MONTHS === $expectedCategory) {
                    $this->assertEmailHtmlBodyContains($usagerMessages[0], 'merci de basculer votre dossier en procédure administrative');
                    $this->assertEmailHtmlBodyContains($usagerMessages[0], '/suivre-mon-signalement/'.$codeSuivi);
                }
            }

            // Le lendemain, aucun nouveau rappel
            $mockClock->modify('+1 day');
            $commandTester->execute([]);
            $this->assertCount($index + 1, $this->getUsagerReminders($entityManager, $now));
        }

        // Un mois après le 3e rappel, le dossier est clôturé : le rappel « 2 mois » est bien compté
        $mockClock->modify('+33 days');
        $commandTester->execute([]);
        $this->assertStringContainsString('1 signalement clôturé pour absence de suivi de travaux.', $commandTester->getDisplay());
        $this->assertCount(3, $this->getUsagerReminders($entityManager, $now));
    }

    /**
     * @return array<Suivi>
     */
    private function getUsagerReminders(EntityManagerInterface $entityManager, \DateTimeImmutable $since): array
    {
        $signalement = $entityManager->getRepository(Signalement::class)->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);

        $reminders = $entityManager->getRepository(Suivi::class)->findBy(
            ['signalement' => $signalement, 'category' => SuiviCategory::injonctionReminderUsagerCategories()],
            ['createdAt' => 'ASC']
        );

        return array_values(array_filter($reminders, static fn (Suivi $suivi) => $suivi->getCreatedAt() > $since));
    }

    public function testSignalementClosedAfterThreeRemindersWithoutActivity(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);
        $container = static::getContainer();

        // Le MockClock doit être positionné avant tout flush() pour éviter l'initialisation de ClockInterface via EntityHistoryListener
        $now = new \DateTimeImmutable();
        $mockClock = new MockClock($now->modify('+4 months +1 day'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get('doctrine')->getManager();
        /** @var Signalement $signalement */
        $signalement = $entityManager->getRepository(Signalement::class)->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);
        $mailProprio = $signalement->getMailProprio();
        $mailOccupant = $signalement->getMailOccupant();

        // 3 relances déjà envoyées à chaque partie, espacées d'un mois, sans aucune réponse depuis
        foreach ([SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR, SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER] as $category) {
            foreach ([1, 2, 3] as $monthsAfter) {
                $suivi = (new Suivi())
                    ->setSignalement($signalement)
                    ->setDescription('Relance de test')
                    ->setCategory($category)
                    ->setType(SuiviCategory::getSuiviTypeForSuiviCategory($category))
                    ->setCreatedAt($now->modify("+{$monthsAfter} months"));
                $entityManager->persist($suivi);
            }
        }
        $entityManager->flush();

        // On se place 1 mois après la 3e et dernière relance : le dossier doit être clôturé
        $command = $application->find('app:remind-injonction-signalement');
        $commandTester = new CommandTester($command);
        $commandTester->execute([]);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('1 signalement clôturé pour absence de suivi de travaux.', $output);
        $this->assertStringContainsString('Aucun rappel n\'a été envoyé pour le suivi', $output);

        // Le signalement est clôturé en base avec le bon motif
        $entityManager->clear();
        $signalement = $entityManager->getRepository(Signalement::class)->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);
        $this->assertSame(SignalementStatus::INJONCTION_CLOSED, $signalement->getStatut());
        $this->assertSame(MotifCloture::ABANDON_DE_PROCEDURE_ABSENCE_DE_REPONSE, $signalement->getMotifCloture());
        $this->assertInstanceOf(\DateTimeInterface::class, $signalement->getClosedAt());
        $this->assertStringContainsString('Sans suivi des parties', (string) $signalement->getComCloture());
        /** @var UserRepository $userRepository */
        $userRepository = $container->get(UserRepository::class);
        $adminUser = $userRepository->findOneBy(['email' => $container->get(ParameterBagInterface::class)->get('user_system_email')]);
        $this->assertEquals($adminUser, $signalement->getClosedBy());

        // L'affectation en cours a également été clôturée avec le même motif
        $affectation = $signalement->getAffectations()->first();
        $this->assertNotFalse($affectation);
        $this->assertSame(AffectationStatus::CLOSED, $affectation->getStatut());
        $this->assertSame(MotifCloture::ABANDON_DE_PROCEDURE_ABSENCE_DE_REPONSE, $affectation->getMotifCloture());

        // Un suivi de clôture visible du bailleur et de l'usager a été créé
        $suivisCloture = $signalement->getSuivis()->filter(
            static fn (Suivi $suivi) => SuiviCategory::INJONCTION_BAILLEUR_CLOTURE_SANS_ACTIVITE === $suivi->getCategory()
        );
        $this->assertCount(1, $suivisCloture);

        // Il n'y a pas eu de suivi créé après ce suivi de cloture (pas de relance)
        $lastSuivi = $signalement->getSuivis()->last();
        $this->assertEquals($suivisCloture->first(), $lastSuivi);

        /** @var Suivi $suiviCloture */
        $suiviCloture = $suivisCloture->first();
        $this->assertTrue($suiviCloture->getIsVisibleForBailleur());
        $this->assertTrue($suiviCloture->getIsVisibleForUsager());

        // Le bailleur et l'usager sont notifiés par mail de la clôture (en copie cachée, comme les autres relances d'injonction)
        $closureMails = array_values(array_filter(
            self::getMailerMessages(),
            static fn ($mail) => $mail instanceof Email && str_contains($mail->getSubject() ?? '', 'Fin de la procédure concernant votre logement')
        ));
        $this->assertCount(2, $closureMails);
        $this->assertEmailAddressContains($closureMails[0], 'bcc', $mailProprio);
        $this->assertEmailAddressContains($closureMails[1], 'bcc', $mailOccupant);
    }

    public function testSignalementNotClosedUntilBothPartiesReachThreeUnansweredReminders(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);
        $container = static::getContainer();

        // Le MockClock doit être positionné avant tout flush() pour éviter l'initialisation de ClockInterface via EntityHistoryListener
        $now = new \DateTimeImmutable();
        $mockClock = new MockClock($now->modify('+4 months +1 day'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get('doctrine')->getManager();
        /** @var Signalement $signalement */
        $signalement = $entityManager->getRepository(Signalement::class)->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);

        // Message de l'usager : le rappel présent dans les fixtures n'est plus compté
        $entityManager->persist(
            (new Suivi())
                ->setSignalement($signalement)
                ->setDescription('Message de test usager')
                ->setCategory(SuiviCategory::MESSAGE_USAGER)
                ->setType(SuiviCategory::getSuiviTypeForSuiviCategory(SuiviCategory::MESSAGE_USAGER))
                ->setCreatedAt($now)
        );

        // 3 relances bailleur (dernière à +3 mois) et 3 relances usager, mais la 3e relance usager
        // n'intervient qu'à +5 mois (ex: l'usager a répondu une fois entre-temps, ce qui a repoussé sa propre série)
        foreach ([1, 2, 3] as $monthsAfter) {
            $entityManager->persist(
                (new Suivi())
                    ->setSignalement($signalement)
                    ->setDescription('Relance de test bailleur')
                    ->setCategory(SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR)
                    ->setType(SuiviCategory::getSuiviTypeForSuiviCategory(SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_BAILLEUR))
                    ->setCreatedAt($now->modify("+{$monthsAfter} months"))
            );
        }
        foreach ([1, 2, 5] as $monthsAfter) {
            $entityManager->persist(
                (new Suivi())
                    ->setSignalement($signalement)
                    ->setDescription('Relance de test usager')
                    ->setCategory(SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER)
                    ->setType(SuiviCategory::getSuiviTypeForSuiviCategory(SuiviCategory::INJONCTION_BAILLEUR_REMINDER_FOR_USAGER))
                    ->setCreatedAt($now->modify("+{$monthsAfter} months"))
            );
        }
        $entityManager->flush();

        $command = $application->find('app:remind-injonction-signalement');
        $commandTester = new CommandTester($command);

        // À +4 mois : la 3e relance bailleur (+3 mois) est assez ancienne, mais pas la 3e relance usager (+5 mois)
        // → le dossier ne doit PAS être clôturé, il faut les deux parties
        $commandTester->execute([]);
        $commandTester->assertCommandIsSuccessful();
        $this->assertStringContainsString(
            'Aucun signalement n\'a été clôturé pour absence de suivi de travaux.',
            $commandTester->getDisplay()
        );
        $entityManager->clear();
        $signalement = $entityManager->getRepository(Signalement::class)->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);
        $this->assertSame(SignalementStatus::INJONCTION_BAILLEUR, $signalement->getStatut());

        // À +6 mois : la 3e relance usager (+5 mois) est à son tour assez ancienne → le dossier est clôturé
        $mockClock->modify('+2 months');
        $commandTester->execute([]);
        $commandTester->assertCommandIsSuccessful();
        $this->assertStringContainsString(
            '1 signalement clôturé pour absence de suivi de travaux.',
            $commandTester->getDisplay()
        );
        $entityManager->clear();
        $signalement = $entityManager->getRepository(Signalement::class)->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);
        $this->assertSame(SignalementStatus::INJONCTION_CLOSED, $signalement->getStatut());
    }

    public function testSignalementClosedAfterUsagerClotureRelanceUnanswered(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);
        $container = static::getContainer();

        // Le MockClock doit être positionné avant tout flush() pour éviter l'initialisation de ClockInterface via EntityHistoryListener
        $now = new \DateTimeImmutable();
        $mockClock = new MockClock($now->modify('+16 days'));
        $container->set(ClockInterface::class, $mockClock);

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get('doctrine')->getManager();
        /** @var Signalement $signalement */
        $signalement = $entityManager->getRepository(Signalement::class)->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);
        $mailProprio = $signalement->getMailProprio();
        $mailOccupant = $signalement->getMailOccupant();

        // Le bailleur a demandé la clôture, et la relance envoyée à l'usager (+16 jours) est restée sans réponse
        $suivi = (new Suivi())
            ->setSignalement($signalement)
            ->setDescription('Relance de clôture envoyée à l\'usager')
            ->setCategory(SuiviCategory::INJONCTION_BAILLEUR_RELANCE_USAGER_CLOTURE)
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory(SuiviCategory::INJONCTION_BAILLEUR_RELANCE_USAGER_CLOTURE))
            ->setCreatedAt($now);
        $entityManager->persist($suivi);
        $entityManager->flush();

        $command = $application->find('app:remind-injonction-signalement');
        $commandTester = new CommandTester($command);
        $commandTester->execute([]);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString(sprintf('#%s closed', $signalement->getUuid()), $output);
        $this->assertStringContainsString(
            '1 rappels envoyés à l\'usager et au bailleur suite à une relance de clôture restée sans réponse depuis 15 jours.',
            $output
        );

        // Le signalement est clôturé en base avec le bon motif
        $entityManager->clear();
        $signalement = $entityManager->getRepository(Signalement::class)->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000012']);
        $this->assertSame(SignalementStatus::INJONCTION_CLOSED, $signalement->getStatut());
        $this->assertSame(MotifCloture::TRAVAUX_FAITS_OU_EN_COURS, $signalement->getMotifCloture());
        $this->assertInstanceOf(\DateTimeInterface::class, $signalement->getClosedAt());
        $this->assertStringContainsString('dossier est clôturé et réputé résolu', (string) $signalement->getComCloture());
        /** @var UserRepository $userRepository */
        $userRepository = $container->get(UserRepository::class);
        $adminUser = $userRepository->findOneBy(['email' => $container->get(ParameterBagInterface::class)->get('user_system_email')]);
        $this->assertEquals($adminUser, $signalement->getClosedBy());

        // L'affectation en cours a également été clôturée avec le même motif
        $affectation = $signalement->getAffectations()->first();
        $this->assertNotFalse($affectation);
        $this->assertSame(AffectationStatus::CLOSED, $affectation->getStatut());
        $this->assertSame(MotifCloture::TRAVAUX_FAITS_OU_EN_COURS, $affectation->getMotifCloture());

        // Un suivi de clôture visible du bailleur et de l'usager a été créé
        $suivisCloture = $signalement->getSuivis()->filter(
            static fn (Suivi $suivi) => SuiviCategory::SIGNALEMENT_IS_CLOSED === $suivi->getCategory()
        );
        $this->assertCount(1, $suivisCloture);
        /** @var Suivi $suiviCloture */
        $suiviCloture = $suivisCloture->first();
        $this->assertTrue($suiviCloture->getIsVisibleForBailleur());
        $this->assertTrue($suiviCloture->getIsVisibleForUsager());

        // Le bailleur et l'usager sont notifiés par mail de la fin de la procédure
        $closureMails = array_values(array_filter(
            self::getMailerMessages(),
            static fn ($mail) => $mail instanceof Email && str_contains($mail->getSubject() ?? '', 'Fin de la procédure concernant votre logement')
        ));
        $this->assertCount(2, $closureMails);
        $this->assertEmailAddressContains($closureMails[0], 'to', $mailOccupant);
        $this->assertEmailAddressContains($closureMails[1], 'to', $mailProprio);
    }

    public static function provideReminderSentData(): \Generator
    {
        // +2 par rapport au total historique : remindUsagerForCloture et remindUsagerForClotureAndClose
        // envoient chacun un mail de résumé admin (TYPE_CRON) à chaque exécution, même sans dossier concerné.
        yield 'One reminder, one 2 months suivi' => [
            '',
            '1 rappels "2 mois" faits pour les usagers pour des signalements avec suivi travaux.',
            '1 rappels faits pour des signalements sans réponse bailleur.',
            7,
        ];
        yield 'No reminder, no suivi' => [
            '-1 month',
            'Aucun rappel n\'a été envoyé pour le suivi',
            'Aucun rappel n\'a été envoyé pour les bailleurs.',
            5,
        ];
        yield 'One reminder, one suivi' => [
            '+1 month',
            '1 rappels faits pour les bailleurs pour des signalements avec suivi travaux.',
            '1 rappels faits pour des signalements sans réponse bailleur.',
            8,
        ];
    }
}
