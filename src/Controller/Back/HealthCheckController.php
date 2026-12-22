<?php

namespace App\Controller\Back;

use App\Entity\Enum\HealthCheckScope;
use App\Repository\HealthCheckResultRepository;
use App\Service\HealthCheck\HealthCheckRunner;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bo/health-check')]
#[IsGranted('ROLE_ADMIN')]
class HealthCheckController extends AbstractController
{
    /**
     * @throws \DateMalformedStringException
     */
    #[Route('', name: 'back_health_check_index', methods: ['GET'])]
    public function index(
        HealthCheckRunner $healthCheckRunner,
        HealthCheckResultRepository $healthCheckResultRepository,
        #[Autowire('%env(default:health_check_default_container:CONTAINER)%')]
        string $containerName,
    ): Response {
        $healthCheckRunner->run(HealthCheckScope::LOCAL);

        return $this->render('back/health-check/index.html.twig', [
            'healthCheckResults' => $healthCheckResultRepository->findLatestByServiceAndContainer(),
            'containerName' => $containerName,
        ]);
    }
}
