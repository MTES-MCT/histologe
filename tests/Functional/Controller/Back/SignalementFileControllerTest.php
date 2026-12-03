<?php

namespace App\Tests\Functional\Controller\Back;

use App\Entity\File;
use App\Entity\Signalement;
use App\Entity\User;
use App\Repository\FileRepository;
use App\Repository\SignalementRepository;
use App\Repository\UserRepository;
use App\Service\MessageHelper;
use App\Service\Signalement\SignalementFileProcessor;
use App\Service\UploadHandlerService;
use App\Tests\SessionHelper;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\Routing\RouterInterface;

class SignalementFileControllerTest extends WebTestCase
{
    use SessionHelper;
    private ?KernelBrowser $client = null;
    private UserRepository $userRepository;
    private SignalementRepository $signalementRepository;
    private RouterInterface $router;
    private ?User $user = null;
    private ?Signalement $signalement = null;
    private Stub&SignalementFileProcessor $signalementFileProcessor;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->router = static::getContainer()->get(RouterInterface::class);
        $this->userRepository = static::getContainer()->get(UserRepository::class);
        $this->signalementRepository = static::getContainer()->get(SignalementRepository::class);
        $this->signalementFileProcessor = $this->createStub(SignalementFileProcessor::class);

        $this->user = $this->userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $this->client->loginUser($this->user);
        $this->signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2022-000000000001']);
    }

    public function testAddSuccessFileSignalement(): void
    {
        $imageFile = new UploadedFile(
            __DIR__.'/../../../files/sample.jpg',
            'sample.jpg',
            'image/jpeg',
            null,
            true
        );

        $documentFile = new UploadedFile(
            __DIR__.'/../../../files/sample.pdf',
            'sample.pdf',
            'application/pdf',
            null,
            true
        );

        $this->client->loginUser($this->user);

        $this->signalementFileProcessor->method('isValid')->willReturn(true);
        static::getContainer()->set(SignalementFileProcessor::class, $this->signalementFileProcessor);

        $route = $this->router->generate('back_signalement_add_file', ['uuid' => $this->signalement->getUuid()]);
        $this->client->request('POST', $route,
            ['_token' => $this->generateCsrfToken($this->client, 'signalement_add_file_'.$this->signalement->getId())],
            ['signalement-add-file' => [$imageFile, $documentFile]]
        );

        $this->assertResponseIsSuccessful();
    }

    public function testGeneratePdfSignalement(): void
    {
        $this->client->loginUser($this->user);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        $signalement = $signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2022-000000000001']);

        $route = $this->router->generate('back_signalement_gen_pdf', ['uuid' => $signalement->getUuid()]);
        $this->client->request('GET', $route);

        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('stayOnPage', $response);
        $this->assertArrayHasKey('flashMessages', $response);
        $this->assertTrue($response['stayOnPage']);
        $msgFlash = 'L\'export PDF a bien été envoyé par e-mail à l\'adresse suivante : admin-01@signal-logement.fr. N\'oubliez pas de consulter vos courriers indésirables (spam) !';
        $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);
    }

    public function testAddFileSignalementNotDeny(): void
    {
        $user = $this->userRepository->findOneBy(['email' => 'user-13-05@signal-logement.fr']);
        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_add_file', ['uuid' => '00000000-0000-0000-2023-000000000009']);
        $this->client->request('POST', $route);

        $this->assertResponseStatusCodeSame(400);
        $this->assertStringContainsString(
            'Veuillez rafra\u00eechir la page et r\u00e9essayer (erreur : jeton CSRF).',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testAddFileSignalementDeny(): void
    {
        $user = $this->userRepository->findOneBy(['email' => 'user-13-05@signal-logement.fr']);
        $this->client->loginUser($user);

        $route = $this->router->generate('back_signalement_add_file', ['uuid' => '00000000-0000-0000-2023-000000000012']);
        $this->client->request('POST', $route);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testEditFileSignalementSuccess(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000009']);
        $route = $this->router->generate('back_signalement_edit_file', ['uuid' => $signalement->getUuid()]);
        $this->client->request(
            'POST',
            $route,
            [
                'file_id' => $signalement->getFiles()[0]->getId(),
                'documentType' => 'AUTRE',
                'description' => 'Comme on peux le voir la situation est critique, il faut agir rapidement.',
                'from' => 'edit',
                '_token' => $this->generateCsrfToken($this->client, 'signalement_edit_file_'.$signalement->getId()),
            ]
        );

        $this->assertResponseIsSuccessful();
        $this->assertEquals('{"response":"success"}', (string) $this->client->getResponse()->getContent());
        /** @var Session $session */
        $session = $this->client->getRequest()->getSession();
        $flashBag = $session->getFlashBag();
        $this->assertTrue($flashBag->has('success'));
        $successMessages = $flashBag->get('success');
        $this->assertEquals(['title' => 'Document modifié', 'message' => 'Le document a bien été modifié.'], $successMessages[0]);
    }

    public function testEditFileSignalementError(): void
    {
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2023-000000000009']);
        $route = $this->router->generate('back_signalement_edit_file', ['uuid' => $signalement->getUuid()]);
        $file = $signalement->getFiles()->filter(static function ($file) {
            return $file->isTypeImage();
        })->current();
        if (!$file) {
            $this->fail('No file found for the signalement');
        }

        $message = 'Je vais écrire un roman, lorem ipsum dolor sit amet, consectetur adipiscing elit.
        Nulla nec purus feugiat, ultricies nunc nec, tincidunt nunc. Nulla facilisi.
        Nullam nec... Lorem ipsum dolor sit amet, consectetur adipiscing elit. Nulla nec purus feugiat, ultricies nunc nec, tincidunt nunc.
        Nulla facilisi. Nullam nec...';

        $this->client->request(
            'POST',
            $route,
            [
                'file_id' => $file->getId(),
                'documentType' => 'AUTRE',
                'description' => $message,
                '_token' => $this->generateCsrfToken($this->client, 'signalement_edit_file_'.$signalement->getId()),
            ]
        );

        $this->assertResponseStatusCodeSame(400);
        $this->assertStringContainsString(
            'La description ne doit pas d\u00e9passer 255 caract\u00e8res',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testDeleteFileForRT(): void
    {
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);
        $this->client->loginUser($user);

        $fileRepository = static::getContainer()->get(FileRepository::class);
        $fileToDelete = $fileRepository->findOneBy(['signalement' => $this->signalement]);

        $route = $this->router->generate('back_signalement_delete_file', ['uuid' => $this->signalement->getUuid(), 'id' => $fileToDelete->getId()]);
        $token = $this->generateCsrfToken($this->client, 'signalement_delete_file_'.$this->signalement->getId());
        $this->client->request('POST', $route, ['_token' => $token, 'file_id' => $fileToDelete->getId()]);
        $this->assertResponseStatusCodeSame(302);
    }

    public function testDeleteFileWithoutUploadByForRT(): void
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);
        $this->client->loginUser($user);

        $fileRepository = static::getContainer()->get(FileRepository::class);
        $fileToDelete = $fileRepository->findOneBy(['signalement' => $this->signalement]);
        $route = $this->router->generate('back_signalement_delete_file', ['uuid' => $this->signalement->getUuid(), 'id' => $fileToDelete->getId()]);
        $token = $this->generateCsrfToken($this->client, 'signalement_delete_file_'.$this->signalement->getId());
        // ok sans l'user car il reste le partenaire (cas des doc uploadé par un Esabora)
        $fileToDelete->setUploadedBy(null);
        $entityManager->flush();
        $this->client->request('POST', $route, ['_token' => $token, 'file_id' => $fileToDelete->getId()]);
        $this->assertResponseStatusCodeSame(302);
    }

    public function testDeleteFileWithoutUploadByAndPartnerForRT(): void
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);
        $this->client->loginUser($user);

        $fileRepository = static::getContainer()->get(FileRepository::class);
        $fileToDelete = $fileRepository->findOneBy(['signalement' => $this->signalement]);
        $route = $this->router->generate('back_signalement_delete_file', ['uuid' => $this->signalement->getUuid(), 'id' => $fileToDelete->getId()]);
        $token = $this->generateCsrfToken($this->client, 'signalement_delete_file_'.$this->signalement->getId());
        // nok sans user ni partenaire
        $fileToDelete->setUploadedBy(null);
        $fileToDelete->setPartner(null);
        $entityManager->flush();
        $this->client->request('POST', $route, ['_token' => $token, 'file_id' => $fileToDelete->getId()]);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testDeleteFileOnOtherTerritoryForRT(): void
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $user = $this->userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);
        $this->client->loginUser($user);

        $fileRepository = static::getContainer()->get(FileRepository::class);
        $signalement = $this->signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2022-000000000002']);
        $fileToDelete = $fileRepository->findOneBy(['signalement' => $signalement]);
        $route = $this->router->generate('back_signalement_delete_file', ['uuid' => $signalement->getUuid(), 'id' => $fileToDelete->getId()]);
        $token = $this->generateCsrfToken($this->client, 'signalement_delete_file_'.$signalement->getId());
        $entityManager->flush();
        $this->client->request('POST', $route, ['_token' => $token, 'file_id' => $fileToDelete->getId()]);
        $this->assertResponseStatusCodeSame(403);
    }

    public static function provideInvalidCsrfTokenForDeleteTmpFile(): \Generator
    {
        yield 'sans token' => [null];
        yield 'token invalide' => ['invalid-token'];
        yield 'token d\'une autre action' => ['signalement_delete_file'];
    }

    #[DataProvider('provideInvalidCsrfTokenForDeleteTmpFile')]
    public function testDeleteTmpFileWithInvalidCsrfToken(?string $token): void
    {
        $file = $this->createWaitingSuiviFile();
        $fileId = $file->getId();

        $parameters = [];
        if ('signalement_delete_file' === $token) {
            $parameters['_token'] = $this->generateCsrfToken($this->client, 'signalement_delete_file_'.$this->signalement->getId());
        } elseif (null !== $token) {
            $parameters['_token'] = $token;
        }

        $route = $this->router->generate('back_signalement_delete_tmpfile', ['id' => $fileId]);
        $this->client->request('DELETE', $route, $parameters);

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(MessageHelper::ERROR_MESSAGE_CSRF, $response['response']);

        /** @var FileRepository $fileRepository */
        $fileRepository = static::getContainer()->get(FileRepository::class);
        $this->assertNotNull($fileRepository->find($fileId));
    }

    public function testDeleteTmpFileWithValidCsrfToken(): void
    {
        $file = $this->createWaitingSuiviFile();
        $fileId = $file->getId();

        $uploadHandlerService = $this->createStub(UploadHandlerService::class);
        $uploadHandlerService
            ->method('deleteFile')
            ->willReturn(true);
        static::getContainer()->set(UploadHandlerService::class, $uploadHandlerService);

        $route = $this->router->generate('back_signalement_delete_tmpfile', ['id' => $fileId]);
        $this->client->request('DELETE', $route, [
            '_token' => $this->generateCsrfToken($this->client, 'signalement_delete_tmpfile_'.$this->signalement->getId()),
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertTrue($response['success']);

        /** @var FileRepository $fileRepository */
        $fileRepository = static::getContainer()->get(FileRepository::class);
        $this->assertNull($fileRepository->find($fileId));
    }

    private function createWaitingSuiviFile(): File
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        /** @var File $file */
        $file = $this->signalement->getFiles()->first();
        $file->setIsWaitingSuivi(true);
        $entityManager->flush();

        return $file;
    }
}
