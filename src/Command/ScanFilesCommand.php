<?php

namespace App\Command;

use App\Repository\FileRepository;
use App\Service\Security\FileScanner;
use App\Service\UploadHandlerService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:scan-files',
    description: 'Scan files',
)]
class ScanFilesCommand extends Command
{
    public function __construct(
        private readonly FileRepository $fileRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly FileScanner $fileScanner,
        private readonly UploadHandlerService $uploadHandlerService,
        #[Autowire(env: 'CLAMAV_SCAN_ENABLE')]
        private readonly bool $clamavScanEnable,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->clamavScanEnable) {
            $io->error('ClamAV scan is disabled');

            return Command::FAILURE;
        }

        $files = $this->fileRepository->findBy(['scannedAt' => null], ['createdAt' => 'DESC'], 500);
        $i = 0;
        $skipped = 0;
        $total = \count($files);
        $infectedFiles = [];
        foreach ($files as $file) {
            ++$i;
            $filePath = $this->uploadHandlerService->getTmpFilepath($file->getFilename());
            if (!$filePath) {
                ++$skipped;
                continue;
            }
            if (!$this->fileScanner->isClean($filePath, false)) {
                $infectedFiles[] = [$file->getId(), $file->getFilename()];
                continue;
            }
            $file->setScannedAt(new \DateTimeImmutable());
            $io->info('File "'.$i.'/'.$total.'" : '.$file->getFilename().' has been scanned with success');
            $this->entityManager->flush();
        }

        if (!empty($infectedFiles)) {
            $io->error('Infected files detected.');
            $io->table(['ID', 'Filename'], $infectedFiles);
        }

        $io->table(
            ['Total', 'Infected', 'Skipped'],
            [[$total, \count($infectedFiles), $skipped]]
        );

        return Command::SUCCESS;
    }
}
