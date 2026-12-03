<?php

namespace App\Controller\Back;

use App\Dto\RelanceStatisticsFilters;
use App\Entity\Enum\RelanceType;
use App\Entity\User;
use App\Form\RelanceStatisticsFilterType;
use App\Repository\Query\Statistics\RelanceStatisticsListQuery;
use App\Repository\Query\Statistics\RelanceStatisticsQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bo/statistiques/relances')]
#[IsGranted(User::ROLE_ADMIN)]
class RelanceAutomatiqueController extends AbstractController
{
    private const RELANCE_LIST_PAGE_SIZE = 25;

    #[Route('/', name: 'back_relance_statistics', methods: ['GET'])]
    public function index(
        Request $request,
        RelanceStatisticsQuery $statisticsQuery,
        RelanceStatisticsListQuery $listQuery,
        #[Autowire(env: 'LIMIT_DAILY_RELANCES_BY_REQUEST')]
        int $dailyQuota,
    ): Response {
        $filters = new RelanceStatisticsFilters();
        $form = $this->createForm(RelanceStatisticsFilterType::class, $filters);

        if ($request->query->count() > 0) {
            $filterParameters = $request->query->all();
            unset(
                $filterParameters['context'],
                $filterParameters['lastRelanceFrom'],
                $filterParameters['lastRelanceTo'],
                $filterParameters['nextRelanceFrom'],
                $filterParameters['nextRelanceTo'],
                $filterParameters['indicator'],
                $filterParameters['page'],
            );
            $form->submit($filterParameters, false);
            if (!$form->isValid()) {
                $filters = new RelanceStatisticsFilters();
                $form = $this->createForm(RelanceStatisticsFilterType::class, $filters);
            }
        }

        $referenceAt = new \DateTimeImmutable();
        $statistics = $statisticsQuery->getStatistics($filters, $referenceAt);
        $allowedIndicators = ['tracked', 'toSend', 'upcoming', 'overdueIneligible', 'undefinedDeadline', 'averageDelayDays'];
        $requestedIndicator = $request->query->get('indicator');
        $indicator = is_string($requestedIndicator) && in_array($requestedIndicator, $allowedIndicators, true)
            ? $requestedIndicator
            : null;
        $totalSignalementsInList = $listQuery->count($filters, $referenceAt, $indicator);
        $pages = max(1, (int) ceil($totalSignalementsInList / self::RELANCE_LIST_PAGE_SIZE));
        $page = min(max(1, $request->query->getInt('page', 1)), $pages);
        $signalements = $listQuery->findPage(
            $filters,
            $referenceAt,
            $indicator,
            $page,
            self::RELANCE_LIST_PAGE_SIZE,
        );

        $relanceLabels = [];
        $relanceTypes = [];
        $totalSignalements = 0;
        $totalToSend = 0;
        $estimatedDaysToResolve = 0;

        foreach (RelanceType::cases() as $type) {
            $label = RelanceType::relanceTypeLabel($type);
            $relanceLabels[$type->value] = $label;
            $counts = $statistics['byType'][$type->value];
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

        $filterUrlParams = [
            'territory' => $filters->territory?->getId(),
            'nextRelanceType' => $filters->nextRelanceType?->value,
            'lastRelanceType' => $filters->lastRelanceType,
            'deadlineStatus' => $filters->deadlineStatus,
            'eligibility' => $filters->eligibility,
        ];
        $filterUrlParams = array_filter($filterUrlParams, static fn (mixed $value): bool => null !== $value && '' !== $value);
        $listUrlParams = $filterUrlParams;
        if (null !== $indicator) {
            $listUrlParams['indicator'] = $indicator;
        }

        $kpiIndicators = [
            'tracked' => 'Signalements suivis',
            'toSend' => 'Relances à envoyer',
            'upcoming' => 'Échéances à venir',
            'overdueIneligible' => 'Échéances dépassées',
            'undefinedDeadline' => 'Échéances non définies',
            'averageDelayDays' => 'Retard moyen',
        ];

        return $this->render('back/relance-automatique/index.html.twig', [
            'form' => $form->createView(),
            'statistics' => $statistics,
            'relanceTypes' => $relanceTypes,
            'relanceTotals' => $relanceTotals,
            'referenceAt' => $referenceAt,
            'signalements' => $signalements,
            'signalementsTotal' => $totalSignalementsInList,
            'signalementsPage' => $page,
            'signalementsPages' => $pages,
            'relanceLabels' => $relanceLabels,
            'indicator' => $indicator,
            'kpiIndicators' => $kpiIndicators,
            'filterUrlParams' => $filterUrlParams,
            'listUrlParams' => $listUrlParams,
        ]);
    }
}
