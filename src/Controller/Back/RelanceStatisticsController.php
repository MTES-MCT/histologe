<?php

namespace App\Controller\Back;

use App\Dto\RelanceStatisticsFilters;
use App\Entity\Enum\RelanceType;
use App\Entity\User;
use App\Form\RelanceStatisticsFilterType;
use App\Repository\Query\Statistics\RelanceStatisticsQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bo/statistiques/relances')]
#[IsGranted(User::ROLE_ADMIN)]
class RelanceStatisticsController extends AbstractController
{
    #[Route('/', name: 'back_relance_statistics', methods: ['GET'])]
    public function index(
        Request $request,
        RelanceStatisticsQuery $statisticsQuery,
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
            );
            $form->submit($filterParameters, false);
            if (!$form->isValid()) {
                $filters = new RelanceStatisticsFilters();
                $form = $this->createForm(RelanceStatisticsFilterType::class, $filters);
            }
        }

        $referenceAt = new \DateTimeImmutable();
        $statistics = $statisticsQuery->getStatistics($filters, $referenceAt);
        $relanceTypes = [];
        $totalSignalements = 0;
        $totalToSend = 0;
        $estimatedDaysToResolve = 0;

        foreach (RelanceType::cases() as $type) {
            $label = self::relanceTypeLabel($type);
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

        return $this->render('back/statistiques/relances.html.twig', [
            'title' => 'Pilotage des relances automatiques',
            'form' => $form->createView(),
            'statistics' => $statistics,
            'relanceTypes' => $relanceTypes,
            'relanceTotals' => $relanceTotals,
            'referenceAt' => $referenceAt,
        ]);
    }

    private static function relanceTypeLabel(RelanceType $type): string
    {
        return match ($type) {
            RelanceType::RELANCE_1 => 'Première relance',
            RelanceType::RELANCE_2 => 'Deuxième relance',
            RelanceType::RELANCE_3 => 'Troisième relance',
            RelanceType::RELANCE_LOOP => 'Relance en boucle',
        };
    }
}
