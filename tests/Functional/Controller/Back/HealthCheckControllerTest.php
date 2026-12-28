<?php

namespace App\Tests\Functional\Controller\Back;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class HealthCheckControllerTest extends WebTestCase
{
    private const string USER_EMAIL = 'user-13-01@signal-logement.fr';

    public function testUnauthenticatedUserCannotAccessPage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/bo/health-check');

        self::assertContains($client->getResponse()->getStatusCode(), [Response::HTTP_FOUND, Response::HTTP_UNAUTHORIZED, Response::HTTP_FORBIDDEN]);
    }

    public function testAuthenticatedUserWithoutAdminRoleCannotAccessPage(): void
    {
        $client = $this->createClientForUser();
        $client->request('GET', '/bo/health-check');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    private function createClientForUser(): KernelBrowser
    {
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => self::USER_EMAIL]);
        self::assertNotNull($user);
        $client->loginUser($user);

        return $client;
    }
}
