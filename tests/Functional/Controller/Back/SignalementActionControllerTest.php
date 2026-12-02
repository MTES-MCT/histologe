<?php

namespace App\Tests\Functional\Controller\Back;

use App\Entity\Address;
use App\Entity\Affectation;
use App\Entity\Enum\AffectationStatus;
use App\Entity\Enum\DocumentType;
use App\Entity\Enum\MotifClotureUsager;
use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\ProcedureCategory;
use App\Entity\Enum\ProcedureType;
use App\Entity\Enum\RelanceType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Enum\TravauxMiseEnConformite;
use App\Entity\File;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use App\Entity\SignalementProcedure;
use App\Entity\Suivi;
use App\Entity\SuiviFile;
use App\Entity\Territory;
use App\Entity\User;
use App\Entity\UserSignalementSubscription;
use App\Repository\SignalementRepository;
use App\Repository\SignalementRelanceStateRepository;
use App\Repository\SuiviRepository;
use App\Repository\UserRepository;
use App\Repository\UserSignalementSubscriptionRepository;
use App\Service\Gouv\Rnb\Response\RnbBuilding;
use App\Service\Gouv\Rnb\RnbService;
use App\Service\MessageHelper;
use App\Tests\SessionHelper;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Routing\RouterInterface;

class SignalementActionControllerTest extends WebTestCase
{
    use SessionHelper;

    private ?KernelBrowser $client = null;
    private UserRepository $userRepository;
    private SignalementRepository $signalementRepository;
    private SuiviRepository $suiviRepository;
    private UserSignalementSubscriptionRepository $userSignalementSubscriptionRepository;
    private RouterInterface $router;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->router = static::getContainer()->get(RouterInterface::class);
        $this->userRepository = static::getContainer()->get(UserRepository::class);
        $this->suiviRepository = static::getContainer()->get(SuiviRepository::class);
        $this->signalementRepository = static::getContainer()->get(SignalementRepository::class);
        $this->userSignalementSubscriptionRepository = static::getContainer()->get(UserSignalementSubscriptionRepository::class);
        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');

        $user = $this->userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        if (isset($this->entityManager) && $this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testValidationResponseAcceptSignalementSuccess(): void
    {
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-44-01@signal-logement.fr']);
        $this->client->loginUser($user);
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2024-000000000009']);
        $route = $this->router->generate('back_signalement_accept', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'GET',
            $route,
            [
                'signalement-validation-response' => [
                    'accept' => '1',
                ],
                '_token' => $this->generateCsrfToken($this->client, 'signalement_validation_response_'.$signalement->getId()),
            ]
        );

        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.fr-notice--success p', 'Le signalement a bien été accepté.');

        $nbSuiviActive = static::getContainer()->get(SuiviRepository::class)->count(['category' => SuiviCategory::SIGNALEMENT_IS_ACTIVE, 'signalement' => $signalement]);
        $this->assertEquals(1, $nbSuiviActive);
    }

    public function testValidationResponseAcceptSignalementErrorChoiceRT(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000016']);
        $route = $this->router->generate('back_signalement_accept', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'GET',
            $route,
            [
                'signalement-validation-response' => [
                    'accept' => '1',
                ],
                '_token' => $this->generateCsrfToken($this->client, 'signalement_validation_response_'.$signalement->getId()),
            ]
        );

        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.fr-notice--alert', 'Vous devez sélectionner les responsables de territoire à abonner au dossier.');
    }

    public function testValidationResponseAcceptSignalementSuccessWithChoiceRT(): void
    {
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);
        $this->client->loginUser($user);
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000016']);
        $route = $this->router->generate('back_signalement_accept', ['uuid' => $signalement->getUuid()]);

        $agents = $this->userRepository->findActiveTerritoryAdminsInPartner($user->getPartnerInTerritory($signalement->getAddress()->getTerritory()));
        $agentIds = [];
        foreach ($agents as $agent) {
            $agentIds[] = $agent->getId();
        }
        $agentIds = array_map(static fn ($id) => (string) $id, $agentIds);

        $tokenId = 'agents_selection';

        $this->client->request('POST', $route, [
            'agents_selection' => [
                'agents' => $agentIds,
                '_token' => $this->generateCsrfToken($this->client, $tokenId),
            ],
        ]);

        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('redirect', $response);
        $this->assertArrayHasKey('url', $response);
        $this->assertTrue($response['redirect']);
        $this->assertEquals('/bo/signalements/'.$signalement->getUuid(), $response['url']);
        /** @var Session $session */
        $session = $this->client->getRequest()->getSession();
        $flashBag = $session->getFlashBag();
        $this->assertTrue($flashBag->has('success'));
        $successMessages = $flashBag->get('success');
        $this->assertEquals(['title' => 'Signalement accepté', 'message' => 'Le signalement a bien été accepté.'], $successMessages[0]);

        $nbSuiviActive = static::getContainer()->get(SuiviRepository::class)->count(['category' => SuiviCategory::SIGNALEMENT_IS_ACTIVE, 'signalement' => $signalement]);
        $this->assertEquals(1, $nbSuiviActive);

        $nbSubscriptions = $this->userSignalementSubscriptionRepository->count(['signalement' => $signalement]);
        $this->assertEquals(count($agentIds), $nbSubscriptions);
    }

    public function testValidationResponseSignalementError(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000016']);
        $route = $this->router->generate('back_signalement_deny', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'GET',
            $route,
            [
                'signalement-validation-response' => [
                    'motifRefus' => 'DOUBLON',
                    'suivi' => 'test',
                ],
                '_token' => $this->generateCsrfToken($this->client, 'signalement_validation_response_'.$signalement->getId()),
            ]
        );
        $csrfToken = $this->generateCsrfToken($this->client, 'refus_signalement');
        $this->client->request('POST', $route, [
            'refus_signalement' => [
                'motifRefus' => 'DOUBLON',
                'description' => 'test',
                '_token' => $csrfToken,
            ],
        ]);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertStringContainsString('Le message doit contenir au moins 10 caract\u00e8res.', (string) $this->client->getResponse()->getContent());
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testAddSuiviSignalementSuccess(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000006']);
        $route = $this->router->generate('back_signalement_add_suivi', ['uuid' => $signalement->getUuid()]);
        $csrfToken = $this->generateCsrfToken($this->client, 'add_suivi');

        $filesIds = $signalement->getFiles()->filter(static function (File $file) {
            return $file->isTypeDocument() && !$file->getIsSuspicious();
        })->map(static fn ($file) => $file->getId())->toArray();

        $this->client->request('POST', $route, [
            'add_suivi' => [
                'isVisibleForUsager' => '1',
                'description' => 'La procédure avance bien, nous vous tiendrons informé de la suite, bon courage !',
                'files' => $filesIds,
                '_token' => $csrfToken,
            ],
        ]);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertResponseStatusCodeSame(200);

        $lastSuiviPublic = $this->suiviRepository->findLastPublicSuivi($signalement);
        $this->assertStringContainsString('Signalement validé', $lastSuiviPublic->getDescription());

        $waitingSuivi = $this->suiviRepository->findOneBy(['signalement' => $signalement, 'waitingNotification' => true, 'isVisibleForUsager' => true]);
        $this->assertEquals(SuiviCategory::MESSAGE_PARTNER, $waitingSuivi->getCategory());
        $waitingSuivi->setWaitingNotification(false);
        $this->entityManager->flush();

        $lastSuiviPublic = $this->suiviRepository->findLastPublicSuivi($signalement);
        $this->assertStringContainsString('La procédure avance bien, nous vous tiendrons informé de la suite, bon courage !', $lastSuiviPublic->getDescription());
        $this->assertEquals(3, $lastSuiviPublic->getSuiviFiles()->count());

        $this->assertStringContainsString('<i>3 Fichiers joints :</i>', $lastSuiviPublic->getDescription());
        $this->assertEquals(3, substr_count($lastSuiviPublic->getDescription(), '<a '));

        foreach ($lastSuiviPublic->getSuiviFiles() as $suiviFile) {
            $suiviFile->setFile(null);
            break;
        }
        $this->assertEquals(2, substr_count($lastSuiviPublic->getDescription(), '<a '));
        $this->assertStringContainsString('Fichier supprimé', $lastSuiviPublic->getDescription());
    }

    public function testAddSuiviForBailleurSuccess(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['referenceInjonction' => '2364']);
        $route = $this->router->generate('back_signalement_add_suivi', ['uuid' => $signalement->getUuid()]);
        $csrfToken = $this->generateCsrfToken($this->client, 'add_suivi');

        $this->client->request('POST', $route, [
            'add_suivi' => [
                'isVisibleForUsager' => '0',
                'isVisibleForBailleur' => '1',
                'description' => 'Bonjour, voici un message à destination du bailleur.',
                'files' => [],
                '_token' => $csrfToken,
            ],
        ]);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertResponseStatusCodeSame(200);

        $lastSuivi = $signalement->getSuivis()->last();
        $this->assertInstanceOf(Suivi::class, $lastSuivi);
        $this->assertStringContainsString('Bonjour, voici un message à destination du bailleur.', $lastSuivi->getDescription());
        $this->assertTrue($lastSuivi->getIsVisibleForBailleur());
        $this->assertTrue($lastSuivi->isWaitingNotification());
    }

    public function testAddSuiviSignalementErrorInvalidFiles(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000006']);
        $route = $this->router->generate('back_signalement_add_suivi', ['uuid' => $signalement->getUuid()]);
        $csrfToken = $this->generateCsrfToken($this->client, 'add_suivi');
        $this->client->request('POST', $route, [
            'add_suivi' => [
                'isVisibleForUsager' => '1',
                'description' => 'La procédure avance bien, nous vous tiendrons informé de la suite, bon courage !',
                'files' => [1, 2],
                '_token' => $csrfToken,
            ],
        ]);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertResponseStatusCodeSame(400);
        $this->assertStringContainsString('Le choix s\u00e9lectionn\u00e9 est invalide.', (string) $this->client->getResponse()->getContent());
    }

    public function testAddSuiviSignalementError(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000006']);
        $route = $this->router->generate('back_signalement_add_suivi', ['uuid' => $signalement->getUuid()]);
        $csrfToken = $this->generateCsrfToken($this->client, 'add_suivi');
        $this->client->request('POST', $route, [
            'add_suivi' => [
                'description' => 'Je v',
                'isVisibleForUsager' => '1',
                '_token' => $csrfToken,
            ],
        ]);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertStringContainsString('Le contenu du suivi doit contenir au moins 10 caract\u00e8res.', (string) $this->client->getResponse()->getContent());
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testDeleteSuiviLogical(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000006']);

        $route = $this->router->generate('back_signalement_delete_suivi', ['uuid' => $signalement->getUuid()]);
        $this->client->request('GET', $route);

        $description = 'Un petit message de rappel afin d&#039;y revenir plus tard';
        $suivi = $this->suiviRepository->findOneBy(['description' => $description]);
        $suivi->setCreatedAt(new \DateTimeImmutable('-2 hours'));
        $this->client->getContainer()->get('doctrine')->getManager()->flush();

        $this->client->request(
            'POST',
            $route.'?suivi='.$suivi->getId(),
            [
                '_token' => $this->generateCsrfToken($this->client, 'signalement_delete_suivi_'.$signalement->getId()),
            ]
        );

        $suivi = $this->suiviRepository->findOneBy(['description' => $description]);
        $this->assertNotNull($suivi->getDeletedAt());
        $this->assertNotNull($suivi->getDeletedBy());
        $this->assertNotEquals($description, $suivi->getDescription());
        $this->assertStringContainsString(Suivi::DESCRIPTION_DELETED, $suivi->getDescription());
        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('stayOnPage', $response);
        $this->assertArrayHasKey('flashMessages', $response);
        $this->assertArrayHasKey('htmlTargetContents', $response);
        $this->assertArrayHasKey('functions', $response);
        $this->assertTrue($response['stayOnPage']);
        $this->assertEquals([['name' => 'applyFilter']], $response['functions']);
        $msgFlash = 'Le suivi a été supprimé.';
        $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);
    }

    public function testDeleteSuiviPhysical(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000006']);

        $route = $this->router->generate('back_signalement_delete_suivi', ['uuid' => $signalement->getUuid()]);
        $this->client->request('GET', $route);

        $description = 'Un petit message de rappel afin d&#039;y revenir plus tard';
        $suivi = $this->suiviRepository->findOneBy(['description' => $description]);
        $suivi->setCreatedAt(new \DateTimeImmutable('-2 minutes'));
        $this->client->getContainer()->get('doctrine')->getManager()->flush();

        $this->client->request(
            'POST',
            $route.'?suivi='.$suivi->getId(),
            [
                '_token' => $this->generateCsrfToken($this->client, 'signalement_delete_suivi_'.$signalement->getId()),
            ]
        );

        $suivi = $this->suiviRepository->findOneBy(['description' => $description]);
        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('stayOnPage', $response);
        $this->assertArrayHasKey('flashMessages', $response);
        $this->assertArrayHasKey('htmlTargetContents', $response);
        $this->assertArrayHasKey('functions', $response);
        $this->assertTrue($response['stayOnPage']);
        $this->assertEquals([['name' => 'applyFilter']], $response['functions']);
        $msgFlash = 'Le suivi a été supprimé.';
        $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);
    }

    public function testEditSuiviSuccess(): void
    {
        $description = 'Un petit message de rappel afin d&#039;y revenir plus tard';
        $suivi = $this->suiviRepository->findOneBy(['description' => $description]);
        $suivi->setCreatedAt(new \DateTimeImmutable('-2 minutes'));
        $this->client->getContainer()->get('doctrine')->getManager()->flush();

        $suiviId = $suivi->getId();
        $route = $this->router->generate('back_signalement_edit_suivi', ['suivi' => $suiviId]);

        $this->client->request(
            'POST',
            $route,
            [
                'edit_suivi' => [
                    'isVisibleForUsager' => '1',
                    'description' => 'Un message de suivi modifié',
                    '_token' => $this->generateCsrfToken($this->client, 'edit_suivi'),
                ],
            ]
        );
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertResponseStatusCodeSame(200);
        $suivi = $this->suiviRepository->find($suiviId);
        $this->assertEquals('Un message de suivi modifié', $suivi->getDescription());
        $this->assertTrue($suivi->getIsVisibleForUsager());
    }

    public function testEditSuiviWithEmptyDescription(): void
    {
        $description = 'Un petit message de rappel afin d&#039;y revenir plus tard';
        $suivi = $this->suiviRepository->findOneBy(['description' => $description]);
        $suivi->setCreatedAt(new \DateTimeImmutable('-2 minutes'));
        $this->client->getContainer()->get('doctrine')->getManager()->flush();

        $route = $this->router->generate('back_signalement_edit_suivi', ['suivi' => $suivi->getId()]);

        $this->client->request('POST', $route, [
            'edit_suivi' => [
                'isVisibleForUsager' => '1',
                'description' => '',
                '_token' => $this->generateCsrfToken($this->client, 'edit_suivi'),
            ],
        ]);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertStringContainsString('Cette valeur ne doit pas \u00eatre vide.', (string) $this->client->getResponse()->getContent());
    }

    public function testEditSuiviExpired(): void
    {
        $description = 'Un petit message de rappel afin d&#039;y revenir plus tard';
        $suivi = $this->suiviRepository->findOneBy(['description' => $description]);
        $suivi->setCreatedAt(new \DateTimeImmutable('-30 minutes'));
        $this->client->getContainer()->get('doctrine')->getManager()->flush();

        $suiviId = $suivi->getId();
        $route = $this->router->generate('back_signalement_edit_suivi', ['suivi' => $suiviId]);

        $this->client->request(
            'POST',
            $route,
            [
                'edit_suivi' => [
                    'isVisibleForUsager' => '1',
                    'description' => 'Un message de suivi modifié',
                    '_token' => $this->generateCsrfToken($this->client, 'edit_suivi'),
                ],
            ]
        );
        $this->assertResponseStatusCodeSame(403);
    }

    public function testEditSuiviUnauthorized(): void
    {
        $suivi = $this->suiviRepository->findOneBy(['category' => 'SIGNALEMENT_IS_ACTIVE']);
        $suivi->setCreatedAt(new \DateTimeImmutable('-2 minutes'));
        $this->client->getContainer()->get('doctrine')->getManager()->flush();

        $suiviId = $suivi->getId();
        $route = $this->router->generate('back_signalement_edit_suivi', ['suivi' => $suiviId]);

        $this->client->request(
            'POST',
            $route,
            [
                'edit_suivi' => [
                    'isVisibleForUsager' => '1',
                    'description' => 'Un message de suivi modifié',
                    '_token' => $this->generateCsrfToken($this->client, 'edit_suivi'),
                ],
            ]
        );
        $this->assertResponseStatusCodeSame(403);
    }

    public function testEditSuiviRecalculatesAndPersistsStateWhenVisibilityChanges(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $user = $this->userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $this->client->loginUser($user);
        $signalement = $this->createSignalementForRelanceMutation();
        $suiviCreatedAt = $this->dateAtSecondPrecision('-2 minutes');
        $suivi = $this->createEditableSuivi($signalement, $user, $suiviCreatedAt, false);
        $this->entityManager->persist($suivi);
        $this->entityManager->flush();
        $signalementId = $signalement->getId();
        $suiviId = $suivi->getId();

        $this->editSuivi($suiviId, true, 'Visibilité activée pour le suivi.');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $state = $this->findRelanceState($signalementId);
        self::assertInstanceOf(SignalementRelanceState::class, $state);
        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertEquals($suiviCreatedAt->modify('+45 days'), $state->getNextRelanceAt());
        self::assertNull($state->getLastRelanceAt());
        $stateId = $state->getId();

        $this->editSuivi($suiviId, false, 'Visibilité désactivée pour le suivi.');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->entityManager->clear();
        $persistedSuivi = $this->suiviRepository->find($suiviId);
        self::assertInstanceOf(Suivi::class, $persistedSuivi);
        self::assertFalse($persistedSuivi->getIsVisibleForUsager());
        $state = $this->findRelanceState($signalementId);
        self::assertInstanceOf(SignalementRelanceState::class, $state);
        self::assertSame($stateId, $state->getId());
        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertNull($state->getNextRelanceAt());
        self::assertNull($state->getLastRelanceAt());
    }

    public function testEditSuiviDoesNotRecalculateWhenOnlyDescriptionAndFilesChange(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $user = $this->userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $this->client->loginUser($user);
        $signalement = $this->createSignalementForRelanceMutation();
        $existingFile = $this->createRelanceDocument($signalement, 'document-initial');
        $replacementFile = $this->createRelanceDocument($signalement, 'document-remplacement');
        $suivi = $this->createEditableSuivi($signalement, $user, $this->dateAtSecondPrecision('-2 minutes'), true);
        $suiviFile = (new SuiviFile())->setFile($existingFile)->setTitle($existingFile->getTitle());
        $suivi->addSuiviFile($suiviFile);
        $staleDate = new \DateTimeImmutable('2024-01-01 12:00:00');
        $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_2))
            ->setNextRelanceAt($staleDate)
            ->setLastRelanceAt($staleDate->modify('-30 days'));
        $this->entityManager->persist($suivi);
        $this->entityManager->persist($suiviFile);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $signalementId = $signalement->getId();
        $suiviId = $suivi->getId();
        $stateId = $state->getId();
        $existingFileId = $existingFile->getId();
        $replacementFileId = $replacementFile->getId();

        $this->entityManager->clear();
        $persistedSuivi = $this->suiviRepository->find($suiviId);
        self::assertInstanceOf(Suivi::class, $persistedSuivi);
        self::assertCount(1, $persistedSuivi->getSuiviFiles());
        $persistedSuiviFile = $persistedSuivi->getSuiviFiles()->first();
        self::assertInstanceOf(SuiviFile::class, $persistedSuiviFile);
        self::assertInstanceOf(File::class, $persistedSuiviFile->getFile());
        self::assertSame($existingFileId, $persistedSuiviFile->getFile()->getId());

        $this->editSuivi($suiviId, true, 'Description modifiée sans changer la visibilité.', [$replacementFileId]);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->entityManager->clear();
        $persistedSuivi = $this->suiviRepository->find($suiviId);
        self::assertInstanceOf(Suivi::class, $persistedSuivi);
        self::assertCount(1, $persistedSuivi->getSuiviFiles());
        $persistedSuiviFile = $persistedSuivi->getSuiviFiles()->first();
        self::assertInstanceOf(SuiviFile::class, $persistedSuiviFile);
        self::assertInstanceOf(File::class, $persistedSuiviFile->getFile());
        self::assertSame($replacementFileId, $persistedSuiviFile->getFile()->getId());
        $persistedState = $this->findRelanceState($signalementId);
        self::assertInstanceOf(SignalementRelanceState::class, $persistedState);
        self::assertSame($stateId, $persistedState->getId());
        self::assertSame(RelanceType::RELANCE_2, $persistedState->getNextRelanceType());
        self::assertEquals($staleDate, $persistedState->getNextRelanceAt());
        self::assertEquals($staleDate->modify('-30 days'), $persistedState->getLastRelanceAt());
    }

    public function testPhysicalDeletionOfLastVisibleSuiviCreatesUnscheduledState(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $signalement = $this->createSignalementForRelanceMutation();
        $suivi = $this->createRelevantSuivi($signalement, SuiviCategory::MESSAGE_USAGER, new \DateTimeImmutable('-2 minutes'), true);
        $this->entityManager->persist($suivi);
        $this->entityManager->flush();
        $signalementId = $signalement->getId();
        $suiviId = $suivi->getId();
        $persistedSuivis = $this->suiviRepository->findBy(['signalement' => $signalement]);
        self::assertCount(1, $persistedSuivis);
        self::assertSame($suiviId, $persistedSuivis[0]->getId());

        $this->deleteSuivi($signalement, $suiviId);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(Suivi::class, $suiviId));
        $state = $this->findRelanceState($signalementId);
        self::assertInstanceOf(SignalementRelanceState::class, $state);
        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertNull($state->getNextRelanceAt());
        self::assertNull($state->getLastRelanceAt());
    }

    public function testPhysicalDeletionOfFeedbackRecalculatesExistingState(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $signalement = $this->createSignalementForRelanceMutation();
        $lastVisibleSuiviAt = new \DateTimeImmutable('2025-01-01 12:00:00');
        $this->entityManager->persist($this->createRelevantSuivi($signalement, SuiviCategory::MESSAGE_USAGER, $lastVisibleSuiviAt, true));
        $feedbackCreatedAt = $this->dateAtSecondPrecision('-2 minutes');
        $feedback = $this->createRelevantSuivi($signalement, SuiviCategory::ASK_FEEDBACK_SENT, $feedbackCreatedAt);
        $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_2))
            ->setNextRelanceAt($feedbackCreatedAt->modify('+30 days'))
            ->setLastRelanceAt($feedbackCreatedAt);
        $this->entityManager->persist($feedback);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $signalementId = $signalement->getId();
        $feedbackId = $feedback->getId();

        $this->deleteSuivi($signalement, $feedbackId);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(Suivi::class, $feedbackId));
        $state = $this->findRelanceState($signalementId);
        self::assertInstanceOf(SignalementRelanceState::class, $state);
        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertEquals($lastVisibleSuiviAt->modify('+45 days'), $state->getNextRelanceAt());
        self::assertNull($state->getLastRelanceAt());
    }

    public function testPhysicalDeletionOfInternalSuiviDoesNotRecalculate(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $signalement = $this->createSignalementForRelanceMutation();
        $suivi = $this->createRelevantSuivi($signalement, SuiviCategory::INTERVENTION_PLANNED_REMINDER, new \DateTimeImmutable('-2 minutes'));
        $staleDate = new \DateTimeImmutable('2024-01-01 12:00:00');
        $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_LOOP))
            ->setNextRelanceAt($staleDate)
            ->setLastRelanceAt($staleDate);
        $this->entityManager->persist($suivi);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $signalementId = $signalement->getId();
        $suiviId = $suivi->getId();
        $stateId = $state->getId();

        $this->deleteSuivi($signalement, $suiviId);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(Suivi::class, $suiviId));
        $state = $this->findRelanceState($signalementId);
        self::assertInstanceOf(SignalementRelanceState::class, $state);
        self::assertSame($stateId, $state->getId());
        self::assertSame(RelanceType::RELANCE_LOOP, $state->getNextRelanceType());
        self::assertEquals($staleDate, $state->getNextRelanceAt());
        self::assertEquals($staleDate, $state->getLastRelanceAt());
    }

    public function testLogicalDeletionDoesNotRecalculate(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $signalement = $this->createSignalementForRelanceMutation();
        $suivi = $this->createRelevantSuivi($signalement, SuiviCategory::MESSAGE_USAGER, new \DateTimeImmutable('-2 hours'), true);
        $staleDate = new \DateTimeImmutable('2024-01-01 12:00:00');
        $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_LOOP))
            ->setNextRelanceAt($staleDate)
            ->setLastRelanceAt($staleDate);
        $this->entityManager->persist($suivi);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $signalementId = $signalement->getId();
        $suiviId = $suivi->getId();
        $stateId = $state->getId();

        $this->deleteSuivi($signalement, $suiviId);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $persistedSuivi = $this->entityManager->find(Suivi::class, $suiviId);
        self::assertInstanceOf(Suivi::class, $persistedSuivi);
        self::assertNotNull($persistedSuivi->getDeletedAt());
        $state = $this->findRelanceState($signalementId);
        self::assertInstanceOf(SignalementRelanceState::class, $state);
        self::assertSame($stateId, $state->getId());
        self::assertSame(RelanceType::RELANCE_LOOP, $state->getNextRelanceType());
        self::assertEquals($staleDate, $state->getNextRelanceAt());
        self::assertEquals($staleDate, $state->getLastRelanceAt());
    }

    public function testPhysicalDeletionCanRemoveTheFeedbackThatEstablishedLoop(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $signalement = $this->createSignalementForRelanceMutation();
        $this->entityManager->persist($this->createRelevantSuivi($signalement, SuiviCategory::MESSAGE_USAGER, new \DateTimeImmutable('-1 day'), true));
        $this->entityManager->persist($this->createRelevantSuivi($signalement, SuiviCategory::ASK_FEEDBACK_SENT, $this->dateAtSecondPrecision('-3 minutes')));
        $secondFeedback = $this->createRelevantSuivi($signalement, SuiviCategory::ASK_FEEDBACK_SENT, $this->dateAtSecondPrecision('-2 minutes'));
        $lastFeedbackAt = $this->dateAtSecondPrecision('-1 minute');
        $lastFeedback = $this->createRelevantSuivi($signalement, SuiviCategory::ASK_FEEDBACK_SENT, $lastFeedbackAt);
        $staleDate = new \DateTimeImmutable('2024-01-01 12:00:00');
        $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_LOOP))
            ->setNextRelanceAt($staleDate)
            ->setLastRelanceAt($staleDate);
        $this->entityManager->persist($secondFeedback);
        $this->entityManager->persist($lastFeedback);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $signalementId = $signalement->getId();
        $lastFeedbackId = $lastFeedback->getId();
        $secondFeedbackAt = $secondFeedback->getCreatedAt();

        $this->deleteSuivi($signalement, $lastFeedbackId);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(Suivi::class, $lastFeedbackId));
        $state = $this->findRelanceState($signalementId);
        self::assertInstanceOf(SignalementRelanceState::class, $state);
        self::assertSame(RelanceType::RELANCE_3, $state->getNextRelanceType());
        self::assertEquals($secondFeedbackAt->modify('+30 days'), $state->getNextRelanceAt());
        self::assertEquals($secondFeedbackAt, $state->getLastRelanceAt());
    }

    public function testEditAndPhysicalDeletionDoNotRecalculateOutsideTheDefinedScope(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $user = $this->userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        self::assertInstanceOf(User::class, $user);
        $this->client->loginUser($user);

        foreach ([
            [SignalementStatus::CLOSED, false],
            [SignalementStatus::ACTIVE, true],
            [SignalementStatus::ACTIVE, null],
        ] as [$status, $isImported]) {
            $createdBy = $this->userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
            self::assertInstanceOf(User::class, $createdBy);
            $signalement = $this->createSignalementForRelanceMutation($status, $isImported);
            $editSuivi = $this->createEditableSuivi($signalement, $createdBy, new \DateTimeImmutable('-2 minutes'), false);
            $deleteSuivi = $this->createRelevantSuivi($signalement, SuiviCategory::MESSAGE_USAGER, new \DateTimeImmutable('-2 minutes'), true);
            $staleDate = new \DateTimeImmutable('2024-01-01 12:00:00');
            $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_LOOP))
                ->setNextRelanceAt($staleDate)
                ->setLastRelanceAt($staleDate);
            $this->entityManager->persist($editSuivi);
            $this->entityManager->persist($deleteSuivi);
            $this->entityManager->persist($state);
            $this->entityManager->flush();
            $signalementId = $signalement->getId();
            $editSuiviId = $editSuivi->getId();
            $deleteSuiviId = $deleteSuivi->getId();
            $stateId = $state->getId();

            $this->editSuivi($editSuiviId, true, 'Visibilité changée hors périmètre.');
            $this->assertResponseStatusCodeSame(Response::HTTP_OK);
            $state = $this->findRelanceState($signalementId);
            self::assertInstanceOf(SignalementRelanceState::class, $state);
            self::assertSame($stateId, $state->getId());
            self::assertSame(RelanceType::RELANCE_LOOP, $state->getNextRelanceType());
            self::assertEquals($staleDate, $state->getNextRelanceAt());

            $signalement = $this->entityManager->find(Signalement::class, $signalementId);
            $this->deleteSuivi($signalement, $deleteSuiviId);
            $this->assertResponseStatusCodeSame(Response::HTTP_OK);
            $state = $this->findRelanceState($signalementId);
            self::assertInstanceOf(SignalementRelanceState::class, $state);
            self::assertSame($stateId, $state->getId());
            self::assertSame(RelanceType::RELANCE_LOOP, $state->getNextRelanceType());
            self::assertEquals($staleDate, $state->getNextRelanceAt());
            self::assertEquals($staleDate, $state->getLastRelanceAt());
        }
    }

    #[DataProvider('provideSignalementToSetRnbId')]
    public function testSetRnbId(string $uuid, bool $isGeolocUpdated): void
    {
        $buildingData = json_decode((string) file_get_contents(__DIR__.'/../../../files/betagouv/get_api_rnb_buildings_response.json'), true);
        $building = new RnbBuilding($buildingData['results'][0]);
        $rnbService = $this->createMock(RnbService::class);
        if ($isGeolocUpdated) {
            $rnbService->expects($this->once())
            ->method('getBuilding')
            ->willReturn($building);
        } else {
            $rnbService->expects($this->never())
            ->method('getBuilding');
        }
        static::getContainer()->set(RnbService::class, $rnbService);

        $signalement = $this->signalementRepository->findOneBy(['uuid' => $uuid]);

        $route = $this->router->generate('back_signalement_set_rnb', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'POST',
            $route,
            [
                'rnbId' => 'FQYN6F6WPEJ8',
                '_token' => $this->generateCsrfToken($this->client, 'signalement_set_rnb_'.$signalement->getUuid()),
            ]
        );
        if ($isGeolocUpdated) {
            $this->assertEquals('FQYN6F6WPEJ8', $signalement->getRnbIdOccupant());
            $this->assertEquals(['lat' => 44.05309187516625, 'lng' => 4.141756415466935], $signalement->getGeoloc());
        } else {
            $this->assertNull($signalement->getRnbIdOccupant());
        }
        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        if ($isGeolocUpdated) {
            $this->assertArrayHasKey('stayOnPage', $response);
            $this->assertArrayHasKey('flashMessages', $response);
            $this->assertArrayHasKey('closeModal', $response);
            $this->assertArrayHasKey('htmlTargetContents', $response);
            $this->assertTrue($response['stayOnPage']);
            $msgFlash = 'Le bâtiment a bien été mis à jour.';
            $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);
        } else {
            $this->assertArrayHasKey('stayOnPage', $response);
            $this->assertArrayHasKey('flashMessages', $response);
            $this->assertTrue($response['stayOnPage']);
            $msgFlash = 'Le signalement a déjà une géolocalisation.';
            $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);
        }
    }

    public static function provideSignalementToSetRnbId(): \Generator
    {
        yield 'Signalement without geoloc' => ['00000000-0000-0000-2025-000000000004', true];
        yield 'Signalement with geoloc' => ['00000000-0000-0000-2025-000000000003', false];
    }

    public function testSubscribeAndUnsubscribeAlone(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2023-12']);
        $user = $this->userRepository->findOneBy(['email' => 'user-13-05@signal-logement.fr']);
        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_subscribe', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'GET',
            $route,
            [
                '_token' => $this->generateCsrfToken($this->client, 'subscribe'),
            ]
        );
        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());
        /** @var Session $session */
        $session = $this->client->getRequest()->getSession();
        $flashBag = $session->getFlashBag();
        $this->assertTrue($flashBag->has('success'));
        $flashMsg = [
            'title' => 'Abonnement au dossier',
            'message' => 'Vous avez rejoint le dossier, vous apparaissez maintenant dans la liste des agents abonnés au dossier.
        Le dossier apparaît dans vos dossiers sur votre tableau de bord et vous recevrez les mises à jour du dossier.',
        ];
        $this->assertEquals($flashMsg, $flashBag->get('success')[0]);

        $sub = $this->userSignalementSubscriptionRepository->findOneBy(['user' => $user, 'signalement' => $signalement]);
        $this->assertNotNull($sub);

        $route = $this->router->generate('back_signalement_unsubscribe', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'GET',
            $route,
            [
                '_token' => $this->generateCsrfToken($this->client, 'unsubscribe'),
            ]
        );
        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());

        /** @var Session $session */
        $session = $this->client->getRequest()->getSession();
        $flashBag = $session->getFlashBag();
        $this->assertTrue($flashBag->has('error'));
        $this->assertEquals('Vous ne pouvez pas quitter un dossier étant seul agent de votre partenaire.', $flashBag->get('error')[0]);

        $sub = $this->userSignalementSubscriptionRepository->findOneBy(['user' => $user, 'signalement' => $signalement]);
        $this->assertNotNull($sub);
    }

    public function testSubscribeAndUnsubscribe(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2022-10']);
        $user = $this->userRepository->findOneBy(['email' => 'user-13-02@signal-logement.fr']);
        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_subscribe', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'GET',
            $route,
            [
                '_token' => $this->generateCsrfToken($this->client, 'subscribe'),
            ]
        );
        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());
        $sub = $this->userSignalementSubscriptionRepository->findOneBy(['user' => $user, 'signalement' => $signalement]);
        $this->assertNotNull($sub);

        $route = $this->router->generate('back_signalement_unsubscribe', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'GET',
            $route,
            [
                '_token' => $this->generateCsrfToken($this->client, 'unsubscribe'),
            ]
        );
        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());
        $sub = $this->userSignalementSubscriptionRepository->findOneBy(['user' => $user, 'signalement' => $signalement]);
        $this->assertNull($sub);
    }

    public function testSubscribeOnUnaffected(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2023-120']);
        $user = $this->userRepository->findOneBy(['email' => 'user-13-05@signal-logement.fr']);
        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_subscribe', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'GET',
            $route,
            [
                '_token' => $this->generateCsrfToken($this->client, 'subscribe'),
            ]
        );
        $this->assertResponseStatusCodeSame(403);
    }

    public function testSubscribeAndUnsubscribeAndTransfer(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2024-06']);
        $user = $this->userRepository->findOneBy(['email' => 'user-partenaire-34-02@signal-logement.fr']);
        $territory = $signalement->getAddress()->getTerritory();
        $partner = $user->getPartnerInTerritory($territory);

        $affectation = (new Affectation())->setPartner($partner)
            ->setSignalement($signalement)
            ->setStatut(AffectationStatus::WAIT)
            ->setTerritory($territory);

        $signalement->addAffectation($affectation);
        $em = static::getContainer()->get('doctrine')->getManager();
        $em->persist($affectation);
        $em->flush();
        $em->refresh($affectation);
        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_subscribe', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'GET',
            $route,
            [
                '_token' => $this->generateCsrfToken($this->client, 'subscribe'),
            ]
        );
        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());
        $sub = $this->userSignalementSubscriptionRepository->findOneBy(['user' => $user, 'signalement' => $signalement]);
        $this->assertNotNull($sub);
        $partnerUsers = $partner->getUsers();
        $otherAgent = $partnerUsers->filter(static fn ($u) => $u->getId() !== $user->getId())->first();
        if (!$otherAgent) {
            $this->fail('No other agent found for the partner');
        }

        $route = $this->router->generate('back_signalement_unsubscribe', ['uuid' => $signalement->getUuid()]);

        $this->client->request('POST', $route, [
            'agents_selection' => [
                'agents' => [$otherAgent->getId()],
                '_token' => $this->generateCsrfToken($this->client, 'agents_selection'),
            ],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertNull($this->userSignalementSubscriptionRepository->findOneBy(['user' => $user, 'signalement' => $signalement]));
        $this->assertNotNull($this->userSignalementSubscriptionRepository->findOneBy(['user' => $otherAgent, 'signalement' => $signalement]));
    }

    public function testUnsubscribeWithInvalidCsrfToken(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2022-10']);
        $user = $this->userRepository->findOneBy(['email' => 'user-13-02@signal-logement.fr']);
        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_unsubscribe', ['uuid' => $signalement->getUuid()]);

        $this->client->request('GET', $route, [
            '_token' => 'invalid_token',
        ]);

        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());

        /** @var Session $session */
        $session = $this->client->getRequest()->getSession();
        $flashBag = $session->getFlashBag();
        $this->assertTrue($flashBag->has('error'));
        $this->assertEquals(MessageHelper::ERROR_MESSAGE_CSRF, $flashBag->get('error')[0]);

        $sub = $this->userSignalementSubscriptionRepository->findOneBy([
            'user' => $user,
            'signalement' => $signalement,
        ]);
        $this->assertNotNull($sub);
    }

    public function testSubscribeList(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2024-08']);
        $user = $this->userRepository->findOneBy(['email' => 'user-partenaire-34-02@signal-logement.fr']);
        $this->client->loginUser($user);
        $sub = new UserSignalementSubscription();
        $sub->setSignalement($signalement);
        $sub->setUser($user);
        $sub->setCreatedBy($user);
        $em = static::getContainer()->get('doctrine')->getManager();
        $em->persist($sub);
        $em->flush();

        $userToSubscribe = $this->userRepository->findOneBy(['email' => 'user-partenaire-multi-ter-34-30@signal-logement.fr']);
        $this->assertNull($this->userSignalementSubscriptionRepository->findOneBy(['user' => $userToSubscribe, 'signalement' => $signalement]));

        $route = $this->router->generate('back_signalement_subscribe_list', ['uuid' => $signalement->getUuid()]);

        $this->client->request('POST', $route, [
            'agents_selection' => [
                'agents' => [$userToSubscribe->getId()],
                '_token' => $this->generateCsrfToken($this->client, 'agents_selection'),
            ],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertNotNull($this->userSignalementSubscriptionRepository->findOneBy(['user' => $userToSubscribe, 'signalement' => $signalement]));
    }

    public function testAddProcedureEngageeForRT(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2025-04']);
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-30@signal-logement.fr']);

        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_edit_procedure_engagee', ['uuid' => $signalement->getUuid()]);
        $this->client->request('POST', $route, [
            'procedure_engagee' => [
                'procedureEngagees' => [
                    ProcedureType::NON_DECENCE->value,
                    ProcedureType::RSD->value,
                    ProcedureType::AUTRE->value,
                ],
                'commentaire' => 'Commentaire de test ajout de procédure.',
                '_token' => $this->generateCsrfToken($this->client, 'procedure_engagee'),
            ],
        ]);

        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('stayOnPage', $response);
        $this->assertArrayHasKey('flashMessages', $response);
        $this->assertArrayHasKey('closeModal', $response);
        $this->assertArrayHasKey('htmlTargetContents', $response);
        $this->assertArrayHasKey('functions', $response);
        $this->assertTrue($response['stayOnPage']);
        $this->assertTrue($response['closeModal']);
        $msgFlash = 'Les procédures à engager ont bien été définies.';
        $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);
        $this->assertEmailCount(0);

        $existingSuivi = $this->suiviRepository->findOneBy(['signalement' => $signalement, 'category' => SuiviCategory::ADD_OR_EDIT_PROCEDURE_ENGAGEE]);
        $this->assertNotNull($existingSuivi);
        $this->assertStringContainsString('a défini les procédures suivantes à engager sur le dossier', $existingSuivi->getDescription());
        $this->assertStringContainsString('Commentaire de test ajout de procédure.', $existingSuivi->getDescription());
    }

    public function testAddProcedureEngageeForRTOnSignalementClosed(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2025-07']);
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-30@signal-logement.fr']);

        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_edit_procedure_engagee', ['uuid' => $signalement->getUuid()]);
        $this->client->request('POST', $route, [
            'procedure_engagee' => [
                'procedureEngagees' => [
                    ProcedureType::NON_DECENCE->value,
                    ProcedureType::RSD->value,
                    ProcedureType::AUTRE->value,
                ],
                'commentaire' => 'Commentaire de test ajout de procédure.',
                '_token' => $this->generateCsrfToken($this->client, 'procedure_engagee'),
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testEditProcedureEngageeForRT(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2024-12']);
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-30@signal-logement.fr']);

        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_edit_procedure_engagee', ['uuid' => $signalement->getUuid()]);
        $this->client->request('POST', $route, [
            'procedure_engagee' => [
                'procedureEngagees' => [
                    ProcedureType::NON_DECENCE->value,
                    ProcedureType::RSD->value,
                    ProcedureType::AUTRE->value,
                ],
                'commentaire' => 'Commentaire de test édition de procédure.',
                '_token' => $this->generateCsrfToken($this->client, 'procedure_engagee'),
            ],
        ]);

        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('stayOnPage', $response);
        $this->assertArrayHasKey('flashMessages', $response);
        $this->assertArrayHasKey('closeModal', $response);
        $this->assertArrayHasKey('htmlTargetContents', $response);
        $this->assertArrayHasKey('functions', $response);
        $this->assertTrue($response['stayOnPage']);
        $this->assertTrue($response['closeModal']);
        $msgFlash = 'Les procédures à engager ont bien été modifiées.';
        $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);
        $this->assertEmailCount(1);

        $existingSuivi = $this->suiviRepository->findOneBy(['signalement' => $signalement, 'category' => SuiviCategory::ADD_OR_EDIT_PROCEDURE_ENGAGEE]);
        $this->assertNotNull($existingSuivi);
        $this->assertStringContainsString('a mis à jour les procédures à engager sur le dossier', $existingSuivi->getDescription());
        $this->assertStringContainsString('Commentaire de test édition de procédure.', $existingSuivi->getDescription());
    }

    public function testEditProcedureEngageeForAgent(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2024-12']);
        $user = $this->userRepository->findOneBy(['email' => 'user-partenaire-30@signal-logement.fr']);

        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_edit_procedure_engagee', ['uuid' => $signalement->getUuid()]);
        $this->client->request('POST', $route, [
            'procedure_engagee' => [
                'procedureEngagees' => [
                    ProcedureType::NON_DECENCE->value,
                    ProcedureType::RSD->value,
                    ProcedureType::AUTRE->value,
                ],
                'commentaire' => 'Commentaire de test ajout de procédure.',
                '_token' => $this->generateCsrfToken($this->client, 'procedure_engagee'),
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testDeleteProcedureEngageeForRT(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2024-12']);
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-30@signal-logement.fr']);

        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_delete_procedure_engagee', ['uuid' => $signalement->getUuid()]);

        $this->client->request('POST', $route, [
            '_token' => $this->generateCsrfToken($this->client, 'delete-procedure-engagee'.$signalement->getUuid()),
        ]);

        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('stayOnPage', $response);
        $this->assertArrayHasKey('flashMessages', $response);
        $this->assertArrayHasKey('closeModal', $response);
        $this->assertArrayHasKey('htmlTargetContents', $response);
        $this->assertArrayHasKey('functions', $response);
        $this->assertTrue($response['stayOnPage']);
        $this->assertTrue($response['closeModal']);
        $msgFlash = 'Les procédures à engager ont bien été supprimées.';
        $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);
        $this->assertEmailCount(1);

        $existingSuivi = $this->suiviRepository->findOneBy(['signalement' => $signalement, 'category' => SuiviCategory::DELETE_PROCEDURE_ENGAGEE]);
        $this->assertNotNull($existingSuivi);
    }

    public function testDeleteProcedureEngageeForAgent(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2024-12']);
        $user = $this->userRepository->findOneBy(['email' => 'user-partenaire-30@signal-logement.fr']);

        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_delete_procedure_engagee', ['uuid' => $signalement->getUuid()]);

        $this->client->request('POST', $route, [
            '_token' => $this->generateCsrfToken($this->client, 'delete-procedure-engagee'.$signalement->getUuid()),
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testReopenAllSignalementClosedResetsClotureValues(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['reference' => '2023-1']);
        $this->assertSame(SignalementStatus::CLOSED, $signalement->getStatut());

        $signalement
            ->setComCloture('Commentaire de clôture')
            ->setDepartOccupantAt(new \DateTimeImmutable('-1 month'))
            ->setMotifClotureUsager(MotifClotureUsager::TRAVAUX_FAITS_OU_EN_COURS)
            ->setTravauxMiseEnConformiteUsager(TravauxMiseEnConformite::NON);
        foreach ([ProcedureCategory::PROCEDURE_RETENUE, ProcedureCategory::PROCEDURE_ENGAGEE] as $procedureCategory) {
            $signalementProcedure = (new SignalementProcedure())
                ->setProcedureType(ProcedureType::RSD)
                ->setProcedureCategory($procedureCategory);
            $signalement->addSignalementProcedure($signalementProcedure);
            $this->entityManager->persist($signalementProcedure);
        }
        $this->entityManager->flush();

        $route = $this->router->generate('back_signalement_reopen', ['uuid' => $signalement->getUuid()]);
        $this->client->request('GET', $route, [
            'signalement-action' => ['reopenAll' => '1'],
            'publicSuivi' => '0',
            '_token' => $this->generateCsrfToken($this->client, 'signalement_reopen_'.$signalement->getId()),
        ]);

        $this->assertResponseRedirects($this->router->generate('back_signalement_view', ['uuid' => $signalement->getUuid()]));

        $this->entityManager->clear();
        $signalement = $this->signalementRepository->find($signalement->getId());
        $this->assertSame(SignalementStatus::ACTIVE, $signalement->getStatut());
        $this->assertNull($signalement->getClosedAt());
        $this->assertNull($signalement->getClosedBy());
        $this->assertNull($signalement->getMotifCloture());
        $this->assertNull($signalement->getComCloture());
        $this->assertNull($signalement->getTravauxMiseEnConformite());
        $this->assertNull($signalement->getDepartOccupantAt());
        $this->assertNull($signalement->getMotifClotureUsager());
        $this->assertNull($signalement->getTravauxMiseEnConformiteUsager());
        $this->assertCount(0, $signalement->getSignalementProcedures(ProcedureCategory::PROCEDURE_RETENUE));
        $this->assertCount(1, $signalement->getSignalementProcedures(ProcedureCategory::PROCEDURE_ENGAGEE));
    }

    public function testReopeningWithPrivateSuiviRebuildsStateFromRelevantHistory(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);
        $this->client->loginUser($user);
        $signalement = $this->createSignalementForRelanceReopen(SignalementStatus::CLOSED);
        $historyDate = new \DateTimeImmutable('2025-01-01 12:00:00');
        $this->entityManager->persist($this->createRelevantSuivi($signalement, SuiviCategory::MESSAGE_USAGER, $historyDate, true));
        $this->entityManager->flush();
        $signalementId = $signalement->getId();

        $this->reopen($signalement, false);
        $this->entityManager->clear();
        $signalementReference = $this->entityManager->getReference(Signalement::class, $signalementId);
        $state = static::getContainer()->get(SignalementRelanceStateRepository::class)->findOneBy(['signalement' => $signalementReference]);

        self::assertInstanceOf(SignalementRelanceState::class, $state);
        self::assertSame(RelanceType::RELANCE_1, $state->getNextRelanceType());
        self::assertEquals($historyDate->modify('+45 days'), $state->getNextRelanceAt());
        self::assertNull($state->getLastRelanceAt());
    }

    public function testReopeningWhileSignalementRemainsInInjonctionDoesNotRecalculateState(): void
    {
        $this->entityManager->getConnection()->beginTransaction();
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);
        $this->client->loginUser($user);
        $signalement = $this->createSignalementForRelanceReopen(SignalementStatus::INJONCTION_BAILLEUR);
        $historyDate = new \DateTimeImmutable('2025-01-01 12:00:00');
        $this->entityManager->persist($this->createRelevantSuivi($signalement, SuiviCategory::MESSAGE_USAGER, $historyDate, true));
        $staleDate = new \DateTimeImmutable('2024-01-01 12:00:00');
        $state = (new SignalementRelanceState($signalement, RelanceType::RELANCE_LOOP))
            ->setNextRelanceAt($staleDate)
            ->setLastRelanceAt($staleDate);
        $this->entityManager->persist($state);
        $this->entityManager->flush();
        $signalementId = $signalement->getId();
        $stateId = $state->getId();

        $this->reopen($signalement, true);
        $this->entityManager->clear();
        $signalement = $this->entityManager->find(Signalement::class, $signalementId);
        $state = $this->entityManager->find(SignalementRelanceState::class, $stateId);

        self::assertSame(SignalementStatus::INJONCTION_BAILLEUR, $signalement->getStatut());
        self::assertSame(RelanceType::RELANCE_LOOP, $state->getNextRelanceType());
        self::assertEquals($staleDate, $state->getNextRelanceAt());
        self::assertEquals($staleDate, $state->getLastRelanceAt());
    }

    private function createSignalementForRelanceReopen(SignalementStatus $status): Signalement
    {
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        self::assertInstanceOf(Territory::class, $territory);
        $address = (new Address())->setStreet('1 rue de la paix')->setCity('Marseille')
            ->setCityCode('13201')->setPostCode('13001')->setTerritory($territory);
        $signalement = (new Signalement())
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true)
            ->setStatut($status)
            ->setIsImported(false)
            ->setIsLogementVacant(false)
            ->setCreatedAt(new \DateTimeImmutable('2024-01-01 12:00:00'))
            ->setAddress($address);
        $this->entityManager->persist($address);
        $this->entityManager->persist($signalement);
        $this->entityManager->flush();

        return $signalement;
    }

    private function createRelevantSuivi(
        Signalement $signalement,
        SuiviCategory $category,
        \DateTimeImmutable $createdAt,
        bool $visible = false,
    ): Suivi {
        return (new Suivi())
            ->setSignalement($signalement)
            ->setDescription('')
            ->setCategory($category)
            ->setType(SuiviCategory::getSuiviTypeForSuiviCategory($category))
            ->setIsVisibleForUsager($visible)
            ->setCreatedAt($createdAt);
    }

    private function createSignalementForRelanceMutation(
        SignalementStatus $status = SignalementStatus::ACTIVE,
        ?bool $isImported = false,
    ): Signalement {
        $territory = $this->entityManager->getRepository(Territory::class)->findOneBy(['zip' => '13']);
        self::assertInstanceOf(Territory::class, $territory);
        $address = (new Address())->setStreet('1 rue de la paix')->setCity('Marseille')
            ->setCityCode('13201')->setPostCode('13001')->setTerritory($territory);
        $signalement = (new Signalement())
            ->setProfileDeclarant(ProfileDeclarant::LOCATAIRE)
            ->setIsCguAccepted(true)
            ->setStatut($status)
            ->setIsImported($isImported)
            ->setIsLogementVacant(false)
            ->setMailDeclarant('relance-test@example.org')
            ->setCreatedAt(new \DateTimeImmutable('2024-01-01 12:00:00'))
            ->setAddress($address);
        $this->entityManager->persist($address);
        $this->entityManager->persist($signalement);
        $this->entityManager->flush();

        return $signalement;
    }

    private function createEditableSuivi(
        Signalement $signalement,
        User $createdBy,
        \DateTimeImmutable $createdAt,
        bool $isVisibleForUsager,
    ): Suivi {
        return $this->createRelevantSuivi($signalement, SuiviCategory::MESSAGE_PARTNER, $createdAt, $isVisibleForUsager)
            ->setCreatedBy($createdBy)
            ->setWaitingNotification(true);
    }

    private function createRelanceDocument(Signalement $signalement, string $title): File
    {
        $file = (new File())
            ->setFilename($title.'.pdf')
            ->setTitle($title)
            ->setExtension('pdf')
            ->setDocumentType(DocumentType::SITUATION_FOYER_BAIL);
        $signalement->addFile($file);
        $this->entityManager->persist($file);

        return $file;
    }

    /** @param list<int> $files */
    private function editSuivi(int $suiviId, bool $isVisibleForUsager, string $description, array $files = []): void
    {
        $route = $this->router->generate('back_signalement_edit_suivi', ['suivi' => $suiviId]);
        $formData = [
            'description' => $description,
            'files' => $files,
            '_token' => $this->generateCsrfToken($this->client, 'edit_suivi'),
        ];
        if ($isVisibleForUsager) {
            $formData['isVisibleForUsager'] = '1';
        }
        $this->client->request('POST', $route, [
            'edit_suivi' => $formData,
        ]);
    }

    private function deleteSuivi(Signalement $signalement, int $suiviId): void
    {
        $route = $this->router->generate('back_signalement_delete_suivi', ['uuid' => $signalement->getUuid()]);
        $this->client->request('POST', $route.'?suivi='.$suiviId, [
            '_token' => $this->generateCsrfToken($this->client, 'signalement_delete_suivi_'.$signalement->getId()),
        ]);
    }

    private function findRelanceState(int $signalementId): ?SignalementRelanceState
    {
        $this->entityManager->clear();
        $signalement = $this->entityManager->find(Signalement::class, $signalementId);
        self::assertInstanceOf(Signalement::class, $signalement);

        return $this->entityManager->getRepository(SignalementRelanceState::class)->findOneBy(['signalement' => $signalement]);
    }

    private function dateAtSecondPrecision(string $relativeDate): \DateTimeImmutable
    {
        $date = new \DateTimeImmutable($relativeDate);

        return $date->setTimestamp($date->getTimestamp());
    }

    private function reopen(Signalement $signalement, bool $publicSuivi): void
    {
        $route = $this->router->generate('back_signalement_reopen', ['uuid' => $signalement->getUuid()]);
        $this->client->request('GET', $route, [
            'signalement-action' => ['reopenAll' => '1'],
            'publicSuivi' => $publicSuivi ? '1' : '0',
            '_token' => $this->generateCsrfToken($this->client, 'signalement_reopen_'.$signalement->getId()),
        ]);
        $this->assertResponseRedirects($this->router->generate('back_signalement_view', ['uuid' => $signalement->getUuid()]));
    }
}
