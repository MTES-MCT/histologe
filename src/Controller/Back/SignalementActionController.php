<?php

namespace App\Controller\Back;

use App\Dto\AgentSelection;
use App\Dto\RefusSignalement;
use App\Entity\Enum\AffectationStatus;
use App\Entity\Enum\MotifCloture;
use App\Entity\Enum\MotifRefus;
use App\Entity\Enum\ProcedureCategory;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviCategory;
use App\Entity\Signalement;
use App\Entity\SignalementProcedure;
use App\Entity\Suivi;
use App\Entity\SuiviFile;
use App\Entity\User;
use App\Factory\SignalementSearchQueryFactory;
use App\Form\AddSuiviType;
use App\Form\AgentSelectionType;
use App\Form\CloseSignalementType;
use App\Form\ProcedureEngageeType;
use App\Form\RefusSignalementType;
use App\Manager\AffectationManager;
use App\Manager\RelanceStateRecalculator;
use App\Manager\SignalementManager;
use App\Manager\SuiviManager;
use App\Manager\UserSignalementSubscriptionManager;
use App\Repository\AffectationRepository;
use App\Repository\Behaviour\AffectationUpdater;
use App\Repository\SuiviRepository;
use App\Repository\UserRepository;
use App\Repository\UserSignalementSubscriptionRepository;
use App\Security\Voter\SignalementVoter;
use App\Security\Voter\SuiviVoter;
use App\Service\Gouv\Rnb\RnbService;
use App\Service\MessageHelper;
use App\Service\RequestDataExtractor;
use App\Service\Signalement\ProcedureEngageeService;
use App\Service\Signalement\Suivi\SuiviDescriptionHelper;
use App\Service\Signalement\TabOrientation\TabOrientationService;
use App\Service\SignalementAddressContentService;
use App\Utils\FormHelper;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bo/signalements')]
class SignalementActionController extends AbstractController
{
    public function __construct(
        private readonly SuiviManager $suiviManager,
        private readonly RelanceStateRecalculator $relanceStateRecalculator,
        #[Autowire(service: 'html_sanitizer.sanitizer.app.message_sanitizer')]
        private readonly HtmlSanitizerInterface $htmlSanitizer,
        #[Autowire(env: 'EDITION_SUIVI_ENABLE')]
        private readonly bool $editionSuiviEnable,
        #[Autowire(env: 'DELAY_SUIVI_EDITABLE_IN_MINUTES')]
        private readonly int $delaySuiviEditableInMinutes,
        private readonly SuiviDescriptionHelper $suiviDescriptionHelper,
    ) {
    }

    #[Route('/{uuid:signalement}/accept', name: 'back_signalement_accept_post', methods: 'POST')]
    public function validationResponseSignalementPost(
        Signalement $signalement,
        Request $request,
        UserSignalementSubscriptionManager $userSignalementSubscriptionManager,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $this->denyAccessUnlessGranted(SignalementVoter::SIGN_VALIDATE, $signalement);
        /** @var User $user */
        $user = $this->getUser();
        $partner = $user->getPartnerInTerritoryOrFirstOne($signalement->getAddress()->getTerritory());

        $agentSelection = (new AgentSelection())->setSignalement($signalement);
        $form = $this->createForm(AgentSelectionType::class, $agentSelection, [
            'only_rt' => true,
            'label' => 'Sélectionnez le(s) responsable(s) de territoire à abonner au dossier',
        ]);
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            return $this->json(['code' => Response::HTTP_BAD_REQUEST]);
        }
        if (!$form->isValid()) {
            $response = ['code' => Response::HTTP_BAD_REQUEST, 'errors' => FormHelper::getErrorsFromForm(form: $form, withPrefix: true)];

            return $this->json($response, $response['code']);
        }
        foreach ($agentSelection->getAgents() as $agent) {
            $userSignalementSubscriptionManager->createOrGet($agent, $signalement, $user);
        }
        $wasActive = SignalementStatus::ACTIVE === $signalement->getStatut();
        $signalement->setValidatedAt(new \DateTimeImmutable());
        $signalement->setStatut(SignalementStatus::ACTIVE);
        $suivi = $this->suiviManager->createSuivi(
            signalement: $signalement,
            description: '',
            category: SuiviCategory::SIGNALEMENT_IS_ACTIVE,
            partner: $partner,
            user : $user,
            isVisibleForUsager: true,
            createSubscription: false,
        );
        if (!$wasActive) {
            $this->suiviManager->recalculateRelanceStateAfterActivationIfNeeded($signalement, $suivi);
        }

        $entityManager->flush();

        $this->addFlash('success', ['title' => 'Signalement accepté', 'message' => 'Le signalement a bien été accepté.']);

        return $this->json(['redirect' => true, 'url' => $this->generateUrl('back_signalement_view', ['uuid' => $signalement->getUuid()])]);
    }

    #[Route('/{uuid:signalement}/accept', name: 'back_signalement_accept', methods: 'GET')]
    public function validationResponseSignalement(
        Signalement $signalement,
        Request $request,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted(SignalementVoter::SIGN_VALIDATE, $signalement);
        /** @var User $user */
        $user = $this->getUser();
        $partner = $user->getPartnerInTerritoryOrFirstOne($signalement->getAddress()->getTerritory());
        if ($this->isGranted('ROLE_ADMIN') || (count($userRepository->findActiveTerritoryAdminsInPartner($partner)) > 1)) {
            $this->addFlash('error', 'Vous devez sélectionner les responsables de territoire à abonner au dossier.');

            return $this->redirectToRoute('back_signalement_view', ['uuid' => $signalement->getUuid()]);
        }
        if ($this->isCsrfTokenValid('signalement_validation_response_'.$signalement->getId(), (string) $request->query->get('_token'))) {
            $wasActive = SignalementStatus::ACTIVE === $signalement->getStatut();
            $signalement->setValidatedAt(new \DateTimeImmutable());
            $signalement->setStatut(SignalementStatus::ACTIVE);
            $subscriptionCreated = false;
            $suivi = $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: '',
                category: SuiviCategory::SIGNALEMENT_IS_ACTIVE,
                partner: $partner,
                user : $user,
                isVisibleForUsager: true,
                subscriptionCreated: $subscriptionCreated,
            );
            if (!$wasActive) {
                $this->suiviManager->recalculateRelanceStateAfterActivationIfNeeded($signalement, $suivi);
            }
            $entityManager->flush();
            $this->addFlash('success', ['title' => 'Signalement accepté', 'message' => 'Le signalement a bien été accepté.']);
            if ($subscriptionCreated) {
                $this->addFlash('success', ['title' => 'Signalement accepté', 'message' => User::MSG_SUBSCRIPTION_CREATED]);
            }
        } else {
            $this->addFlash('error', 'Une erreur est survenue, veuillez réessayer.');
        }

        return $this->redirectToRoute('back_signalement_view', ['uuid' => $signalement->getUuid()]);
    }

    #[Route('/{uuid:signalement}/deny', name: 'back_signalement_deny', methods: 'POST')]
    public function validationResponseDenySignalement(
        Signalement $signalement,
        Request $request,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $this->denyAccessUnlessGranted(SignalementVoter::SIGN_VALIDATE, $signalement);
        $refusSignalement = (new RefusSignalement())->setSignalement($signalement);
        $refusSignalementRoute = $this->generateUrl('back_signalement_deny', ['uuid' => $signalement->getUuid()]);
        $form = $this->createForm(RefusSignalementType::class, $refusSignalement, ['action' => $refusSignalementRoute]);
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            return $this->json(['code' => Response::HTTP_BAD_REQUEST]);
        }
        if (!$form->isValid()) {
            $response = ['code' => Response::HTTP_BAD_REQUEST, 'errors' => FormHelper::getErrorsFromForm(form: $form, withPrefix: true)];

            return $this->json($response, $response['code']);
        }
        /** @var MotifRefus $motifRefus */
        $motifRefus = $refusSignalement->getMotifRefus();
        $signalement->setMotifRefus($motifRefus);
        $description = $this->suiviDescriptionHelper->buildDescriptionForCreation(SuiviCategory::SIGNALEMENT_IS_REFUSED, [
            'motif' => $motifRefus->label(),
            'description' => $refusSignalement->getDescription(),
        ]);

        /** @var User $user */
        $user = $this->getUser();
        $signalement->setStatut(SignalementStatus::REFUSED);
        $subscriptionCreated = false;
        $this->suiviManager->createSuivi(
            signalement: $signalement,
            description: $description,
            category: SuiviCategory::SIGNALEMENT_IS_REFUSED,
            partner: $user->getPartnerInTerritoryOrFirstOne($signalement->getAddress()->getTerritory()),
            user : $user,
            isVisibleForUsager: true,
            files: $refusSignalement->getFiles(),
            subscriptionCreated: $subscriptionCreated,
        );
        $entityManager->flush();
        $this->addFlash('success', ['title' => 'Signalement refusé', 'message' => 'Le signalement a bien été refusé.']);
        if ($subscriptionCreated) {
            $this->addFlash('success', ['title' => 'Signalement refusé', 'message' => User::MSG_SUBSCRIPTION_CREATED]);
        }

        $url = $this->generateUrl('back_signalement_view', ['uuid' => $signalement->getUuid()], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->json(['redirect' => true, 'url' => $url]);
    }

    #[Route('/{uuid:signalement}/close-signalement', name: 'back_signalement_close')]
    public function closeSignalement(
        Signalement $signalement,
        Request $request,
        AffectationManager $affectationManager,
        SignalementSearchQueryFactory $signalementSearchQueryFactory,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$this->isGranted(SignalementVoter::SIGN_CLOSE, $signalement)) {
            return $this->json(['code' => Response::HTTP_FORBIDDEN, 'message' => 'Vous n\'êtes pas autorisé à fermer ce signalement ou cette affectation.'], Response::HTTP_FORBIDDEN);
        }
        $validationGroup = 'close_signalement';
        if ($request->request->has('_validate_step')) {
            $validationGroup = 'close_signalement_step_'.$request->request->get('_validate_step');
        }
        $form = $this->createForm(CloseSignalementType::class, $signalement, [
            'action' => $this->generateUrl('back_signalement_close', ['uuid' => $signalement->getUuid()]),
            'validation_groups' => [$validationGroup],
        ]);
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            $html = $this->renderView('_partials/signalement/_panel-close-signalement-form.html.twig', ['closeSignalementForm' => $form, 'signalement' => $signalement]);

            return $this->json(['content' => $html]);
        }
        if (!$form->isValid()) {
            $response = ['code' => Response::HTTP_BAD_REQUEST, 'errors' => FormHelper::getErrorsFromForm(form: $form, withPrefix: true)];

            return $this->json($response, $response['code']);
        }
        if ($request->request->has('_validate_step')) {
            return $this->json(['code' => Response::HTTP_OK]);
        }
        // persist procedures
        foreach ($signalement->getSignalementProcedures(ProcedureCategory::PROCEDURE_RETENUE) as $signalementProcedure) {
            $entityManager->remove($signalementProcedure);
        }
        $entityManager->flush();
        foreach ($form->get('procedures')->getData() as $procedure) {
            $signalementProcedure = (new SignalementProcedure())->setSignalement($signalement)->setProcedureType($procedure)->setProcedureCategory(ProcedureCategory::PROCEDURE_RETENUE);
            $signalement->addSignalementProcedure($signalementProcedure);
            $entityManager->persist($signalementProcedure);
        }
        /** @var User $user */
        $user = $this->getUser();
        $partner = $user->getPartnerInTerritoryOrFirstOne($signalement->getAddress()->getTerritory());

        $signalement->setStatut(SignalementStatus::CLOSED);
        $signalement->setClosedAt(new \DateTimeImmutable());
        $signalement->setComCloture($signalement->getComCloture() ? $this->htmlSanitizer->sanitize($signalement->getComCloture()) : null);
        $signalement->setClosedBy($user);
        /** @var MotifCloture $motifCloture */
        $motifCloture = $signalement->getMotifCloture();

        if ($signalement->getTravauxMiseEnConformite() && !in_array($motifCloture, MotifCloture::getListNeedTravauxPrecisions(), true)) {
            $signalement->setTravauxMiseEnConformite(null);
        }
        if ($signalement->getDepartOccupantAt() && MotifCloture::DEPART_OCCUPANT !== $signalement->getMotifCloture()) {
            $signalement->setDepartOccupantAt(null);
        }

        $description = $this->suiviManager->buildDescriptionClotureSignalement([
            'subject' => 'tous les partenaires',
            'motif_cloture' => $motifCloture,
            'date_depart_occupant' => $signalement->getDepartOccupantAt(),
            'motif_suivi' => $signalement->getComCloture(),
            'procedures' => $signalement->getSignalementProcedures(ProcedureCategory::PROCEDURE_RETENUE),
        ]);
        $this->suiviManager->createSuivi(
            signalement: $signalement,
            description: $description,
            category: SuiviCategory::SIGNALEMENT_IS_CLOSED,
            partner: $partner,
            user: $user,
            isVisibleForUsager: (bool) $form->get('isVisibleForUsager')->getData(),
            isVisibleForBailleur: $form->has('isVisibleForBailleur') ? (bool) $form->get('isVisibleForBailleur')->getData() : false,
            files: $form->has('files') ? $form->get('files')->getData() : [],
        );
        // à garder aprés la création du suivi afin que les notifications de fermeture partent bien (avant la suppression des abonnements)
        $affectationManager->closeBySignalement($signalement, $motifCloture, $user, $partner);

        $entityManager->flush();
        $this->addFlash('success', ['title' => 'Dossier fermé', 'message' => sprintf('Le dossier #%s a bien été fermé.', $signalement->getReference())]);
        $signalementSearchQuery = $signalementSearchQueryFactory->createFromCookie($request);
        $url = $this->generateUrl('back_signalements_index', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $url .= $signalementSearchQuery?->getQueryStringForUrl();

        return $this->json(['redirect' => true, 'url' => $url]);
    }

    #[Route('/{uuid:signalement}/suivi/add', name: 'back_signalement_add_suivi', methods: 'POST')]
    #[IsGranted(SignalementVoter::SIGN_CREATE_SUIVI, subject: 'signalement')]
    public function addSuiviSignalement(
        Signalement $signalement,
        Request $request,
        LoggerInterface $logger,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $suivi = (new Suivi())->setSignalement($signalement);
        $addSuiviRoute = $this->generateUrl('back_signalement_add_suivi', ['uuid' => $signalement->getUuid()]);
        $form = $this->createForm(AddSuiviType::class, $suivi, ['action' => $addSuiviRoute]);
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            return $this->json(['code' => Response::HTTP_BAD_REQUEST]);
        }
        if (!$form->isValid()) {
            $response = ['code' => Response::HTTP_BAD_REQUEST, 'errors' => FormHelper::getErrorsFromForm(form: $form, withPrefix: true)];

            return $this->json($response, $response['code']);
        }
        try {
            /** @var User $user */
            $user = $this->getUser();
            $subscriptionCreated = false;
            $suivi = $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: $suivi->getDescription(raw: true),
                category: SuiviCategory::MESSAGE_PARTNER,
                partner: $user->getPartnerInTerritoryOrFirstOne($signalement->getAddress()->getTerritory()),
                user: $user,
                isVisibleForUsager: $suivi->getIsVisibleForUsager(),
                isVisibleForBailleur: $suivi->getIsVisibleForBailleur(),
                files: $form->get('files')->getData(),
                subscriptionCreated: $subscriptionCreated,
            );
            $entityManager->flush();
        } catch (\Throwable $exception) {
            $logger->error($exception->getMessage());
            $errors = ['main' => ['errors' => ['Une erreur est survenue lors de la publication, veuillez réessayer.']]];
            $response = ['code' => Response::HTTP_BAD_REQUEST, 'errors' => $errors];

            return $this->json($response, $response['code']);
        }
        $flashMessages[] = ['type' => 'success', 'title' => 'Suivi publié', 'message' => 'Le suivi a bien été publié.'];
        if ($subscriptionCreated) {
            $flashMessages[] = ['type' => 'success', 'title' => 'Abonnement au dossier', 'message' => User::MSG_SUBSCRIPTION_CREATED];
        }
        $htmlTargetContents = [['target' => '#list-suivis', 'content' => $this->renderView('back/signalement/view/suivis.html.twig', ['signalement' => $signalement])]];
        $functions = [['name' => 'applyFilter'], ['name' => 'updateBtnAddSuiviForm']];

        return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages, 'closeModal' => true, 'htmlTargetContents' => $htmlTargetContents, 'functions' => $functions, 'resetForm' => true]);
    }

    #[Route('/{uuid:signalement}/suivi/delete', name: 'back_signalement_delete_suivi', methods: 'POST')]
    public function deleteSuivi(
        Request $request,
        Signalement $signalement,
        SuiviRepository $suiviRepository,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $suivi = $suiviRepository->findOneBy(['id' => $request->query->get('suivi')]);
        if (!$suivi) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted(SuiviVoter::SUIVI_DELETE, $suivi);
        $suiviSignalement = $suivi->getSignalement();
        $isRelevantForRelance = $suivi->getIsVisibleForUsager()
            || SuiviCategory::ASK_FEEDBACK_SENT === $suivi->getCategory();
        if ($this->isCsrfTokenValid('signalement_delete_suivi_'.$signalement->getId(), (string) $request->request->get('_token'))) {
            $limit = new \DateTimeImmutable('-'.$this->delaySuiviEditableInMinutes.' minutes');
            $isPhysicalDeletion = $suivi->getCreatedAt() > $limit && $this->editionSuiviEnable;
            if ($isPhysicalDeletion) {
                $entityManager->remove($suivi);
            } else {
                /** @var User $user */
                $user = $this->getUser();
                $suivi->setDeletedAt(new \DateTimeImmutable());
                $suivi->setDeletedBy($user);
            }
            $entityManager->flush();
            if ($isPhysicalDeletion && $isRelevantForRelance && $this->isRelanceStateRecalculationInScope($suiviSignalement)) {
                $this->relanceStateRecalculator->recalculate($suiviSignalement);
                $entityManager->flush();
            }
            $flashMessages[] = ['type' => 'success', 'title' => 'Suivi supprimé', 'message' => 'Le suivi a été supprimé.'];
            $htmlTargetContents = [['target' => '#list-suivis', 'content' => $this->renderView('back/signalement/view/suivis.html.twig', ['signalement' => $signalement])]];
            $functions = [['name' => 'applyFilter']];

            return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages, 'htmlTargetContents' => $htmlTargetContents, 'functions' => $functions]);
        }
        $flashMessages[] = ['type' => 'alert', 'title' => 'Erreur de suppression', 'message' => MessageHelper::ERROR_MESSAGE_CSRF];

        return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages]);
    }

    #[Route('/suivi/{suivi}/edit', name: 'back_signalement_edit_suivi', methods: ['GET', 'POST'])]
    public function editSuivi(
        Request $request,
        Suivi $suivi,
        EntityManagerInterface $entityManager,
        FormFactoryInterface $formFactory,
    ): JsonResponse {
        $this->denyAccessUnlessGranted(SuiviVoter::SUIVI_EDIT, $suivi);
        $isVisibleForUsagerBeforeEdit = $suivi->getIsVisibleForUsager();
        $suivi->setSuiviTransformerService(null); // bloque la génération du html des suivi liées dans la description du suivi a editer (textarea)
        $form = $formFactory->createNamed('edit_suivi', AddSuiviType::class, $suivi, [
            'action' => $this->generateUrl('back_signalement_edit_suivi', ['suivi' => $suivi->getId()]),
        ]
        );

        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            if (!$form->isValid()) {
                $response = ['code' => Response::HTTP_BAD_REQUEST, 'errors' => FormHelper::getErrorsFromForm(form: $form, withPrefix: true)];

                return $this->json($response, $response['code']);
            }
            foreach ($suivi->getSuiviFiles() as $suiviFile) {
                $entityManager->remove($suiviFile);
            }
            $entityManager->flush();
            if ($isVisibleForUsagerBeforeEdit !== $suivi->getIsVisibleForUsager()
                && $this->isRelanceStateRecalculationInScope($suivi->getSignalement())) {
                $this->relanceStateRecalculator->recalculate($suivi->getSignalement());
            }
            foreach ($form->get('files')->getData() as $file) {
                $suiviFile = (new SuiviFile())->setFile($file)->setSuivi($suivi)->setTitle($file->getTitle());
                $entityManager->persist($suiviFile);
            }
            $entityManager->flush();

            $response = ['code' => Response::HTTP_OK];
            $flashMessages[] = ['type' => 'success', 'title' => 'Suivi modifié', 'message' => 'Le suivi a été modifié avec succès !'];
            $entityManager->refresh($suivi); // on rafraichit afin d'avoir le SuiviTransformerService et que les potentiels documents liés s'affiche sur le suivi
            $htmlTargetContents = [['target' => '#list-suivis', 'content' => $this->renderView('back/signalement/view/suivis.html.twig', ['signalement' => $suivi->getSignalement()])]];
            $functions = [['name' => 'applyFilter']];

            return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages, 'closeModal' => true, 'htmlTargetContents' => $htmlTargetContents, 'functions' => $functions]);
        }

        $html = $this->renderView('back/signalement/view/add-edit-suivi-form.html.twig', [
            'form' => $form,
            'formId' => 'panel-edit-suivi-form',
            'signalement' => $suivi->getSignalement(),
        ]);

        return $this->json(['content' => $html]);
    }

    private function isRelanceStateRecalculationInScope(Signalement $signalement): bool
    {
        return null !== $signalement->getId()
            && SignalementStatus::ACTIVE === $signalement->getStatut()
            && false === $signalement->getIsImported();
    }

    #[Route('/{uuid:signalement}/reopen', name: 'back_signalement_reopen')]
    public function reopenSignalement(
        Signalement $signalement,
        Request $request,
        AffectationUpdater $affectationUpdater,
        SignalementManager $signalementManager,
        EntityManagerInterface $entityManager,
    ): RedirectResponse|JsonResponse {
        /** @var User $user */
        $user = $this->getUser();
        $wasActive = SignalementStatus::ACTIVE === $signalement->getStatut();
        $requestData = $request->query->all();
        $response = RequestDataExtractor::getArray($requestData, 'signalement-action');
        if ($this->isCsrfTokenValid('signalement_reopen_'.$signalement->getId(), (string) $request->query->get('_token')) && !empty($response)) {
            if ($this->isGranted('ROLE_ADMIN_TERRITORY') && isset($response['reopenAll'])) {
                $affectationUpdater->updateStatusBySignalement(AffectationStatus::WAIT, $signalement);
                $reopenFor = null;
            } elseif (!$this->isGranted('ROLE_ADMIN_TERRITORY') && SignalementStatus::CLOSED === $signalement->getStatut()) {
                $this->addFlash('error', ['title' => 'Accès refusé', 'message' => 'Seul un responsable de territoire peut réouvrir un dossier fermé.']);

                return $this->redirectToRoute('back_signalement_view', ['uuid' => $signalement->getUuid()]);
            } else {
                $partner = $user->getPartnerInTerritoryOrFirstOne($signalement->getAddress()->getTerritory());
                $reopenFor = $partner->getNom();
                foreach ($partner->getAffectations() as $affectation) {
                    if ($affectation->getSignalement()->getId() === $signalement->getId()) {
                        $affectation->setStatut(AffectationStatus::WAIT);
                        break;
                    }
                }
            }
            if (SignalementStatus::INJONCTION_BAILLEUR !== $signalement->getStatut()) {
                if (SignalementStatus::CLOSED === $signalement->getStatut()) {
                    $signalementManager->reinitClotureValues($signalement);
                }
                $signalement->setStatut(SignalementStatus::ACTIVE);
            }
            $subscriptionCreated = false;
            $suivi = $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: $this->suiviDescriptionHelper->buildDescriptionForCreation(SuiviCategory::SIGNALEMENT_IS_REOPENED, ['partnerName' => $reopenFor]),
                category: SuiviCategory::SIGNALEMENT_IS_REOPENED,
                partner: $user->getPartnerInTerritoryOrFirstOne($signalement->getAddress()->getTerritory()),
                user: $user,
                isVisibleForUsager: ('1' === $request->query->get('publicSuivi')),
                subscriptionCreated: $subscriptionCreated,
            );
            if (!$wasActive && SignalementStatus::ACTIVE === $signalement->getStatut()) {
                $this->suiviManager->recalculateRelanceStateAfterActivationIfNeeded($signalement, $suivi);
            }
            $entityManager->flush();
            $this->addFlash('success', ['title' => 'Réouverture enregistrée', 'message' => 'Le dossier a bien été rouvert.']);
            if ($subscriptionCreated) {
                $this->addFlash('success', ['title' => 'Abonnement au dossier', 'message' => User::MSG_SUBSCRIPTION_CREATED]);
            }
        } else {
            $this->addFlash('error', 'Erreur lors de la réouverture du dossier, veuillez réessayer.');
        }

        return $this->redirectToRoute('back_signalement_view', ['uuid' => $signalement->getUuid()]);
    }

    #[Route('/{uuid:signalement}/set-rnb', name: 'back_signalement_set_rnb', methods: 'POST')]
    public function setRnbId(
        Signalement $signalement,
        Request $request,
        RnbService $rnbService,
        SignalementAddressContentService $signalementAddressContentService,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        if (!$this->isGranted(SignalementVoter::SIGN_EDIT_ACTIVE, $signalement) && !$this->isGranted(SignalementVoter::SIGN_EDIT_NEED_VALIDATION, $signalement)) {
            throw $this->createAccessDeniedException();
        }
        $requestData = $request->request->all();
        $rnbId = RequestDataExtractor::getString($requestData, 'rnbId');
        $token = RequestDataExtractor::getString($requestData, '_token');
        if (!$this->isCsrfTokenValid('signalement_set_rnb_'.$signalement->getUuid(), $token)) {
            $flashMessages[] = ['type' => 'alert', 'title' => 'Erreur', 'message' => MessageHelper::ERROR_MESSAGE_CSRF];

            return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages]);
        }
        if (!empty($signalement->getGeoloc())) {
            $flashMessages[] = ['type' => 'alert', 'title' => 'Erreur', 'message' => 'Le signalement a déjà une géolocalisation.'];

            return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages]);
        }
        $building = $rnbId ? $rnbService->getBuilding($rnbId) : null;
        if (!$building) {
            $flashMessages[] = ['type' => 'alert', 'title' => 'Erreur', 'message' => 'Le bâtiment n\'a pas été trouvé.'];

            return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages]);
        }
        $signalement->setRnbIdOccupant($building->getRnbId());
        $signalement->setNoBuildingFoundOccupant(false);
        $signalement->setGeoloc(['lat' => $building->getLat(), 'lng' => $building->getLng()]);
        $entityManager->flush();
        $flashMessages[] = ['type' => 'success', 'title' => 'Modifications enregistrées', 'message' => 'Le bâtiment a bien été mis à jour.'];
        $htmlTargetContents = $signalementAddressContentService->getHtmlTargetContentsForSignalementAddress($signalement);

        return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages, 'closeModal' => true, 'htmlTargetContents' => $htmlTargetContents]);
    }

    #[Route('/{uuid:signalement}/subscribe', name: 'back_signalement_subscribe_list', methods: 'POST')]
    public function subscribeList(
        Signalement $signalement,
        UserSignalementSubscriptionRepository $signalementSubscriptionRepository,
        UserSignalementSubscriptionManager $signalementSubscriptionManager,
        EntityManagerInterface $entityManager,
        Request $request,
    ): JsonResponse {
        $this->denyAccessUnlessGranted(SignalementVoter::SIGN_SUBSCRIBE, $signalement);
        /** @var User $user */
        $user = $this->getUser();
        $subscription = $signalementSubscriptionRepository->findOneBy(['signalement' => $signalement, 'user' => $user]);
        if (!$subscription) {
            throw $this->createAccessDeniedException();
        }
        $agentSelection = (new AgentSelection())->setSignalement($signalement);
        $agentsSubscriptionForm = $this->createForm(AgentSelectionType::class, $agentSelection);
        $agentsSubscriptionForm->handleRequest($request);
        if ($agentsSubscriptionForm->isSubmitted() && $agentsSubscriptionForm->isValid()) {
            foreach ($agentSelection->getAgents() as $agent) {
                $signalementSubscriptionManager->createOrGet($agent, $signalement, $user);
            }
            $entityManager->flush();
            $this->addFlash('success', ['title' => 'Abonnement au dossier', 'message' => 'Les agents ont bien été abonnés au dossier.']);

            return $this->json(['redirect' => true, 'url' => $this->generateUrl('back_signalement_view', ['uuid' => $signalement->getUuid()])]);
        }
        if (!$agentsSubscriptionForm->isSubmitted()) {
            return $this->json(['code' => Response::HTTP_BAD_REQUEST]);
        }
        $response = ['code' => Response::HTTP_BAD_REQUEST, 'errors' => FormHelper::getErrorsFromForm(form: $agentsSubscriptionForm, withPrefix: true)];

        return $this->json($response, $response['code']);
    }

    #[Route('/{uuid:signalement}/subscribe', name: 'back_signalement_subscribe', methods: 'GET')]
    public function subscribe(
        Signalement $signalement,
        UserSignalementSubscriptionManager $signalementSubscriptionManager,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted(SignalementVoter::SIGN_SUBSCRIBE, $signalement);
        $token = $request->query->get('_token');
        if (!$this->isCsrfTokenValid('subscribe', $token)) {
            $this->addFlash('error', MessageHelper::ERROR_MESSAGE_CSRF);

            return $this->redirectToRoute('back_signalement_view', ['uuid' => $signalement->getUuid()]);
        }

        /** @var User $user */
        $user = $this->getUser();

        $signalementSubscriptionManager->createOrGet($user, $signalement, $user);
        $entityManager->flush();

        $msg = 'Vous avez rejoint le dossier, vous apparaissez maintenant dans la liste des agents abonnés au dossier.
        Le dossier apparaît dans vos dossiers sur votre tableau de bord et vous recevrez les mises à jour du dossier.';
        $this->addFlash('success', ['title' => 'Abonnement au dossier', 'message' => $msg]);

        return $this->redirectToRoute('back_signalement_view', ['uuid' => $signalement->getUuid()]);
    }

    #[Route('/{uuid:signalement}/unsubscribe', name: 'back_signalement_unsubscribe', methods: ['GET', 'POST'])]
    public function unsubscribe(
        Signalement $signalement,
        UserSignalementSubscriptionManager $signalementSubscriptionManager,
        UserSignalementSubscriptionRepository $signalementSubscriptionRepository,
        AffectationRepository $affectationRepository,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted(SignalementVoter::SIGN_SUBSCRIBE, $signalement);
        $successMsg = 'Vous avez quitté le dossier, vous n\'apparaissez plus dans la liste des agents abonnés au dossier et vous ne recevrez plus les mises à jour du dossier.';
        $successMsgTitle = 'Dossier quitté';

        /** @var User $user */
        $user = $this->getUser();
        $partner = $user->getPartnerInTerritoryOrNull($signalement->getAddress()->getTerritory());

        if ($request->isMethod('POST')) {
            $requestData = $request->request->all();
        } else {
            $requestData = $request->query->all();
        }

        // If no partner in territory, no point in blocking unsubscription
        if ($partner) {
            $affectation = $affectationRepository->findOneBy(['partner' => $partner, 'signalement' => $signalement]);

            // If no affectation for user partner, no point in blocking unsubscription
            if ($affectation) {
                // If partner and affectation exist, check if user is alone in partner for this signalement to avoid unsubscription
                $subscriptionsInMyPartner = $signalementSubscriptionRepository->findForSignalementAndPartner($signalement, $partner);
                if (\count($subscriptionsInMyPartner) < 2 && !$user->isAloneInPartner($partner)) {
                    $agentSelection = RequestDataExtractor::getArray($requestData, 'agents_selection');
                    if ([] === $agentSelection) {
                        $this->addFlash('error', 'Vous êtes le seul agent de votre partenaire sur ce dossier. Si vous souhaitez quitter le dossier, vous devez d\'abord transférer le dossier à un autre agent de votre partenaire.');

                        return $this->redirectToRoute('back_signalement_view', ['uuid' => $signalement->getUuid()]);
                    }
                    $agentsSelection = (new AgentSelection())->setSignalement($signalement);
                    $agentsSelectionFormRoute = $this->generateUrl('back_signalement_unsubscribe', ['uuid' => $signalement->getUuid()]);
                    $form = $this->createForm(
                        AgentSelectionType::class,
                        $agentsSelection,
                        [
                            'action' => $agentsSelectionFormRoute,
                            'exclude_user' => $this->getUser(),
                            'label' => 'Sélectionnez le(s) agent(s) à qui transmettre le dossier',
                        ]
                    );
                    $form->handleRequest($request);

                    if (!$form->isSubmitted()) {
                        return $this->json(['code' => Response::HTTP_BAD_REQUEST]);
                    }
                    if (!$form->isValid()) {
                        $response = ['code' => Response::HTTP_BAD_REQUEST, 'errors' => FormHelper::getErrorsFromForm(form: $form, withPrefix: true)];

                        return $this->json($response, $response['code']);
                    }

                    $this->unsubscribeUser($user, $signalement, $entityManager, $signalementSubscriptionRepository);
                    foreach ($agentsSelection->getAgents() as $agent) {
                        $signalementSubscriptionManager->createOrGet($agent, $signalement, $user, $affectation);
                    }
                    $entityManager->flush();
                    $this->addFlash('success', ['title' => $successMsgTitle, 'message' => $successMsg]);

                    $url = $this->generateUrl('back_signalement_view', ['uuid' => $signalement->getUuid()], UrlGeneratorInterface::ABSOLUTE_URL);

                    return $this->json(['redirect' => true, 'url' => $url]);
                }

                if ($user->isAloneInPartner($partner)) {
                    $this->addFlash('error', 'Vous ne pouvez pas quitter un dossier étant seul agent de votre partenaire.');

                    return $this->redirectToRoute('back_signalement_view', ['uuid' => $signalement->getUuid()]);
                }
            }
        }

        $token = RequestDataExtractor::getString($requestData, '_token');
        if (!$this->isCsrfTokenValid('unsubscribe', $token)) {
            $this->addFlash('error', MessageHelper::ERROR_MESSAGE_CSRF);

            return $this->redirectToRoute('back_signalement_view', ['uuid' => $signalement->getUuid()]);
        }

        $this->unsubscribeUser($user, $signalement, $entityManager, $signalementSubscriptionRepository);
        $entityManager->flush();

        $this->addFlash('success', ['title' => $successMsgTitle, 'message' => $successMsg]);

        return $this->redirectToRoute('back_signalement_view', ['uuid' => $signalement->getUuid()]);
    }

    private function unsubscribeUser(User $user, Signalement $signalement, EntityManagerInterface $entityManager, UserSignalementSubscriptionRepository $repo): void
    {
        $subscription = $repo->findOneBy(['user' => $user, 'signalement' => $signalement]);
        if ($subscription) {
            $entityManager->remove($subscription);
        }
    }

    #[Route('/{uuid:signalement}/edit-procedure-engagee', name: 'back_signalement_edit_procedure_engagee', methods: 'POST')]
    #[IsGranted(SignalementVoter::SIGN_MANAGE_PROCEDURE_ENGAGEE, subject: 'signalement')]
    public function editProcedureEngagee(
        Request $request,
        Signalement $signalement,
        EntityManagerInterface $entityManager,
        ProcedureEngageeService $procedureEngageeService,
        TabOrientationService $tabOrientationService,
    ): Response {
        $procedureEngageeFormRoute = $this->generateUrl('back_signalement_edit_procedure_engagee', ['uuid' => $signalement->getUuid()]);
        $form = $this->createForm(ProcedureEngageeType::class, $signalement, options: ['action' => $procedureEngageeFormRoute]);

        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $response = ['code' => Response::HTTP_BAD_REQUEST, 'errors' => FormHelper::getErrorsFromForm(form: $form, withPrefix: true)];

            return $this->json($response, $response['code']);
        }

        $isEdition = false;
        $procedureEngageeService->updateProcedureEngageeForSignalement($signalement, $form, $isEdition);

        $entityManager->flush();
        $flashMessages = [['type' => 'success', 'title' => 'Procédures modifiées', 'message' => $isEdition ? 'Les procédures à engager ont bien été modifiées.' : 'Les procédures à engager ont bien été définies.']];
        $entityManager->refresh($signalement);
        $htmlTargetContents[] = [
            'target' => '#list-suivis',
            'content' => $this->renderView('back/signalement/view/suivis.html.twig', ['signalement' => $signalement]),
        ];
        $htmlTargetContents[] = [
            'target' => '#tabpanel-orientation-panel',
            'content' => $this->renderView('back/signalement/view/tabs/tab-orientation.html.twig', ['tabOrientationItems' => $tabOrientationService->getTabOrientationItems($signalement)]),
        ];
        $functions = [['name' => 'applyFilter']];

        return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages, 'closeModal' => true, 'htmlTargetContents' => $htmlTargetContents, 'functions' => $functions]);
    }

    #[Route('/{uuid:signalement}/delete-procedure-engagee', name: 'back_signalement_delete_procedure_engagee', methods: 'POST')]
    #[IsGranted(SignalementVoter::SIGN_MANAGE_PROCEDURE_ENGAGEE, subject: 'signalement')]
    public function deleteProcedureEngagee(
        Request $request,
        Signalement $signalement,
        EntityManagerInterface $entityManager,
        TabOrientationService $tabOrientationService,
    ): Response {
        $token = (string) $request->request->get('_token');
        if (!$this->isCsrfTokenValid('delete-procedure-engagee'.$signalement->getUuid(), $token)) {
            return $this->json(['stayOnPage' => true, 'flashMessages' => [['type' => 'alert', 'title' => 'Erreur', 'message' => MessageHelper::ERROR_MESSAGE_CSRF]]], 403);
        }

        if ($signalement->getSignalementProcedures(ProcedureCategory::PROCEDURE_ENGAGEE)->count()) {
            foreach ($signalement->getSignalementProcedures(ProcedureCategory::PROCEDURE_ENGAGEE) as $signalementProcedure) {
                $entityManager->remove($signalementProcedure);
            }

            /**
             * @var User
             */
            $user = $this->getUser();
            $partner = $user->getPartnerInTerritoryOrFirstOne($signalement->getAddress()->getTerritory());
            $this->suiviManager->createSuivi(
                signalement: $signalement,
                description: $this->renderView('suivi/back_signalement_delete_procedure_engagees.html.twig', ['user' => $user, 'partner' => $partner]),
                category: SuiviCategory::DELETE_PROCEDURE_ENGAGEE,
                partner: $partner,
                user: $user,
            );

            $entityManager->flush();
        }

        $flashMessages = [['type' => 'success', 'title' => 'Procédures supprimées', 'message' => 'Les procédures à engager ont bien été supprimées.']];
        $entityManager->refresh($signalement);
        $htmlTargetContents[] = [
            'target' => '#list-suivis',
            'content' => $this->renderView('back/signalement/view/suivis.html.twig', ['signalement' => $signalement]),
        ];
        $htmlTargetContents[] = [
            'target' => '#tabpanel-orientation-panel',
            'content' => $this->renderView('back/signalement/view/tabs/tab-orientation.html.twig', ['tabOrientationItems' => $tabOrientationService->getTabOrientationItems($signalement)]),
        ];
        $functions = [
            ['name' => 'applyFilter'],
            ['name' => 'clearProcedureEngageeForm'],
        ];

        return $this->json(['stayOnPage' => true, 'flashMessages' => $flashMessages, 'closeModal' => true, 'htmlTargetContents' => $htmlTargetContents, 'functions' => $functions]);
    }
}
