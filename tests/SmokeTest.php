<?php

namespace App\Tests;

use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

class SmokeTest extends WebTestCase
{
    public function testPageSuccessfullyRespondWithoutError500WithAnonymousUser(): void
    {
        $this->assertAllRoutesRespondWithoutError500();
    }

    public function testPageSuccessfullyRespondWithoutError500WithAdminTerritoire(): void
    {
        $this->assertAllRoutesRespondWithoutError500('admin-territoire-69-mdl@signal-logement.fr');
    }

    public function testPageSuccessfullyRespondWithoutError500WithUtilisateurPartenaire(): void
    {
        $this->assertAllRoutesRespondWithoutError500('user-69-05@signal-logement.fr');
    }

    public function testPageSuccessfullyRespondWithoutError500WithSuperAdmin(): void
    {
        $this->assertAllRoutesRespondWithoutError500('admin-01@signal-logement.fr');
    }

    private function assertAllRoutesRespondWithoutError500(?string $userEmail = null): void
    {
        $client = static::createClient();
        $client->disableReboot();

        $user = null;
        if (null !== $userEmail) {
            /** @var UserRepository $userRepository */
            $userRepository = static::getContainer()->get(UserRepository::class);
            $user = $userRepository->findOneBy(['email' => $userEmail]);
            $client->loginUser($user);
        }

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $routes = [];
        $logoutRoutes = [];

        /** @var Route $route */
        foreach ($router->getRouteCollection() as $routeName => $route) {
            if ([] === $route->getMethods() || \in_array('GET', $route->getMethods(), true)) {
                $path = $route->getPath();
                if (str_contains(strtolower($routeName.$path), 'logout')) {
                    $logoutRoutes[$routeName] = $path;
                } else {
                    $routes[$routeName] = $path;
                }
            }
        }

        foreach ($routes as $routeName => $path) {
            $client->request('GET', $path);

            $this->assertLessThan(
                500,
                $client->getResponse()->getStatusCode(),
                \sprintf('Route "%s" (%s) returned status %d', $routeName, $path, $client->getResponse()->getStatusCode())
            );
        }

        foreach ($logoutRoutes as $routeName => $path) {
            if (null !== $user) {
                $client->loginUser($user);
            }

            $client->request('GET', $path);

            $this->assertLessThan(
                500,
                $client->getResponse()->getStatusCode(),
                \sprintf('Route "%s" (%s) returned status %d', $routeName, $path, $client->getResponse()->getStatusCode())
            );
        }
    }
}
