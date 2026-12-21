<?php

namespace App\Controller\Back;

use App\Entity\Bailleur;
use App\Entity\Territory;
use App\Form\BailleurType;
use App\Form\SearchBailleurType;
use App\Form\TransferSignalementsToBailleurType;
use App\Repository\BailleurRepository;
use App\Repository\PartnerRepository;
use App\Repository\SignalementRepository;
use App\Repository\TerritoryRepository;
use App\Service\ListFilters\SearchBailleur;
use App\Service\MessageHelper;
use App\Utils\FormHelper;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bo/bailleur')]
#[IsGranted('ROLE_ADMIN')]
class BackBailleurController extends AbstractController
{
    public function __construct(
        #[Autowire(param: 'standard_max_list_pagination')]
        private readonly int $maxListPagination,
        private readonly BailleurRepository $bailleurRepository,
    ) {
    }

    /**
     * @return array{FormInterface<mixed>, SearchBailleur, Paginator<Bailleur>}
     */
    private function handleSearch(Request $request, bool $fromSearchParams = false): array
    {
        $searchBailleur = new SearchBailleur();
        $form = $this->createForm(SearchBailleurType::class, $searchBailleur);
        FormHelper::handleFormSubmitFromRequestOrSearchParams($form, $request, $fromSearchParams);
        if ($form->isSubmitted() && !$form->isValid()) {
            $searchBailleur = new SearchBailleur();
        }
        /** @var Paginator<Bailleur> $paginatedBailleurs */
        $paginatedBailleurs = $this->bailleurRepository->findFilteredPaginated($searchBailleur, $this->maxListPagination);

        return [$form, $searchBailleur, $paginatedBailleurs];
    }

    #[Route('/', name: 'back_bailleur_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        [$form, $searchBailleur, $paginatedBailleurs] = $this->handleSearch($request);

        return $this->render('back/bailleur/index.html.twig', [
            'form' => $form,
            'searchBailleur' => $searchBailleur,
            'bailleurs' => $paginatedBailleurs,
            'pages' => (int) ceil($paginatedBailleurs->count() / $this->maxListPagination),
        ]);
    }

    #[Route('/ajout', name: 'back_bailleur_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $bailleur = new Bailleur();
        $form = $this->createForm(BailleurType::class, $bailleur);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $selectedTerritories = $form->get('bailleurTerritories')->getData();
            foreach ($selectedTerritories as $territory) {
                $bailleur->addTerritory($territory);
            }
            $entityManager->persist($bailleur);
            $entityManager->flush();
            $this->addFlash('success', ['title' => 'Bailleur créé',
                'message' => 'Le bailleur a bien été créé.',
            ]);

            return $this->redirectToRoute('back_bailleur_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('back/bailleur/edit.html.twig', [
            'bailleur' => $bailleur,
            'form' => $form,
            'create' => true,
        ]);
    }

    #[Route('/editer/{bailleur}', name: 'back_bailleur_edit', methods: ['GET', 'POST'])]
    public function edit(
        Bailleur $bailleur,
        Request $request,
        EntityManagerInterface $entityManager,
        TerritoryRepository $territoryRepository,
        SignalementRepository $signalementRepository,
    ): Response {
        $form = $this->createForm(BailleurType::class, $bailleur);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $selectedTerritories = $form->get('bailleurTerritories')->getData();
            foreach ($bailleur->getBailleurTerritories() as $bt) {
                if (!in_array($bt->getTerritory(), $selectedTerritories, true)) {
                    $bailleur->removeBailleurTerritory($bt);
                    $entityManager->remove($bt);
                }
            }
            $currentTerritories = $bailleur->getBailleurTerritories()
                ->map(static fn ($bt) => $bt->getTerritory())
                ->toArray();

            foreach ($selectedTerritories as $territory) {
                if (!in_array($territory, $currentTerritories, true)) {
                    $bailleur->addTerritory($territory);
                }
            }

            $entityManager->flush();
            $this->addFlash('success', ['title' => 'Modifications enregistrées', 'message' => 'Le bailleur a bien été modifié.']);

            return $this->redirectToRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]);
        }

        $linkedSignalements = $signalementRepository->findWithAddressByBailleur($bailleur);
        $linkedSignalementsWithoutAddress = $signalementRepository->findWithoutAddressByBailleur($bailleur);
        $linkedPartners = $bailleur->getPartners();
        $transferSignalementsToBailleurForm = $this->createTransferSignalementsForm($bailleur, $territoryRepository->findBySignalementsOfBailleur($bailleur));

        return $this->render('back/bailleur/edit.html.twig', [
            'form' => $form,
            'bailleur' => $bailleur,
            'create' => false,
            'linkedSignalements' => $linkedSignalements,
            'linkedSignalementsWithoutAddress' => $linkedSignalementsWithoutAddress,
            'transferSignalementsToBailleurForm' => $transferSignalementsToBailleurForm,
            'linkedPartners' => $linkedPartners,
        ]);
    }

    #[Route('/supprimer/{bailleur}', name: 'back_bailleur_delete', methods: ['POST'])]
    public function delete(
        Bailleur $bailleur,
        Request $request,
        EntityManagerInterface $entityManager,
        SignalementRepository $signalementRepository,
        PartnerRepository $partnerRepository,
    ): JsonResponse {
        if (!$this->isCsrfTokenValid('bailleur_delete', $request->query->get('_token'))) {
            $flashMessages[] = ['type' => 'alert', 'title' => 'Erreur', 'message' => MessageHelper::ERROR_MESSAGE_CSRF];

            return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages, 'closeModal' => false]);
        }
        $links = [];
        if ($nbSignalements = $signalementRepository->count(['bailleur' => $bailleur])) {
            $links[] = $nbSignalements.' signalement'.($nbSignalements > 1 ? 's' : '');
        }
        if ($nbPartners = $partnerRepository->count(['bailleur' => $bailleur])) {
            $links[] = $nbPartners.' partenaire'.($nbPartners > 1 ? 's' : '');
        }
        if ($links) {
            $flashMessages[] = ['type' => 'alert', 'title' => 'Erreur de suppression', 'message' => 'Le bailleur ne peut pas être supprimé car il est lié à '.implode(' et ', $links).'.'];

            return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages, 'closeModal' => false]);
        }
        foreach ($bailleur->getBailleurTerritories() as $bailleurTerritory) {
            $entityManager->remove($bailleurTerritory);
        }
        $entityManager->remove($bailleur);
        $entityManager->flush();
        $flashMessages[] = ['type' => 'success', 'title' => 'Bailleur supprimé', 'message' => 'Le bailleur a bien été supprimé.'];

        [, $searchBailleur, $paginatedBailleurs] = $this->handleSearch($request, true);
        $tableListResult = $this->renderView('back/bailleur/_table-list-results.html.twig', [
            'searchBailleur' => $searchBailleur,
            'bailleurs' => $paginatedBailleurs,
            'pages' => (int) ceil($paginatedBailleurs->count() / $this->maxListPagination),
        ]);
        $titleListResult = $this->renderView('back/bailleur/_title-list-results.html.twig', [
            'bailleurs' => $paginatedBailleurs,
        ]);
        $htmlTargetContents = [
            ['target' => '#table-list-results', 'content' => $tableListResult],
            ['target' => '#title-list-results', 'content' => $titleListResult],
        ];

        return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages, 'closeModal' => true, 'htmlTargetContents' => $htmlTargetContents]);
    }

    #[Route('/transferer-signalements/{bailleur}', name: 'back_transfer_signalements_to_bailleur', methods: ['POST'])]
    public function transferSignalements(
        Bailleur $bailleur,
        Request $request,
        EntityManagerInterface $entityManager,
        TerritoryRepository $territoryRepository,
        SignalementRepository $signalementRepository,
    ): Response {
        // Les signalements sans adresse n'ont pas de territoire : ils ne sont pas transférables
        $territories = $territoryRepository->findBySignalementsOfBailleur($bailleur);
        if (empty($territories)) {
            $this->addFlash('alert', ['title' => 'Erreur de transfert', 'message' => 'Le bailleur ne possède aucun signalement à transférer.']);

            return $this->redirectToRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]);
        }
        $transferSignalementsToBailleurForm = $this->createTransferSignalementsForm($bailleur, $territories);
        $transferSignalementsToBailleurForm->handleRequest($request);
        if ($transferSignalementsToBailleurForm->isSubmitted() && $transferSignalementsToBailleurForm->isValid()) {
            /** @var Bailleur $newBailleur */
            $newBailleur = $transferSignalementsToBailleurForm->get('newBailleur')->getData();
            /** @var Territory $territory */
            $territory = TransferSignalementsToBailleurType::getSelectedTerritory($transferSignalementsToBailleurForm, $territories);
            $signalements = $signalementRepository->findWithAddressByBailleur($bailleur, $territory);
            foreach ($signalements as $signalement) {
                $signalement->setBailleur($newBailleur);
                $signalement->setDenominationProprio($newBailleur->getName());
            }
            $entityManager->flush();
            $this->addFlash('success', [
                'title' => 'Transfert réussi',
                'message' => \sprintf(
                    '%d signalement(s) du territoire %s transféré(s) vers le bailleur %s.',
                    \count($signalements),
                    $territory->getZipAndName(),
                    $newBailleur->getName()
                ),
            ]);
        } else {
            $errorMessages = [];
            foreach ($transferSignalementsToBailleurForm->getErrors(true) as $error) {
                $errorMessages[] = $error->getMessage();
            }
            $this->addFlash('alert', [
                'title' => 'Erreur de transfert',
                'message' => $errorMessages ? implode(' ', $errorMessages) : 'Le formulaire de transfert n\'a pas été soumis correctement.',
            ]);
        }

        return $this->redirectToRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]);
    }

    /**
     * @param array<int, Territory> $territories
     *
     * @return FormInterface<mixed>
     */
    private function createTransferSignalementsForm(Bailleur $bailleur, array $territories): FormInterface
    {
        return $this->createForm(TransferSignalementsToBailleurType::class, null, [
            'action' => $this->generateUrl('back_transfer_signalements_to_bailleur', ['bailleur' => $bailleur->getId()]),
            'method' => 'POST',
            'territories' => $territories,
            'current_bailleur' => $bailleur,
        ]);
    }
}
