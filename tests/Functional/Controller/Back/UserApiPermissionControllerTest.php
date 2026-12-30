<?php

namespace App\Tests\Functional\Controller\Back;

use App\Repository\UserApiPermissionRepository;
use App\Repository\UserRepository;
use App\Tests\SessionHelper;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\RouterInterface;

class UserApiPermissionControllerTest extends WebTestCase
{
    use SessionHelper;

    /**
     * @param array<mixed> $params
     */
    #[DataProvider('provideParamsUserApiList')]
    public function testIndex(array $params, int $nb): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);

        $route = $router->generate('back_api_user_index');
        $client->request('GET', $route, $params);
        if ($nb > 1) {
            $this->assertSelectorTextContains('h2#desc-table', $nb.' utilisateurs trouvés');
        } else {
            $this->assertSelectorTextContains('h2#desc-table', $nb.' utilisateur trouvé');
        }
    }

    public static function provideParamsUserApiList(): \Generator
    {
        yield 'Search without params' => [[], 7];
        yield 'Search with queryUser api-0' => [['queryUser' => 'api-0'], 3];
        yield 'Search with statut INACTIVE' => [['statut' => 'INACTIVE'], 0];
    }

    public function testIndexAccess(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);
        $client->loginUser($user);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);

        $route = $router->generate('back_api_user_index');
        $client->request('GET', $route);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testPermissionCreate(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        $userApi = $userRepository->findOneBy(['email' => 'api-reunion-epci@signal-logement.fr']);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_api_user_permission_create', ['id' => $userApi->getId()]);

        $csrfToken = $this->generateCsrfToken($client, 'user_api_permission');
        $client->request('POST', $route, [
            'user_api_permission' => [
                '_token' => $csrfToken,
                'partner' => '',
                'territory' => 1,
                'partnerType' => 'EPCI',
            ],
        ]);
        $this->assertResponseStatusCodeSame(302);
        /** @var UserApiPermissionRepository $userApiPermissionRepository */
        $userApiPermissionRepository = static::getContainer()->get(UserApiPermissionRepository::class);
        $userApiPermissions = $userApiPermissionRepository->findBy(['user' => $userApi]);
        $this->assertEquals(2, count($userApiPermissions));
    }

    public function testPermissionCreateOnBadUser(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_api_user_permission_create', ['id' => $user->getId()]);

        $csrfToken = $this->generateCsrfToken($client, 'user_api_permission');
        $client->request('POST', $route, [
            'user_api_permission' => [
                '_token' => $csrfToken,
                'partner' => '',
                'territory' => 1,
                'partnerType' => 'EPCI',
            ],
        ]);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testPermissionCreateDuplication(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        $userApi = $userRepository->findOneBy(['email' => 'api-reunion-epci@signal-logement.fr']);
        $permission = $userApi->getUserApiPermissions()->first();
        if (!$permission) {
            $this->fail('No permission found for the userApi');
        }

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_api_user_permission_create', ['id' => $userApi->getId()]);

        $csrfToken = $this->generateCsrfToken($client, 'user_api_permission');
        $client->request('POST', $route, [
            'user_api_permission' => [
                '_token' => $csrfToken,
                'partner' => '',
                'territory' => $permission->getTerritory()->getId(),
                'partnerType' => 'EPCI',
            ],
        ]);
        $this->assertStringContainsString('Cette permission API existe déjà pour', (string) $client->getResponse()->getContent());
    }

    public function testPermissionEdit(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        $userApi = $userRepository->findOneBy(['email' => 'api-reunion-epci@signal-logement.fr']);
        $permission = $userApi->getUserApiPermissions()->first();
        if (!$permission) {
            $this->fail('No permission found for the userApi');
        }

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_api_user_permission_edit', ['id' => $permission->getId()]);

        $csrfToken = $this->generateCsrfToken($client, 'user_api_permission');
        $client->request('POST', $route, [
            'user_api_permission' => [
                '_token' => $csrfToken,
                'partner' => '',
                'territory' => $permission->getTerritory()->getId(),
                'partnerType' => 'CAF_MSA',
            ],
        ]);
        $this->assertResponseStatusCodeSame(302);
        $this->assertEquals('CAF_MSA', $permission->getPartnerType()->name);
    }

    public function testPermissionDelete(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        $userApi = $userRepository->findOneBy(['email' => 'api-reunion-epci@signal-logement.fr']);
        $permission = $userApi->getUserApiPermissions()->first();
        if (!$permission) {
            $this->fail('No permission found for the userApi');
        }

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_api_user_permission_delete', ['id' => $permission->getId()]);

        $csrfToken = $this->generateCsrfToken($client, 'user_api_permission_delete');
        $client->request('POST', $route, [
            '_token' => $csrfToken,
        ]);
        $response = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('stayOnPage', $response);
        $this->assertArrayHasKey('flashMessages', $response);
        $this->assertArrayHasKey('closeModal', $response);
        $this->assertArrayHasKey('htmlTargetContents', $response);
        $this->assertTrue($response['stayOnPage']);
        $this->assertTrue($response['closeModal']);
        self::assertStringContainsString('btn-regenerate-user-api-password', $response['htmlTargetContents'][1]['content']);
        self::assertStringNotContainsString('id="fr-modal-api-user-regenerate-password"', $response['htmlTargetContents'][1]['content']);
        $msgFlash = 'La permission API a bien été supprimée.';
        $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);
        /** @var UserApiPermissionRepository $userApiPermissionRepository */
        $userApiPermissionRepository = static::getContainer()->get(UserApiPermissionRepository::class);
        $userApiPermissions = $userApiPermissionRepository->findBy(['user' => $userApi]);
        $this->assertEquals(0, count($userApiPermissions));
    }

    public function testRegeneratePasswordModalIsSharedAndButtonsAreConfigured(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $admin = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($admin);
        $userApi = $userRepository->findOneBy(['email' => 'api-reunion-epci@signal-logement.fr']);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $client->request('GET', $router->generate('back_api_user_index'));

        $modalId = 'fr-modal-api-user-regenerate-password';
        self::assertCount(1, $client->getCrawler()->filter('#'.$modalId));
        $this->assertSelectorTextContains('#'.$modalId, 'Régénération du mot de passe API');

        $button = $client->getCrawler()->filter('button.btn-regenerate-user-api-password[data-email="'.$userApi->getEmail().'"]')->first();
        self::assertSame($router->generate('back_api_user_regenerate_password', ['id' => $userApi->getId()]), $button->attr('data-url'));
        self::assertNotEmpty($button->attr('data-token'));
    }

    public function testRegeneratePassword(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $admin = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($admin);

        $userApi = $userRepository->findOneBy(['email' => 'api-reunion-epci@signal-logement.fr']);
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $oldPassword = 'OldApiPassword!123';
        $userApi->setPassword($hasher->hashPassword($userApi, $oldPassword));
        $entityManager->flush();
        $status = $userApi->getStatut();
        $permissionIds = array_map(static fn ($permission) => $permission->getId(), $userApi->getUserApiPermissions()->toArray());

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_api_user_regenerate_password', ['id' => $userApi->getId()]);
        $csrfToken = $this->generateCsrfToken($client, 'user_api_regenerate_password_'.$userApi->getId());
        $client->request('POST', $route, ['_token' => $csrfToken]);

        $this->assertResponseRedirects($router->generate('back_api_user_index'));
        $client->followRedirect();
        $this->assertSelectorTextContains('.fr-notice--success .fr-notice__title', 'Mot de passe régénéré');
        $this->assertSelectorTextContains('.fr-notice--success .fr-notice__desc', 'Le mot de passe de l\'utilisateur API '.$userApi->getEmail().' a bien été régénéré.');
        $flashDescription = $client->getCrawler()->filter('.fr-notice--success .fr-notice__desc')->text();
        $this->assertStringContainsString('Son nouveau mot de passe est', $flashDescription);
    }

    public function testRegeneratePasswordRejectsNonApiUser(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $admin = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($admin);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_api_user_regenerate_password', ['id' => $admin->getId()]);
        $csrfToken = $this->generateCsrfToken($client, 'user_api_regenerate_password_'.$admin->getId());
        $client->request('POST', $route, ['_token' => $csrfToken]);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testRegeneratePasswordRejectsUnauthorizedUser(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $adminTerritory = $userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);
        $client->loginUser($adminTerritory);
        $userApi = $userRepository->findOneBy(['email' => 'api-reunion-epci@signal-logement.fr']);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_api_user_regenerate_password', ['id' => $userApi->getId()]);
        $csrfToken = $this->generateCsrfToken($client, 'user_api_regenerate_password_'.$userApi->getId());
        $client->request('POST', $route, ['_token' => $csrfToken]);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testAddUser(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_api_user_add');

        $csrfToken = $this->generateCsrfToken($client, 'user_api');
        $client->request('POST', $route, [
            'user_api' => [
                '_token' => $csrfToken,
                'email' => 'add-user-api@signal-logement.fr',
            ],
        ]);
        $this->assertResponseStatusCodeSame(302);
        $user = $userRepository->findOneBy(['email' => 'add-user-api@signal-logement.fr']);
        $this->assertNotNull($user);
    }

    public function testAddExistingUser(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_api_user_add');

        $csrfToken = $this->generateCsrfToken($client, 'user_api');
        $client->request('POST', $route, [
            'user_api' => [
                '_token' => $csrfToken,
                'email' => 'api-01@signal-logement.fr ',
            ],
        ]);
        $this->assertStringContainsString('&quot;api-01@signal-logement.fr&quot; existe déja, merci de saisir un nouvel e-mail', (string) $client->getResponse()->getContent());
    }
}
