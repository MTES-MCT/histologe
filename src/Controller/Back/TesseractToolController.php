<?php

namespace App\Controller\Back;

use App\Form\TesseractType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bo/tools/document-extractor')]
#[IsGranted('ROLE_ADMIN')]
class TesseractToolController extends AbstractController
{
    private const int PDF_TEXT_MIN_LENGTH = 100;

    #[Route('/', name: 'back_tools_document_extractor', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
    ): Response {
        $form = $this->createForm(TesseractType::class);
        $form->handleRequest($request);
        $text = null;

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $file */
            $file = $form->get('file')->getData();
            $outputType = $form->get('outputType')->getData();
            try {
                $text = $this->extractText($file, $outputType);
            } catch (ProcessFailedException $e) {
                $this->addFlash('error', 'Erreur lors de l\'analyse : '.$e->getProcess()->getErrorOutput());
            }
        }

        return $this->render('back/tools/document-extractor.html.twig', [
            'form' => $form,
            'text' => $text,
        ]);
    }

    private function extractText(UploadedFile $file, string $outputType): string
    {
        // pour les images on passe toujours par l'OCR de tesseract
        if ('application/pdf' !== $file->getMimeType()) {
            return trim($this->run(['tesseract', $file->getPathname(), 'stdout', '-l', 'fra', $outputType]));
        }

        $pdfPath = $file->getPathname();
        // pour les PDF (en sortie texte brut) on essaie d'abord d'extraire le texte directement (pdftotext)
        if ('txt' === $outputType) {
            $pdfText = trim($this->run(['pdftotext', $pdfPath, '-']));
            $meaningfulLength = mb_strlen(preg_replace('/\s+/', '', $pdfText) ?? '');
            // on considére que le PDF est au format texte si le texte contient plus de 100 caractères significatifs
            if ($meaningfulLength >= self::PDF_TEXT_MIN_LENGTH) {
                return $pdfText;
            }
        }

        // sinon on bascule sur la transformation des page du PDF en image (pdftoppm) pour pouvoir leur appliquer le traitement OCR de tesseract
        $filesystem = new Filesystem();
        $tmpDir = $filesystem->tempnam(sys_get_temp_dir(), 'ocr_');
        $filesystem->remove($tmpDir);
        $filesystem->mkdir($tmpDir);

        try {
            $this->run(['pdftoppm', '-r', '300', '-png', $pdfPath, $tmpDir.'/page']);
            $images = glob($tmpDir.'/page*.png') ?: [];
            sort($images);

            $text = '';
            foreach ($images as $image) {
                $text .= $this->run(['tesseract', $image, 'stdout', '-l', 'fra', $outputType])."\n";
            }

            return trim($text);
        } finally {
            $filesystem->remove($tmpDir);
        }
    }

    /**
     * @param array<int, string> $command
     */
    private function run(array $command): string
    {
        $process = new Process($command);
        $process->mustRun();

        return $process->getOutput();
    }
}
