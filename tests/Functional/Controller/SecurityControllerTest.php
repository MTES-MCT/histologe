<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Enum\SuiviCategory;
use App\Entity\User;
use App\Repository\SignalementRepository;
use App\Repository\SuiviRepository;
use App\Repository\UserRepository;
use App\Security\User\SignalementUser;
use App\Tests\ApiHelper;
use App\Tests\SessionHelper;
use App\Tests\UserHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class SecurityControllerTest extends WebTestCase
{
    use ApiHelper;
    use SessionHelper;
    use UserHelper;
    private const string SIGN_2025_11_UUID = '00000000-0000-0000-2025-000000000011';

    public function testLoginBailleurWithValidLoginPOST(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        $signalement = $client->getContainer()->get(SignalementRepository::class)->findOneBy(['uuid' => self::SIGN_2025_11_UUID]);
        $payload = [
            'bailleur_reference' => $signalement->getReference(),
            'bailleur_code' => $signalement->getLoginBailleur(),
            '_csrf_token' => $this->generateCsrfToken($client, 'authenticate_bailleur'),
        ];
        $client->request('POST', '/connexion-bailleur', $payload);
        $this->assertResponseRedirects('/dossier-bailleur/');

        $suiviRepository = $client->getContainer()->get(SuiviRepository::class);
        $suivis = $suiviRepository->findBy(['signalement' => $signalement, 'category' => SuiviCategory::INJONCTION_BAILLEUR_LOGIN_BAILLEUR]);
        $this->assertCount(1, $suivis);
        $suivi = $suivis[0];
        $this->assertSame('Le bailleur s\'est connecté à l\'espace bailleur', $suivi->getDescription());
        $this->assertFalse($suivi->getIsVisibleForUsager());
        $this->assertFalse($suivi->getIsVisibleForBailleur());

        $client->request('GET', '/logout-bailleur');
        $payload['_csrf_token'] = $this->generateCsrfToken($client, 'authenticate_bailleur');
        $client->request('POST', '/connexion-bailleur', $payload);
        $this->assertResponseRedirects('/dossier-bailleur/');

        $suivis = $suiviRepository->findBy(['signalement' => $signalement, 'category' => SuiviCategory::INJONCTION_BAILLEUR_LOGIN_BAILLEUR]);
        $this->assertCount(1, $suivis);
    }

    public function testLoginBailleurFailedWithValidLoginGET(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        $signalement = $client->getContainer()->get(SignalementRepository::class)->findOneBy(['uuid' => self::SIGN_2025_11_UUID]);
        $client->request('GET', '/connexion-bailleur', [
            'bailleur_reference' => $signalement->getReference(),
            'bailleur_code' => $signalement->getLoginBailleur(),
        ]);
        $this->assertAnySelectorTextSame('h1', 'Accéder à mon dossier bailleur');
    }

    public function testLoginBailleurWithInvalidLoginPOST(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        $signalement = $client->getContainer()->get(SignalementRepository::class)->findOneBy(['uuid' => self::SIGN_2025_11_UUID]);
        $payload = [
            'bailleur_reference' => $signalement->getReference(),
            'bailleur_code' => 'invalid_code',
            '_csrf_token' => $this->generateCsrfToken($client, 'authenticate'),
        ];
        $client->request('POST', '/connexion-bailleur', $payload);
        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND);
        $this->assertResponseRedirects('/connexion-bailleur');
        $client->followRedirect();
        $this->assertSelectorExists('.fr-notice.fr-notice--alert');
    }

    public function testFOLoginOnOccupantWithoutEmail(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        $signalement = $client->getContainer()->get(SignalementRepository::class)->findOneBy(['reference' => '2022-1']);
        $payload = [
            'code' => $signalement->getCodeSuivi(),
            'visitor-type' => 'occupant',
            'login-first-letter-prenom' => mb_substr($signalement->getPrenomOccupant(), 0, 1),
            'login-first-letter-nom' => mb_substr($signalement->getNomOccupant(), 0, 1),
            'login-code-postal' => $signalement->getAddress()->getPostCode(),
            '_csrf_token' => $this->generateCsrfToken($client, 'authenticate'),
        ];
        $client->request('POST', '/authentification/'.$signalement->getCodeSuivi(), $payload);
        $this->assertResponseRedirects();

        $container = $client->getContainer();
        $tokenStorage = $container->get('security.token_storage');
        $token = $tokenStorage->getToken();

        $this->assertNotNull($token);
        $this->assertInstanceOf(SignalementUser::class, $token->getUser());
        $this->assertInstanceOf(User::class, $token->getUser()->getUser());
        $this->assertEquals($signalement->getCodeSuivi(), $token->getUser()->getCodeSuivi());
        $this->assertEquals('', $token->getUser()->getEmail());
        $this->assertStringStartsWith('sl__', $token->getUser()->getUser()->getEmail());
    }

    #[DataProvider('provideJsonLogin')]
    public function testJsonLogin(?int $status = null, ?string $email = null, ?string $password = null): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        $payload = [
            'email' => $email,
            'password' => $password,
        ];
        $client->request('POST', '/api/login', [], [], [], (string) json_encode($payload));
        $this->assertResponseStatusCodeSame($status);
        $this->hasXrequestIdHeaderAndOneApiRequestLog($client);
    }

    public static function provideJsonLogin(): \Generator
    {
        yield 'Success login with ROLE_API_USER' => [
            'status' => Response::HTTP_OK,
            'email' => 'api-01@signal-logement.fr',
            'password' => 'signallogement',
        ];

        yield 'Failed login without ROLE_API_USER' => [
            'status' => Response::HTTP_UNAUTHORIZED,
            'email' => 'admin-territory-13@signal-logement.fr',
            'password' => 'signallogement',
        ];

        yield 'Failed login with credentials empty' => [
            'status' => Response::HTTP_UNAUTHORIZED,
            'email' => '',
            'password' => '',
        ];

        yield 'Failed login without payload' => [
            'status' => Response::HTTP_UNAUTHORIZED,
        ];
    }

    public function testShowUploadedFileSucceed(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);
        $client->request('GET', '/_up/blank-2022-1.jpg/00000000-0000-0000-2022-000000000001');
        /** @var BinaryFileResponse $response */
        $response = $client->getResponse();
        $this->assertTrue($response->isSuccessful());
        $this->assertInstanceOf(BinaryFileResponse::class, $response);
    }

    public function testShowUploadedFileFailed(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        $client->request('GET', '/_up/export-pdf-signalement-00000000-0000-0000-2022-000000000001.pdf/00000000-0000-0000-2022-000000000001');
        /** @var BinaryFileResponse $response */
        $response = $client->getResponse();
        $this->assertEquals('image-404.png', $response->getFile()->getFilename());
        $this->assertTrue($response->isSuccessful());
        $this->assertInstanceOf(BinaryFileResponse::class, $response);
    }

    public function testShowUploadedFileFromAnotherSignalementIsDenied(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        $client->request('GET', '/_up/blank-2022-2.jpg/00000000-0000-0000-2022-000000000001');

        $this->assertResponseStatusCodeSame(403);
    }

    public function testShowUploadedWithInvalidToken(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        $client->request('GET', '/_up/check.png/00000000-0000-0000-2022-000000000001');

        $this->assertResponseRedirects('/connexion');
    }

    public function testShowExportPdfUsagerLogged(): void
    {
        $_GET['folder'] = '_up';
        self::ensureKernelShutdown();
        $client = static::createClient();
        $uuid = '00000000-0000-0000-2024-000000000012';
        $filename = 'export-pdf-dossier-'.$uuid.'.pdf';
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        $signalement = $signalementRepository->findOneBy(['uuid' => $uuid]);
        $codeSuivi = $signalement->getCodeSuivi();

        $signalementUser = $this->getSignalementUser($signalement);
        $client->loginUser($signalementUser, 'code_suivi');

        $client->request(
            'GET',
            '/show-export-pdf-usager/'.$filename.'/'.$codeSuivi.'?folder=_up',
        );
        /** @var BinaryFileResponse $response */
        $response = $client->getResponse();
        $this->assertTrue($response->isSuccessful());
        $this->assertInstanceOf(BinaryFileResponse::class, $response);
    }

    public function testShowExportPdfUsagerNotLogged(): void
    {
        $_GET['folder'] = '_up';
        self::ensureKernelShutdown();
        $client = static::createClient();
        $uuid = '00000000-0000-0000-2022-000000000001';
        $filename = 'export-dossier-signalement-'.$uuid.'.pdf';
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        $signalement = $signalementRepository->findOneBy(['uuid' => $uuid]);
        $codeSuivi = $signalement->getCodeSuivi();

        $client->request(
            'GET',
            '/show-export-pdf-usager/'.$filename.'/'.$codeSuivi.'?folder=_up',
        );
        $this->assertResponseRedirects('/authentification/'.$codeSuivi);
    }
}
