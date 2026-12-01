<?php

namespace App\Controller;

use App\Entity\Enum\DocumentType;
use App\Entity\Enum\SuiviDelayedType;
use App\Entity\Signalement;
use App\Factory\SuiviDelayedFactory;
use App\Messenger\Message\PdfExportMessage;
use App\Repository\FileRepository;
use App\Repository\SignalementRepository;
use App\Security\User\SignalementUser;
use App\Security\Voter\FileVoter;
use App\Security\Voter\SignalementFoVoter;
use App\Service\MessageHelper;
use App\Service\RequestDataExtractor;
use App\Service\Signalement\SignalementDesordresProcessor;
use App\Service\Signalement\SignalementFileProcessor;
use App\Service\UploadHandlerService;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/signalement')]
class SignalementFileController extends AbstractController
{
    public function __construct(
        #[Autowire(env: 'S3_ENABLE')]
        private readonly bool $s3Enable,
    ) {
    }

    #[Route('/{code}/file/add', name: 'signalement_add_file')]
    public function addFileSignalement(
        string $code,
        Request $request,
        EntityManagerInterface $entityManager,
        SignalementFileProcessor $signalementFileProcessor,
        SignalementRepository $signalementRepository,
    ): JsonResponse {
        if (!$this->s3Enable) {
            return $this->json(
                ['response' => 'L\'envoi des documents et photos est temporairement désactivé pour maintenance.'],
                Response::HTTP_BAD_REQUEST
            );
        }

        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneByCodeForPublic($code);
        if (null === $signalement) {
            return $this->json(['response' => 'Signalement introuvable'], Response::HTTP_NOT_FOUND);
        }
        if (!$this->isGranted(SignalementFoVoter::SIGN_USAGER_EDIT, $signalement) && !$this->isGranted(SignalementFoVoter::SIGN_USAGER_ADD_SUIVI, $signalement)) {
            throw $this->createAccessDeniedException();
        }
        if (!$request->isXmlHttpRequest()) {
            return $this->json(['response' => 'Requête incorrecte'], Response::HTTP_BAD_REQUEST);
        }
        /** @var SignalementUser $signalementUser */
        $signalementUser = $this->getUser();
        if (!$this->isCsrfTokenValid('signalement_add_file_'.$signalement->getId(), (string) $request->request->get('_token')) || !$files = $request->files->get('signalement-add-file')) {
            return $this->json(['response' => MessageHelper::ERROR_MESSAGE_CSRF], Response::HTTP_BAD_REQUEST);
        }
        $fileList = $signalementFileProcessor->process($files);
        if (!$signalementFileProcessor->isValid()) {
            return $this->json(['response' => $signalementFileProcessor->getErrorMessages()], Response::HTTP_BAD_REQUEST);
        }
        $signalementFileProcessor->addFilesToSignalement(fileList: $fileList, signalement: $signalement, user: $signalementUser->getUser(), isTemp : true);
        $entityManager->persist($signalement);
        $entityManager->flush();

        return $this->json(['response' => $signalementFileProcessor->getLastFile()->getId()]);
    }

    #[Route('/{code}/file/edit', name: 'signalement_edit_file')]
    public function editFileSignalement(
        string $code,
        Request $request,
        FileRepository $fileRepository,
        EntityManagerInterface $entityManager,
        SignalementRepository $signalementRepository,
        SignalementDesordresProcessor $signalementDesordresProcessor,
    ): JsonResponse {
        if (!$this->s3Enable) {
            return $this->json(
                ['response' => 'L\'accès aux documents et photos est temporairement désactivé pour maintenance.'],
                Response::HTTP_BAD_REQUEST
            );
        }
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneByCodeForPublic($code);
        if (null === $signalement) {
            return $this->json(['response' => 'Signalement introuvable'], Response::HTTP_NOT_FOUND);
        }
        if (!$this->isGranted(SignalementFoVoter::SIGN_USAGER_EDIT, $signalement) && !$this->isGranted(SignalementFoVoter::SIGN_USAGER_ADD_SUIVI, $signalement)) {
            throw $this->createAccessDeniedException();
        }
        if (!$request->isXmlHttpRequest()) {
            return $this->json(['response' => 'Requête incorrecte'], Response::HTTP_BAD_REQUEST);
        }
        if (!$this->isCsrfTokenValid('signalement_edit_file_'.$signalement->getId(), (string) $request->request->get('_token'))) {
            return $this->json(['response' => MessageHelper::ERROR_MESSAGE_CSRF], Response::HTTP_BAD_REQUEST);
        }
        $file = $fileRepository->findOneBy(['id' => $request->request->get('file_id'), 'signalement' => $signalement, 'isTemp' => true]);
        if (null === $file) {
            return $this->json(['response' => 'Document introuvable'], Response::HTTP_BAD_REQUEST);
        }
        $infoDesordres = $signalementDesordresProcessor->process($signalement);

        $requestData = $request->request->all();
        $documentTypeData = (string) RequestDataExtractor::getString($requestData, 'documentType');
        $documentType = DocumentType::tryFrom($documentTypeData);
        if ($documentTypeData && isset($infoDesordres['criteres'][$documentTypeData])) {
            $file->setDocumentType(DocumentType::PHOTO_SITUATION);
            $file->setDesordreSlug($documentTypeData);
        } elseif (null === $documentType || !isset(DocumentType::getOrderedSituationList()[$documentType->name])) {
            return $this->json(['response' => 'Type de document invalide'], Response::HTTP_BAD_REQUEST);
        } else {
            $file->setDocumentType($documentType);
            $file->setDesordreSlug(null);
        }
        $entityManager->persist($file);
        $entityManager->flush();

        return $this->json(['response' => 'success']);
    }

    #[Route('/{code}/file/delete-tmp', name: 'signalement_delete_tmpfile', methods: ['DELETE'])]
    public function deleteTmpFile(
        string $code,
        Request $request,
        EntityManagerInterface $entityManager,
        UploadHandlerService $uploadHandlerService,
        FileRepository $fileRepository,
        SignalementRepository $signalementRepository,
    ): JsonResponse {
        if (!$this->s3Enable) {
            return $this->json(
                ['response' => 'La suppression des documents et photos est temporairement désactivée pour maintenance.'],
                Response::HTTP_BAD_REQUEST
            );
        }
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneByCodeForPublic($code);
        if (null === $signalement) {
            return $this->json(['response' => 'Signalement introuvable'], Response::HTTP_NOT_FOUND);
        }
        if (!$this->isGranted(SignalementFoVoter::SIGN_USAGER_EDIT, $signalement) && !$this->isGranted(SignalementFoVoter::SIGN_USAGER_ADD_SUIVI, $signalement)) {
            throw $this->createAccessDeniedException();
        }

        $file = $fileRepository->findOneBy(['id' => $request->query->get('file_id'), 'signalement' => $signalement, 'isTemp' => true]);
        if (!$this->isCsrfTokenValid('signalement_delete_tmpfile_'.$signalement->getId(), (string) $request->request->get('_token'))) {
            return $this->json(['response' => MessageHelper::ERROR_MESSAGE_CSRF], Response::HTTP_BAD_REQUEST);
        }
        if (!$file) {
            return $this->json(['success' => false], Response::HTTP_BAD_REQUEST);
        }
        if (!$uploadHandlerService->deleteFile($file)) {
            return $this->json(['success' => false], Response::HTTP_BAD_REQUEST);
        }
        $entityManager->remove($file);
        $entityManager->flush();

        return $this->json(['success' => true, 'fileId' => $request->query->get('file_id')]);
    }

    /**
     * @throws FilesystemException
     */
    #[Route('/{code}/file/delete', name: 'signalement_delete_file')]
    public function deleteFileSignalement(
        string $code,
        Request $request,
        FileRepository $fileRepository,
        UploadHandlerService $uploadHandlerService,
        SuiviDelayedFactory $suiviDelayedFactory,
        SignalementRepository $signalementRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->s3Enable) {
            return $this->json(
                ['response' => 'La suppression des documents et photos est temporairement désactivée pour maintenance.'],
                Response::HTTP_BAD_REQUEST
            );
        }
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneByCodeForPublic($code);
        if (null === $signalement) {
            return $this->json(['response' => 'Signalement introuvable'], Response::HTTP_NOT_FOUND);
        }
        $this->denyAccessUnlessGranted(SignalementFoVoter::SIGN_USAGER_EDIT, $signalement);
        /** @var SignalementUser $signalementUser */
        $signalementUser = $this->getUser();

        $fileId = $request->request->get('file_id');
        $file = $fileRepository->findOneBy(['id' => $fileId, 'signalement' => $signalement]);
        $this->denyAccessUnlessGranted(FileVoter::FILE_FRONT_DELETE, $file);

        if (null === $file) {
            $this->addFlash('error', 'Ce fichier n\'existe plus');
        } elseif ($this->isCsrfTokenValid('signalement_delete_file_'.$signalement->getId(), (string) $request->request->get('_token'))) {
            if ($uploadHandlerService->deleteFile($file)) {
                $suiviDelayed = $suiviDelayedFactory->createSuiviDelayed(
                    user: $signalementUser->getUser(),
                    signalement: $signalement,
                    type: SuiviDelayedType::FO_FILE_DELETED,
                );
                $entityManager->persist($suiviDelayed);
                $entityManager->flush();
                $title = $file->isTypeDocument() ? 'Document supprimé' : 'Photo supprimée';
                $message = $file->isTypeDocument() ? 'Le document a bien été supprimé.' : 'La photo a bien été supprimée.';
                $this->addFlash('success', ['title' => $title, 'message' => $message]);
            } else {
                $this->addFlash('error', ['title' => 'Erreur de suppression', 'message' => 'Le fichier n\'a pas été supprimé.']);
            }
        } else {
            $this->addFlash('error', MessageHelper::ERROR_MESSAGE_CSRF);
        }

        return $this->redirectToRoute('front_suivi_signalement_documents', ['code' => $signalement->getCodeSuivi()]);
    }

    #[Route('/{code}/file/export-pdf-usager', name: 'signalement_gen_pdf')]
    public function generatePdfSignalement(
        string $code,
        MessageBusInterface $messageBus,
        SignalementRepository $signalementRepository,
    ): Response {
        if (!$this->s3Enable) {
            return $this->json(
                ['response' => 'L\'accès aux documents et photos est temporairement désactivé pour maintenance.'],
                Response::HTTP_BAD_REQUEST
            );
        }
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneByCodeForPublic($code);
        if (null === $signalement) {
            return $this->json(['response' => 'Signalement introuvable'], Response::HTTP_NOT_FOUND);
        }
        $this->denyAccessUnlessGranted(SignalementFoVoter::SIGN_USAGER_VIEW, $signalement);
        /** @var SignalementUser $signalementUser */
        $signalementUser = $this->getUser();
        if (null === $signalementUser->getEmail()) {
            $this->addFlash('error', ['title' => 'Problème d\'adresse e-mail', 'message' => 'Il n\'y a pas d\'adresse e-mail à laquelle vous envoyer le signalement au format PDF.']);
        } else {
            $usagerEmail = $signalementUser->getEmail();
            /** @var int $signalementId */
            $signalementId = $signalement->getId();

            $message = (new PdfExportMessage())
                ->setSignalementId($signalementId)
                ->setUserEmail($usagerEmail)
                ->setIsForUsager(true);

            $messageBus->dispatch($message);

            $this->addFlash(
                'success',
                ['title' => 'Dossier envoyé', 'message' => \sprintf(
                    'Le dossier au format PDF a bien été envoyé par e-mail à l\'adresse suivante : %s. L\'envoi peut prendre plusieurs minutes. N\'oubliez pas de consulter vos courriers indésirables (spam) !',
                    $usagerEmail
                )]
            );
        }

        return $this->redirectToRoute('front_suivi_signalement', ['code' => $signalement->getCodeSuivi()]);
    }
}
