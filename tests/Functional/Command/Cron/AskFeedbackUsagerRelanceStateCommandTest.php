<?php

namespace App\Tests\Functional\Command\Cron;

use App\Entity\Address;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\Suivi;
use App\Entity\Territory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

class AskFeedbackUsagerRelanceStateCommandTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private string|false $previousApp;

    protected function setUp(): void
    {
        $this->previousApp = getenv('APP');
        putenv('APP=test');

        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        // La commande traite tous les candidats. On écarte les dossiers des fixtures.
        $connection->executeStatement(
            'UPDATE signalement SET statut = :status',
            ['status' => SignalementStatus::CLOSED->value],
        );
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->entityManager)) {
                $connection = $this->entityManager->getConnection();
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
            }
        } finally {
            putenv(false === $this->previousApp ? 'APP' : 'APP='.$this->previousApp);
            parent::tearDown();
        }
    }

    public function testSendsFirstRelanceFromPersistedState(): void
    {
        $occupantEmail = 'relance-occupant@example.com';
        $signalement = $this->createRelanceCandidate($occupantEmail);

        $application = new Application(self::$kernel);
        $commandTester = new CommandTester($application->find('app:ask-feedback-usager'));
        $commandTester->execute(['--use-relance-state' => true]);

        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());

        $email = self::getMailerMessage(0);
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', $occupantEmail);

        $feedbackCount = $this->entityManager->getRepository(Suivi::class)->count([
            'signalement' => $signalement,
            'category' => SuiviCategory::ASK_FEEDBACK_SENT,
        ]);

        self::assertSame(1, $feedbackCount);
    }

    private function createRelanceCandidate(string $occupantEmail): Signalement
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        self::assertInstanceOf(Territory::class, $territory);

        $address = (new Address())
            ->setStreet('1 rue de la paix')
            ->setCity('Marseille')
            ->setCityCode('13201')
            ->setPostCode('13001')
            ->setTerritory($territory);

        $signalement = (new Signalement())
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true)
            ->setStatut(SignalementStatus::ACTIVE)
            ->setIsImported(false)
            ->setIsLogementVacant(false)
            ->setIsUsagerAbandonProcedure(false)
            ->setMailOccupant($occupantEmail)
            ->setCreatedAt($now->modify('-100 days'))
            ->setAddress($address);

        $this->entityManager->persist($address);
        $this->entityManager->persist($signalement);
        $this->entityManager->flush();

        $category = SuiviCategory::MESSAGE_PARTNER;
        $suivi = (new Suivi())
            ->setSignalement($signalement)
            ->setDescription('')
            ->setCategory($category)
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory($category))
            ->setIsVisibleForUsager(true)
            ->setCreatedAt($now->modify('-10 days'));

        $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_1))
            ->setNextRelanceAt($now->modify('-1 day'));

        $this->entityManager->persist($suivi);
        $this->entityManager->persist($state);
        $this->entityManager->flush();

        return $signalement;
    }
}
