<?php

namespace App\Controller\Security;

use App\Entity\Signalement;
use App\Entity\User;
use App\Manager\UserManager;
use App\Repository\FileRepository;
use App\Repository\SignalementRepository;
use App\Security\User\SignalementBailleur;
use App\Security\Voter\SignalementFoVoter;
use App\Security\Voter\SignalementVoter;
use App\Service\Files\ImageVariantProvider;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class SecurityController extends AbstractController
{
    use TargetPathTrait;

    #[Route('/api/login', name: 'api_login', methods: ['POST'])]
    #[Security(name: null)]
    #[OA\Post(
        path: '/api/login',
        summary: 'Se connecter en utilisant l\'email et le mot de passe',
        security: null,
        requestBody: new OA\RequestBody(
            description: 'Identifiants pour se connecter',
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'api-01@signal-logement.fr'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', example: 'signallogement'),
                ]
            )
        ),
        tags: ['Authentication'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Connexion réussie',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'token', type: 'string', example: 'abcd1234'),
                        new OA\Property(property: 'expires_at', type: 'string', example: '2024-12-31T23:59:59Z'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(
                response: 401,
                description: 'Identifiants invalides',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'error', type: 'string', example: 'Identifiants invalides.'),
                        new OA\Property(property: 'message', type: 'string', example: 'Les identifiants sont invalides.'),
                        new OA\Property(property: 'status', type: 'int', example: 401),
                    ],
                    type: 'object'
                )
            ),
        ]
    )]
    public function loginApi(
        #[CurrentUser] ?User $user = null,
    ): JsonResponse {
        if (!$user) {
            return $this->json([
                'error' => 'Identifiants invalides.',
                'message' => 'Les identifiants sont invalides.',
                'status' => Response::HTTP_UNAUTHORIZED,
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $this->json(['success']);
    }

    #[Route(
        '/connexion',
        name: 'app_login',
    )]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        $title = 'Connexion';
        if ($this->getUser()) {
            return $this->redirectToRoute('back_dashboard');
        }
        // get the login error if there is one
        $error = $authenticationUtils->getLastAuthenticationError();
        // last username entered by the user
        $lastUsername = $authenticationUtils->getLastUsername();

        return $this->render('security/login.html.twig', ['title' => $title, 'last_username' => $lastUsername, 'error' => $error]);
    }

    #[Route('/authentification/{code}', name: 'app_login_fo')]
    public function loginFO(
        string $code,
        AuthenticationUtils $authenticationUtils,
        SignalementRepository $signalementRepository,
        UserManager $userManager,
        Request $request,
    ): Response {
        $signalement = $signalementRepository->findOneByCodeForPublic($code);
        if (!$signalement) {
            $this->addFlash('error', ['title' => 'Accès refusé', 'message' => 'Le lien utilisé est invalide, vérifiez votre saisie.']);

            return $this->render('front/flash-messages.html.twig');
        }
        if ($this->getUser()) {
            return $this->redirectToRoute('front_suivi_signalement', ['code' => $code]);
        }
        if (!$signalement->getSignalementUsager()?->getOccupant()) {
            $userManager->createUsagerFromSignalement($signalement, UserManager::OCCUPANT);
        }
        // get the login error if there is one
        $error = $authenticationUtils->getLastAuthenticationError();
        $targetPath = $this->getTargetPath($request->getSession(), 'code_suivi');
        $title = 'Suivre mon signalement';
        if ($targetPath && str_contains($targetPath, '/show-export-pdf-usager/')) {
            $title = 'Accéder à mon export pdf';
        }

        return $this->render('security/login_suivi_signalement.html.twig', [
            'signalement' => $signalement,
            'error' => $error,
            'title' => $title,
        ]);
    }

    #[Route('/connexion-bailleur', name: 'app_login_bailleur')]
    public function loginBailleur(
        AuthenticationUtils $authenticationUtils,
    ): Response {
        $user = $this->getUser();
        if ($user && $user instanceof SignalementBailleur) {
            return $this->redirectToRoute('front_dossier_bailleur');
        }
        $error = $authenticationUtils->getLastAuthenticationError();

        return $this->render('security/login_bailleur.html.twig', [
            'error' => $error,
        ]);
    }

    /**
     * Use only for exporting pdf signalement and using in old description suivi
     * Use @see FileController::showFile() instead.
     */
    #[Route('/_up/{filename}/{uuid:signalement?}', name: 'show_uploaded_file')]
    public function showUploadedFile(
        LoggerInterface $logger,
        ImageVariantProvider $imageVariantProvider,
        FileRepository $fileRepository,
        string $filename,
        ?Signalement $signalement = null,
    ): Response {
        if (!$signalement) {
            throw $this->createAccessDeniedException();
        }
        $request = Request::createFromGlobals();
        $isFileOfSignalement = null !== $fileRepository->findOneBy(['filename' => $filename, 'signalement' => $signalement]);

        // Usager : liens des anciens suivis, token lié au signalement généré à l'affichage
        $canViewWithToken = $isFileOfSignalement
            && $this->isCsrfTokenValid('suivi_signalement_ext_file_view_'.$signalement->getUuid(), $request->query->get('t'));

        // Partenaire : liens des anciens suivis et export PDF (sans entité File, uuid dans le nom)
        // TODO : Penser à simplifier quand le #6789 sera fait "Stocker dans la table file"
        $canViewAsPartner = ($isFileOfSignalement || str_contains($filename, $signalement->getUuid()))
            && $this->isGranted(SignalementVoter::SIGN_VIEW, $signalement);

        if (!$canViewWithToken && !$canViewAsPartner) {
            throw $this->createAccessDeniedException();
        }
        try {
            $variant = $request->query->get('variant');
            $file = $imageVariantProvider->getFileVariant($filename, $variant);

            return new BinaryFileResponse($file);
        } catch (\Throwable $exception) {
            $logger->error($exception->getMessage());
        }

        return new BinaryFileResponse(
            new File($this->getParameter('images_dir').'image-404.png'),
        );
    }

    /**
     * Use only for exporting pdf usager.
     */
    #[Route('/show-export-pdf-usager/{filename}/{code}', name: 'show_export_pdf_usager')]
    public function showExportPdfUsager(
        LoggerInterface $logger,
        ImageVariantProvider $imageVariantProvider,
        string $filename,
        string $code,
        SignalementRepository $signalementRepository,
    ): Response {
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneByCodeForPublic($code);
        $this->denyAccessUnlessGranted(SignalementFoVoter::SIGN_USAGER_VIEW, $signalement);
        if (str_contains($filename, '-signalement-') || !str_contains($filename, $signalement->getUuid())) {
            throw $this->createAccessDeniedException();
        }

        try {
            $file = $imageVariantProvider->getFileVariant($filename);

            return new BinaryFileResponse($file);
        } catch (\Throwable $exception) {
            $logger->error($exception->getMessage());
        }

        return new BinaryFileResponse(
            new File($this->getParameter('images_dir').'image-404.png'),
        );
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }

    #[Route('/logout-suivi', name: 'app_logout_signalement_user')]
    public function logoutSignalementUser(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }

    #[Route('/logout-suivi-success', name: 'app_logout_signalement_user_success')]
    public function logoutSignalementUserSuccess(): Response
    {
        return $this->redirectToRoute('home');
    }

    #[Route('/logout-bailleur', name: 'app_logout_signalement_bailleur')]
    public function logoutSignalementBailleur(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
