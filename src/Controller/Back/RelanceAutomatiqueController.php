<?php

namespace App\Controller\Back;

use App\Command\Cron\RecalculateRelanceStatesCommand;
use App\Entity\Enum\RelanceType;
use App\Entity\User;
use App\Form\SearchRelanceAutoType;
use App\Repository\Query\RelanceAuto\RelanceAutoListQuery;
use App\Repository\Query\RelanceAuto\RelanceAutoUsagerKpisQuery;
use App\Service\ListFilters\SearchRelanceAuto;
use App\Utils\FormHelper;
use Doctrine\DBAL\Exception;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bo/relances-automatiques')]
#[IsGranted(User::ROLE_ADMIN)]
class RelanceAutomatiqueController extends AbstractController
{
    public function __construct(
        #[Autowire(param: 'standard_max_list_pagination')]
        private readonly int $maxListPagination,
    ) {
    }

    /**
     * @return array{
     *     FormInterface<mixed>,
     *     SearchRelanceAuto,
     *     array{total: int, results: list<array<string, mixed>>}
     * }
     *
     * @throws Exception
     */
    private function handleSearch(
        Request $request,
        RelanceAutoListQuery $relanceAutoListQuery,
        \DateTimeImmutable $referenceAt,
    ): array {
        $searchRelanceAuto = new SearchRelanceAuto();
        $form = $this->createForm(SearchRelanceAutoType::class, $searchRelanceAuto);
        FormHelper::handleFormSubmitFromRequestOrSearchParams($form, $request, false);

        if ($form->isSubmitted() && !$form->isValid()) {
            $searchRelanceAuto = new SearchRelanceAuto();
            $form = $this->createForm(SearchRelanceAutoType::class, $searchRelanceAuto);
        }

        $requestedPage = $request->query->get('page');
        $searchRelanceAuto->setPage(is_scalar($requestedPage) ? (string) $requestedPage : null);

        $paginatedResults = $relanceAutoListQuery->findFilteredPaginated(
            $searchRelanceAuto,
            $referenceAt,
            $this->maxListPagination,
        );

        return [$form, $searchRelanceAuto, $paginatedResults];
    }

    /**
     * @throws Exception
     * @throws InvalidArgumentException
     */
    #[Route('/', name: 'back_relance_auto_list', methods: ['GET'])]
    public function index(
        Request $request,
        RelanceAutoUsagerKpisQuery $relanceStatisticsQuery,
        CacheItemPoolInterface $cache,
        RelanceAutoListQuery $listQuery,
        #[Autowire(env: 'LIMIT_DAILY_RELANCES_BY_REQUEST')]
        int $dailyQuota,
    ): Response {
        $cacheItem = $cache->getItem(
            RecalculateRelanceStatesCommand::LAST_CALCULATION_AT
        );

        $lastCalculationAt = $cacheItem->isHit()
            ? $cacheItem->get()
            : null;
        $referenceAt = new \DateTimeImmutable();
        [$form, $filters, $paginatedResults] = $this->handleSearch($request, $listQuery, $referenceAt);
        $total = $paginatedResults['total'];
        $pages = max(1, (int) ceil($total / $this->maxListPagination));
        $kpis = $relanceStatisticsQuery->getKpis($filters, $referenceAt);

        $relanceLabels = [];
        $relanceTypes = [];
        $totalSignalements = 0;
        $totalToSend = 0;
        $estimatedDaysToResolve = 0;

        foreach (RelanceType::cases() as $type) {
            $label = RelanceType::relanceTypeLabel($type);
            $relanceLabels[$type->value] = $label;
            $counts = $kpis['byType'][$type->value];
            $estimatedDays = 0 < $dailyQuota ? (int) ceil($counts['toSend'] / $dailyQuota) : null;
            $relanceTypes[] = [
                'label' => $label,
                'total' => $counts['total'],
                'toSend' => $counts['toSend'],
                'quota' => $dailyQuota,
                'estimatedDays' => $estimatedDays,
            ];
            $totalSignalements += $counts['total'];
            $totalToSend += $counts['toSend'];
            if (null !== $estimatedDays) {
                $estimatedDaysToResolve = max($estimatedDaysToResolve, $estimatedDays);
            }
        }

        $relanceTotals = [
            'total' => $totalSignalements,
            'toSend' => $totalToSend,
            'quota' => $dailyQuota,
            'estimatedDays' => 0 < $dailyQuota ? $estimatedDaysToResolve : null,
        ];

        return $this->render('back/relance-automatique/index.html.twig', [
            'form' => $form->createView(),
            'kpis' => $kpis,
            'relanceTypes' => $relanceTypes,
            'relanceTotals' => $relanceTotals,
            'referenceAt' => $referenceAt,
            'signalements' => $paginatedResults['results'],
            'signalementsTotal' => $total,
            'signalementsPage' => $filters->getPage(),
            'signalementsPages' => $pages,
            'relanceLabels' => $relanceLabels,
            'listUrlParams' => $filters->getUrlParams(),
            'lastCalculationAt' => $lastCalculationAt,
        ]);
    }
}
