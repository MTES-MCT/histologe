<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Enum\DocumentType;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\SuiviDelayedType;
use App\Entity\File;
use App\Entity\Signalement;
use App\Repository\FileRepository;
use App\Repository\SignalementRepository;
use App\Repository\SuiviDelayedRepository;
use App\Security\User\SignalementUser;
use App\Service\MessageHelper;
use App\Service\Signalement\SignalementFileProcessor;
use App\Service\UploadHandlerService;
use App\Tests\SessionHelper;
use App\Tests\UserHelper;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;

class SignalementFileControllerTest extends WebTestCase
{
    use SessionHelper;
    use UserHelper;
    private ?KernelBrowser $client = null;
    private ?Signalement $signalement = null;
    private ?SignalementUser $signalementUser = null;
    private RouterInterface $router;
    private SignalementRepository $signalementRepository;
    private SuiviDelayedRepository $suiviDelayedRepository;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->signalementRepository = static::getContainer()->get(SignalementRepository::class);
        $this->suiviDelayedRepository = static::getContainer()->get(SuiviDelayedRepository::class);
        $this->signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2022-000000000001']);
        $this->signalementUser = $this->getSignalementUser($this->signalement);
        $this->router = static::getContainer()->get(RouterInterface::class);
    }

    public function testAddSuccessFileSignalement(): void
    {
        $imageFile = new UploadedFile(
            __DIR__.'/../../files/sample.jpg',
            'sample.jpg',
            'image/jpeg',
            null,
            true
        );

        $documentFile = new UploadedFile(
            __DIR__.'/../../files/sample.pdf',
            'sample.pdf',
            'application/pdf',
            null,
            true
        );

        $this->client->loginUser($this->signalementUser, 'code_suivi');

        /** @var Stub&SignalementFileProcessor $signalementFileProcessor */
        $signalementFileProcessor = $this->createStub(SignalementFileProcessor::class);
        $signalementFileProcessor
            ->method('process')
            ->willReturn([
                [
                    'file' => 'sample1234.jpg',
                    'title' => 'sample.jpg',
                    'date' => new \DateTimeImmutable(),
                    'type' => 'photo',
                    'documentType' => DocumentType::AUTRE, ],
                [
                    'file' => 'sample1234.pdf',
                    'title' => 'sample.pdf',
                    'date' => new \DateTimeImmutable(),
                    'type' => 'document',
                    'documentType' => DocumentType::AUTRE, ],
            ]);
        $signalementFileProcessor
            ->method('isValid')
            ->willReturn(true);

        static::getContainer()->set(SignalementFileProcessor::class, $signalementFileProcessor);

        $route = $this->router->generate('signalement_add_file', ['code' => $this->signalement->getCodeSuivi()]);
        $this->client->request('POST', $route,
            [
                '_token' => $this->generateCsrfToken($this->client, 'signalement_add_file_'.$this->signalement->getId()),
            ],
            [
                'signalement-add-file' => [
                    'photos' => [$imageFile],
                    'documents' => [$documentFile],
                ],
            ],
            [
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testAddFileOnSignalementClosedLessThan30DaysAgo(): void
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->signalement
            ->setStatut(SignalementStatus::CLOSED)
            ->setClosedAt(new \DateTimeImmutable('-10 days'));
        $entityManager->flush();

        $this->client->loginUser($this->signalementUser, 'code_suivi');

        /** @var Stub&SignalementFileProcessor $signalementFileProcessor */
        $signalementFileProcessor = $this->createStub(SignalementFileProcessor::class);
        $signalementFileProcessor
            ->method('process')
            ->willReturn([
                [
                    'file' => 'sample1234.jpg',
                    'title' => 'sample.jpg',
                    'date' => new \DateTimeImmutable(),
                    'type' => 'photo',
                    'documentType' => DocumentType::AUTRE, ],
            ]);
        $signalementFileProcessor
            ->method('isValid')
            ->willReturn(true);

        static::getContainer()->set(SignalementFileProcessor::class, $signalementFileProcessor);

        $imageFile = new UploadedFile(
            __DIR__.'/../../files/sample.jpg',
            'sample.jpg',
            'image/jpeg',
            null,
            true
        );

        $route = $this->router->generate('signalement_add_file', ['code' => $this->signalement->getCodeSuivi()]);
        $this->client->request('POST', $route,
            [
                '_token' => $this->generateCsrfToken($this->client, 'signalement_add_file_'.$this->signalement->getId()),
            ],
            [
                'signalement-add-file' => [
                    'photos' => [$imageFile],
                ],
            ],
            [
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public static function provideFileRoutes(): \Generator
    {
        yield 'add' => ['signalement_add_file', 'POST'];
        yield 'edit' => ['signalement_edit_file', 'POST'];
        yield 'delete-tmp' => ['signalement_delete_tmpfile', 'DELETE'];
    }

    #[DataProvider('provideFileRoutes')]
    public function testAccessDeniedOnOtherSignalement(string $routeName, string $method): void
    {
        /** @var Signalement $otherSignalement */
        $otherSignalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000027']);
        /** @var File $file */
        $file = $otherSignalement->getFiles()->first();

        $this->client->loginUser($this->signalementUser, 'code_suivi');

        $route = $this->router->generate($routeName, [
            'code' => $otherSignalement->getCodeSuivi(),
            'file_id' => $file->getId(),
        ]);
        $this->client->request($method, $route,
            [
                '_token' => $this->generateCsrfToken($this->client, $routeName.'_'.$otherSignalement->getId()),
                'file_id' => $file->getId(),
                'documentType' => DocumentType::AUTRE->value,
            ],
            [],
            [
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[DataProvider('provideFileRoutes')]
    public function testAccessDeniedOnUnknownCode(string $routeName, string $method): void
    {
        $this->client->loginUser($this->signalementUser, 'code_suivi');

        $route = $this->router->generate($routeName, ['code' => 'code-inconnu', 'file_id' => 1]);
        $this->client->request($method, $route,
            [
                'file_id' => 1,
            ],
            [],
            [
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public static function provideInvalidCsrfToken(): \Generator
    {
        foreach (['signalement_add_file' => 'POST', 'signalement_edit_file' => 'POST', 'signalement_delete_tmpfile' => 'DELETE'] as $routeName => $method) {
            yield $routeName.' sans token' => [$routeName, $method, null];
            yield $routeName.' token invalide' => [$routeName, $method, 'invalid-token'];
            yield $routeName.' token d\'un autre intitulé' => [$routeName, $method, 'signalement_delete_file'];
        }
    }

    #[DataProvider('provideInvalidCsrfToken')]
    public function testInvalidCsrfToken(string $routeName, string $method, ?string $token): void
    {
        $file = $this->createTempFile();
        $fileId = $file->getId();

        $this->client->loginUser($this->signalementUser, 'code_suivi');

        $parameters = [
            'file_id' => $fileId,
            'documentType' => DocumentType::AUTRE->value,
        ];
        if ('signalement_delete_file' === $token) {
            $parameters['_token'] = $this->generateCsrfToken($this->client, 'signalement_delete_file_'.$this->signalement->getId());
        } elseif (null !== $token) {
            $parameters['_token'] = $token;
        }

        $route = $this->router->generate($routeName, [
            'code' => $this->signalement->getCodeSuivi(),
            'file_id' => $fileId,
        ]);
        $this->client->request($method, $route, $parameters, [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(MessageHelper::ERROR_MESSAGE_CSRF, $response['response']);

        /** @var FileRepository $fileRepository */
        $fileRepository = static::getContainer()->get(FileRepository::class);
        $this->assertNotNull($fileRepository->find($fileId));
    }

    public function testDeleteTmpFileWithValidCsrfToken(): void
    {
        $file = $this->createTempFile();
        $fileId = $file->getId();

        $uploadHandlerService = $this->createStub(UploadHandlerService::class);
        $uploadHandlerService
            ->method('deleteFile')
            ->willReturn(true);
        static::getContainer()->set(UploadHandlerService::class, $uploadHandlerService);

        $this->client->loginUser($this->signalementUser, 'code_suivi');

        $route = $this->router->generate('signalement_delete_tmpfile', [
            'code' => $this->signalement->getCodeSuivi(),
            'file_id' => $fileId,
        ]);
        $this->client->request('DELETE', $route, [
            '_token' => $this->generateCsrfToken($this->client, 'signalement_delete_tmpfile_'.$this->signalement->getId()),
        ], [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertTrue($response['success']);

        /** @var FileRepository $fileRepository */
        $fileRepository = static::getContainer()->get(FileRepository::class);
        $this->assertNull($fileRepository->find($fileId));
    }

    private function createTempFile(): File
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        /** @var File $file */
        $file = $this->signalement->getFiles()->first();
        $file->setIsTemp(true);
        $entityManager->flush();

        return $file;
    }

    public function testDeleteFileAccessDeniedSignalement(): void
    {
        $this->client->catchExceptions(false);
        $route = $this->router->generate('signalement_delete_file', ['code' => $this->signalement->getCodeSuivi()]);
        /** @var File $file */
        $file = $this->signalement->getFiles()->first();
        try {
            $this->client->request('POST', $route, [
                '_token' => $this->generateCsrfToken($this->client, 'signalement_delete_file_'.$this->signalement->getId()),
                'file_id' => $file->getId(),
            ]);

            $this->fail('L\'exception AccessDeniedException n\'a pas été levée.');
        } catch (\Exception $e) {
            $this->assertTrue(true);
        }
    }

    public function testDeleteFileSuccessSignalement(): void
    {
        /** @var Signalement $signalement */
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000027']);

        $route = $this->router->generate('signalement_delete_file', ['code' => $signalement->getCodeSuivi()]);
        /** @var File $file */
        $file = $signalement->getFiles()->last();

        $uploadHandlerServiceMock = $this->createStub(UploadHandlerService::class);
        $uploadHandlerServiceMock
            ->method('deleteFile')
            ->willReturn(true);

        static::getContainer()->set(UploadHandlerService::class, $uploadHandlerServiceMock);

        $signalementUser = $this->getSignalementUser($signalement);
        $this->client->loginUser($signalementUser, 'code_suivi');

        $this->client->request('POST', $route, [
            '_token' => $this->generateCsrfToken($this->client, 'signalement_delete_file_'.$signalement->getId()),
            'file_id' => $file->getId(),
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND);
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000027']);

        $suiviDelayed = $this->suiviDelayedRepository->findOneBy(['signalement' => $signalement, 'suiviDelayedType' => SuiviDelayedType::FO_FILE_DELETED]);
        $this->assertNotNull($suiviDelayed);
        $this->assertNull($suiviDelayed->getChanges());
        $this->assertEquals($signalementUser->getUser()->getId(), $suiviDelayed->getUser()->getId());

        $redirectUrl = $this->client->getResponse()->headers->get('Location');
        $this->client->request('GET', $redirectUrl);
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testGeneratePdfSignalement(): void
    {
        /** @var Signalement $signalement */
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2024-000000000012']);

        $route = $this->router->generate('signalement_gen_pdf', ['code' => $signalement->getCodeSuivi()]);

        $signalementUser = $this->getSignalementUser($signalement);
        $this->client->loginUser($signalementUser, 'code_suivi');

        $this->client->request(
            'GET',
            $route,
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND);

        $redirectUrl = $this->client->getResponse()->headers->get('Location');
        /** @var Crawler $crawler */
        $crawler = $this->client->request('GET', $redirectUrl);
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $msg = 'Le dossier au format PDF a bien été envoyé par e-mail à l\'adresse suivante : nelson.monfort@yopmail.com. L\'envoi peut prendre plusieurs minutes. N\'oubliez pas de consulter vos courriers indésirables (spam) !';
        $this->assertStringContainsString($msg, $crawler->filter('.fr-notice .fr-notice__desc')->text());
    }
}
