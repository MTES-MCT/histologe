<?php

declare(strict_types=1);

namespace App\Controller\Back;

use App\Entity\Partner;
use App\Entity\Territory;
use App\Entity\User;
use App\Repository\TerritoryRepository;
use App\Service\Metabase\DashboardFilter;
use App\Service\Metabase\DashboardFilterType;
use App\Service\Metabase\DashboardKey;
use App\Service\Metabase\DashboardUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bo/statistiques-beta')]
class MetabaseController extends AbstractController
{
    public function __construct(
        private readonly DashboardUrlGenerator $dashboardUrlGenerator,
        private readonly TerritoryRepository $territoryRepository,
        #[Autowire(env: 'FEATURE_METABASE_STATS_ENABLE')]
        private readonly bool $featureMetabaseStats,
    ) {
    }

    #[Route('/', name: 'back_beta_statistiques', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN_TERRITORY')]
    public function index(Request $request): Response
    {
        return $this->renderDashboard($request, DashboardKey::DASHBOARD_BO);
    }

    #[Route('/agent', name: 'back_beta_statistiques_agent', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function indexAgent(Request $request): Response
    {
        return $this->renderDashboard($request, DashboardKey::DASHBOARD_BO_AGENT, true);
    }

    private function renderDashboard(
        Request $request,
        DashboardKey $dashboard,
        bool $filterByPartner = false,
    ): Response {
        if (!$this->featureMetabaseStats) {
            throw $this->createNotFoundException();
        }

        /** @var User $user */
        $user = $this->getUser();
        $filter = new DashboardFilter($user);
        $form = $this->createForm(DashboardFilterType::class, $filter);
        $form->handleRequest($request);

        if ($form->isSubmitted() && !$form->isValid()) {
            $filter = new DashboardFilter($user);
        }

        /** @var Territory|null $selectedTerritory */
        $selectedTerritory = $filter->getTerritory();
        $authorizedTerritories = $user->getPartnersTerritories();
        $territoryNames = [];
        $isAdmin = $this->isGranted('ROLE_ADMIN');

        if ($selectedTerritory instanceof Territory && ($isAdmin || isset($authorizedTerritories[$selectedTerritory->getId()]))) {
            $territoryNames[] = $selectedTerritory->getName();
        }
        if (empty($territoryNames)) {
            if ($isAdmin) {
                $territories = $this->territoryRepository->findBy(['isActive' => true]);
                $territoryNames = array_map(static fn (Territory $territory) => $territory->getName(), $territories);
            } elseif ($user->isMultiTerritoire()) {
                $territoryNames = array_map(static fn (Territory $territory) => $territory->getName(), array_values($authorizedTerritories));
            } elseif ($firstTerritory = $user->getFirstTerritory()) {
                $territoryNames = [$firstTerritory->getName()];
            }
        }
        $params = ['territoire' => $territoryNames];

        $partnerNames = [];
        if ($filterByPartner) {
            $partnerNames = $user->getPartners()
                ->filter(static fn (Partner $partner) => in_array($partner->getTerritory()?->getName(), $territoryNames, true))
                ->map(static fn (Partner $partner) => $partner->getNom())
                ->getValues();
            $params['partenaire'] = $partnerNames;
        }
        $url = $this->dashboardUrlGenerator->generate(
            $dashboard,
            $params,
            ['tab' => $dashboard->getDefaultTab()],
        );

        $iframeTitle = 'Statistiques des signalements';
        if ($partnerNames) {
            $iframeTitle .= sprintf(' %s %s', count($partnerNames) > 1 ? 'des partenaires' : 'du partenaire', implode(', ', $partnerNames));
        }
        if ($selectedTerritory) {
            $iframeTitle .= sprintf(' pour le territoire %s', $selectedTerritory->getZipAndName());
        }

        return $this->render('back/indicateurs_pnlhi/index.html.twig', [
            'form' => $form->createView(),
            'iframeUrl' => $url,
            'iframeTitle' => $iframeTitle,
            'refreshDelayInSeconds' => $this->dashboardUrlGenerator->getTtlInSeconds(),
        ]);
    }
}
