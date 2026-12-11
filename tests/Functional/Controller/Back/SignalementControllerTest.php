<?php

namespace App\Tests\Functional\Controller\Back;

use App\Entity\Enum\AffectationStatus;
use App\Entity\Enum\ProcedureCategory;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Signalement;
use App\Entity\SuiviView;
use App\Entity\Tag;
use App\Repository\AffectationRepository;
use App\Repository\SignalementRepository;
use App\Repository\SuiviRepository;
use App\Repository\SuiviViewRepository;
use App\Repository\TagRepository;
use App\Repository\UserRepository;
use App\Tests\SessionHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

class SignalementControllerTest extends WebTestCase
{
    use SessionHelper;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
    }

    #[DataProvider('provideRoutes')]
    public function testSignalementSuccessfullyDisplay(string $route, Signalement $signalement): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);

        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);

        $client->loginUser($user);
        $client->request('GET', $route);
        switch ($signalement->getStatut()) {
            case SignalementStatus::ARCHIVED:
                $this->assertResponseRedirects('/bo/signalements/');
                break;
            case SignalementStatus::DRAFT:
            case SignalementStatus::DRAFT_ARCHIVED:
                $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
                break;
            default:
                $this->assertResponseIsSuccessful((string) $signalement->getId());
                $this->assertSelectorTextContains(
                    'h1.fr-h2',
                    '#'.$signalement->getReference(),
                    $signalement->getReference()
                );
        }
    }

    public function testSuivisSeenByPartners(): void
    {
        $client = static::createClient();
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        $signalement = $signalementRepository->findOneBy(['reference' => '2023-26']);
        self::assertNotNull($signalement);
        $suiviIds = $signalement->getSuivis()->map(static fn ($suivi) => $suivi->getId())->toArray();
        self::assertNotEmpty($suiviIds);
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);
        $route = $generatorUrl->generate('back_signalement_view', ['uuid' => $signalement->getUuid()]);

        $steps = [
            ['admin-territoire-13-01@signal-logement.fr', 'Non lu par les partenaires'],
            ['admin-territoire-13-02@signal-logement.fr', 'Non lu par les partenaires'],
            ['user-13-01@signal-logement.fr', 'Vu par 2 partenaires'],
            ['user-13-02@signal-logement.fr', 'Vu par 3 partenaires'],
            ['user-13-06@signal-logement.fr', 'Vu par tous les partenaires'],
            ['user-13-06@signal-logement.fr', 'Vu par tous les partenaires'],
        ];
        $expectedUserIds = [];
        foreach ($steps as [$email, $expectedText]) {
            /** @var UserRepository $userRepository */
            $userRepository = static::getContainer()->get(UserRepository::class);
            $user = $userRepository->findOneBy(['email' => $email]);
            self::assertNotNull($user, $email);
            $expectedUserIds[$user->getId()] = $user->getId();
            $client->loginUser($user);
            $crawler = $client->request('GET', $route);
            self::assertResponseIsSuccessful();

            $suiviRows = $crawler->filter('#list-suivis .suivi-item');
            self::assertCount(count($suiviIds), $suiviRows);
            foreach ($suiviRows as $row) {
                self::assertStringContainsString($expectedText, $row->textContent, $email);
            }

            /** @var SuiviViewRepository $suiviViewRepository */
            $suiviViewRepository = static::getContainer()->get(SuiviViewRepository::class);
            foreach ($suiviIds as $suiviId) {
                $views = $suiviViewRepository->findBy(['suivi' => $suiviId, 'usager' => false]);
                $actualUserIds = array_map(static fn (SuiviView $view) => $view->getUser()->getId(), $views);
                self::assertEqualsCanonicalizing(array_values($expectedUserIds), $actualUserIds, $email);
            }
        }
    }

    public static function provideRoutes(): \Generator
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);

        $signalements = $signalementRepository->findAll();

        /** @var Signalement $signalement */
        foreach ($signalements as $signalement) {
            $route = $generatorUrl->generate('back_signalement_view', ['uuid' => $signalement->getUuid()]);
            yield $route => [$route, $signalement];
        }
    }

    #[DataProvider('provideRoleSignalementRoutes')]
    public function testButtonsDisplayedByRole(string $email, string $uuid, string $elementSelector = '', string $elementText = ''): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);

        $user = $userRepository->findOneBy(['email' => $email]);
        $route = $generatorUrl->generate('back_signalement_view', ['uuid' => $uuid]);

        $client->loginUser($user);
        $client->request('GET', $route);
        $this->assertSelectorTextContains(
            $elementSelector,
            $elementText
        );
    }

    public static function provideRoleSignalementRoutes(): \Generator
    {
        yield 'SA - Nouveau' => [
            'admin-01@signal-logement.fr',
            '00000000-0000-0000-2025-000000000001',
            '#open-accept-signalement-panel',
            'Valider le signalement',
        ];
        yield 'SA - En cours' => [
            'admin-01@signal-logement.fr',
            '00000000-0000-0000-2022-000000000001',
            '#test-bouton-cloturer',
            'Fermer le dossier',
        ];
        yield 'SA - Fermé' => [
            'admin-01@signal-logement.fr',
            '00000000-0000-0000-2023-000000000001',
            'button.fr-nav__link.fr-fi-lock-fill',
            'Rouvrir pour tous',
        ];
        yield 'SA - Injonction' => [
            'admin-01@signal-logement.fr',
            '00000000-0000-0000-2025-000000000011',
            'a.fr-nav__link.fr-btn--icon-left.fr-icon-send-plane-line',
            'Envoyer le mail au bailleur',
        ];

        yield '13 - RT - Nouveau' => [
            'admin-territoire-13-01@signal-logement.fr',
            '00000000-0000-0000-2023-000000000017',
            '#open-accept-signalement-panel',
            'Valider le signalement',
        ];
        yield '13 - RT - En cours' => [
            'admin-territoire-13-01@signal-logement.fr',
            '00000000-0000-0000-2022-000000000001',
            '#open-panel-accept-affectation',
            'Accepter',
        ];

        yield '01 - RT - Fermé' => [
            'admin-territoire-01-01@signal-logement.fr',
            '00000000-0000-0000-2022-000000000002',
            'button.fr-nav__link.fr-fi-lock-fill',
            'Rouvrir pour tous',
        ];

        yield '38 - RT - Affectation refusée' => [
            'admin-territoire-38-01@signal-logement.fr',
            '00000000-0000-0000-2023-000000000022',
            'button.fr-nav__link.fr-icon-checkbox-circle-fill',
            'Annuler le refus',
        ];
        yield '38 - RT - Affectation clôturée' => [
            'admin-territoire-38-01@signal-logement.fr',
            '00000000-0000-0000-2023-000000000023',
            'button.fr-nav__link.fr-fi-lock-fill',
            'Rouvrir pour DDT 38',
        ];

        yield '13 - Agent - Nouveau' => [
            'admin-partenaire-13-01@signal-logement.fr',
            '00000000-0000-0000-2022-000000000001',
            '.fr-icon-checkbox-circle-fill.fr-btn--success',
            'Accepter',
        ];
        yield '13 - Agent - En cours' => [
            'user-13-01@signal-logement.fr',
            '00000000-0000-0000-2023-000000000006',
            '#test-bouton-cloturer',
            'Fermer le dossier',
        ];
        yield '13 - Agent - En cours - abonné alone' => [
            'user-13-01@signal-logement.fr',
            '00000000-0000-0000-2023-000000000026',
            'ul.fr-menu__list li button.fr-nav__link.fr-btn--icon-left.fr-icon-eye-off-line.disabled',
            'Se retirer du dossier',
        ];
        yield '30 - Agent - En cours - abonné' => [
            'user-partenaire-multi-ter-34-30@signal-logement.fr',
            '00000000-0000-0000-2025-000000000004',
            'ul.fr-menu__list li a.fr-nav__link.fr-btn--icon-left.fr-icon-eye-off-line',
            'Se retirer du dossier',
        ];
    }

    #[DataProvider('provideSignalementSyncRoutes')]
    public function testSignalementSyncedWithWarningEsabora(
        string $email,
        string $uuid,
        AffectationStatus $currentAffectationStatus,
        string $elementText,
    ): void {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);

        $user = $userRepository->findOneBy(['email' => $email]);
        $route = $generatorUrl->generate('back_signalement_view', ['uuid' => $uuid]);

        $signalement = static::getContainer()->get(SignalementRepository::class)->findOneBy(['uuid' => $uuid]);
        $affectation = $signalement->getAffectationForPartner($user->getPartnerInTerritory($signalement->getAddress()->getTerritory()));

        $client->loginUser($user);
        $client->request('GET', $route);
        $this->assertSelectorTextContains(
            '.fr-notice.fr-notice--warning',
            $elementText
        );

        $this->assertEquals($currentAffectationStatus, $affectation->getStatut());
    }

    public static function provideSignalementSyncRoutes(): \Generator
    {
        yield 'Agent - ARS' => [
            'user-13-06@signal-logement.fr',
            '00000000-0000-0000-2024-000000000010',
            AffectationStatus::ACCEPTED,
            'La clôture de ce signalement est à réaliser sur SI-Santé Habitat (SI-SH).',
        ];

        yield 'Agent - SCHS' => [
            'user-13-05@signal-logement.fr',
            '00000000-0000-0000-2023-000000000012',
            AffectationStatus::WAIT,
            'Pour traiter ce signalement, veuillez d’abord accepter ou refuser le dossier dans Esabora.',
        ];
        yield 'Agent - EPCI' => [
            'user-13-15@signal-logement.fr',
            '00000000-0000-0000-2024-000000000010',
            AffectationStatus::ACCEPTED,
            'La clôture de ce signalement est à réaliser sur Esabora.',
        ];
    }

    // public function testSignalementNDESuccessfullyDisplay(): void
    // {
    //     self::ensureKernelShutdown();
    //     $client = static::createClient();
    //     /** @var UserRepository $userRepository */
    //     $userRepository = static::getContainer()->get(UserRepository::class);
    //     $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
    //     $client->loginUser($user);

    //     /** @var SignalementRepository $signalementRepository */
    //     $signalementRepository = static::getContainer()->get(SignalementRepository::class);
    //     /** @var Signalement $signalement */
    //     $signalement = $signalementRepository->findOneBy(['reference' => '2023-8']);

    //     /** @var RouterInterface $router */
    //     $router = static::getContainer()->get(RouterInterface::class);
    //     $route = $router->generate('back_signalement_view', ['uuid' => $signalement->getUuid()]);

    //     $client->loginUser($user);
    //     $client->request('GET', $route);
    //     $this->assertResponseIsSuccessful((string) $signalement->getId());
    //     $this->assertSelectorTextContains(
    //         '#title-nde',
    //         'Non décence énergétique'
    //     );
    // }

    /**
     * @param array<string, mixed> $closeSignalementData
     */
    private function submitCloseSignalement(KernelBrowser $client, Signalement $signalement, array $closeSignalementData): void
    {
        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $client->request(
            'POST',
            $router->generate('back_signalement_close', ['uuid' => $signalement->getUuid()]),
            ['close_signalement' => $closeSignalementData + ['_token' => $this->generateCsrfToken($client, 'close_signalement')]]
        );
    }

    public function testAdminSubmitClotureSignalementWithEmailSentToPartners(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy([
            'reference' => '2022-8',
            'statut' => SignalementStatus::ACTIVE->value,
        ]);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        $this->submitCloseSignalement($client, $signalement, [
            'motifCloture' => 'RELOGEMENT_OCCUPANT',
            'travauxMiseEnConformite' => 'NON',
            'comCloture' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit',
            'procedures' => ['NON_DECENCE', 'INSALUBRITE'],
        ]);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $response = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('redirect', $response);
        $this->assertArrayHasKey('url', $response);
        $this->assertTrue($response['redirect']);
        $this->assertStringContainsString('/bo/signalements/', $response['url']);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy(['reference' => '2022-8']);
        $this->assertEquals(SignalementStatus::CLOSED, $signalement->getStatut());
        $this->assertNotNull($signalement->getClosedAt());
        $this->assertEquals('RELOGEMENT_OCCUPANT', $signalement->getMotifCloture()->value);
        $this->assertEquals('NON', $signalement->getTravauxMiseEnConformite()->value);
        $this->assertEquals('Lorem ipsum dolor sit amet, consectetur adipiscing elit', $signalement->getComCloture());
        $this->assertCount(2, $signalement->getSignalementProcedures(ProcedureCategory::PROCEDURE_RETENUE));

        $suiviRepository = static::getContainer()->get(SuiviRepository::class);
        $suivi = $suiviRepository->findOneBy(['signalement' => $signalement, 'category' => 'SIGNALEMENT_IS_CLOSED']);
        $this->assertNotNull($suivi);
        $this->assertFalse($suivi->getIsVisibleForUsager());
        $this->assertFalse($suivi->getIsVisibleForBailleur());
        $this->assertStringContainsString('Le signalement a été clôturé pour tous les partenaires avec le motif suivant :<br /><strong>Relogement occupant</strong><br />', $suivi->getDescription());
        $this->assertStringContainsString('<strong>Procédures engagées : </strong>Non décence / Insalubrité<br />', $suivi->getDescription());
        $this->assertStringContainsString('<strong>Desc. : </strong>Lorem ipsum dolor sit amet, consectetur adipiscing elit', $suivi->getDescription());

        $client->enableProfiler();
        $this->assertEmailCount(1);
    }

    public function testAdminSubmitClotureSignalementFailsWhenNoProcedureAndNotWithoutProcedure(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy([
            'reference' => '2022-8',
        ]);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        $this->submitCloseSignalement($client, $signalement, [
            'motifCloture' => 'RELOGEMENT_OCCUPANT',
            'travauxMiseEnConformite' => 'NON',
            'comCloture' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit',
        ]);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertEquals(Response::HTTP_BAD_REQUEST, $client->getResponse()->getStatusCode());
        $response = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('errors', $response);
        $this->assertArrayHasKey('close_signalement[withoutProcedure]', $response['errors']);
        $this->assertStringContainsString('au moins une', $response['errors']['close_signalement[withoutProcedure]']['errors'][0]);
    }

    public function testAdminSubmitClotureSignalementFailsWhenProceduresAndWithoutProcedureAreBothSet(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy([
            'reference' => '2022-8',
        ]);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        $this->submitCloseSignalement($client, $signalement, [
            'motifCloture' => 'RELOGEMENT_OCCUPANT',
            'travauxMiseEnConformite' => 'NON',
            'comCloture' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit',
            'procedures' => ['NON_DECENCE'],
            'withoutProcedure' => '1',
        ]);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertEquals(Response::HTTP_BAD_REQUEST, $client->getResponse()->getStatusCode());
        $response = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('errors', $response);
        $this->assertArrayHasKey('close_signalement[withoutProcedure]', $response['errors']);
        $this->assertStringContainsString('mais pas les deux', $response['errors']['close_signalement[withoutProcedure]']['errors'][0]);
    }

    public function testAdminTerritorySubmitClotureSignalementWithEmailSentToPartnersAndUsagers(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy([
            'reference' => '2022-1',
            'statut' => SignalementStatus::ACTIVE->value,
        ]);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-territoire-13-01@signal-logement.fr']);
        $client->loginUser($user);

        $this->submitCloseSignalement($client, $signalement, [
            'motifCloture' => 'RELOGEMENT_OCCUPANT',
            'travauxMiseEnConformite' => 'OUI',
            'comCloture' => 'un deux trois soleil',
            'isVisibleForUsager' => '1',
            'withoutProcedure' => '1',
        ]);

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $response = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('redirect', $response);
        $this->assertArrayHasKey('url', $response);
        $this->assertTrue($response['redirect']);
        $this->assertStringContainsString('/bo/signalements/', $response['url']);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy(['reference' => '2022-1']);
        $this->assertEquals(SignalementStatus::CLOSED, $signalement->getStatut());
        $this->assertNotNull($signalement->getClosedAt());
        $this->assertEquals('RELOGEMENT_OCCUPANT', $signalement->getMotifCloture()->value);
        $this->assertEquals('OUI', $signalement->getTravauxMiseEnConformite()->value);
        $this->assertEquals('un deux trois soleil', $signalement->getComCloture());
        $this->assertCount(0, $signalement->getSignalementProcedures(ProcedureCategory::PROCEDURE_RETENUE));

        $suiviRepository = static::getContainer()->get(SuiviRepository::class);
        $suivi = $suiviRepository->findOneBy(['signalement' => $signalement, 'category' => 'SIGNALEMENT_IS_CLOSED']);
        $this->assertNotNull($suivi);
        $this->assertTrue($suivi->getIsVisibleForUsager());
        $this->assertFalse($suivi->getIsVisibleForBailleur());
        $this->assertStringContainsString('Le signalement a été clôturé pour tous les partenaires avec le motif suivant :<br /><strong>Relogement occupant</strong><br />', $suivi->getDescription());
        $this->assertStringNotContainsString('Procédures engagées', $suivi->getDescription());
        $this->assertStringContainsString('<strong>Desc. : </strong>un deux trois soleil', $suivi->getDescription());

        $client->enableProfiler();
        $this->assertEmailCount(1);
    }

    public function testAdminPartnerSubmitClotureSignalementWithEmailSentToRT(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy([
            'reference' => '2023-26',
            'statut' => SignalementStatus::ACTIVE->value,
        ]);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-partenaire-13-01@signal-logement.fr']);
        $client->loginUser($user);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_signalement_view', ['uuid' => $signalement->getUuid()]);

        $client->request('GET', $route);
        $client->submitForm(
            'Fermer pour mon partenaire',
            [
                'close_affectation[motifCloture]' => 'LOGEMENT_MIS_EN_CONFORMITE',
                'close_affectation[travauxMiseEnConformite]' => 'OUI',
                'close_affectation[precisionsCloture]' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit',
            ]
        );

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $response = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('redirect', $response);
        $this->assertArrayHasKey('url', $response);
        $this->assertTrue($response['redirect']);
        $this->assertStringContainsString('/bo/signalements/', $response['url']);

        $client->enableProfiler();
        $this->assertEmailCount(2);

        /** @var AffectationRepository $affectationRepository */
        $affectationRepository = static::getContainer()->get(AffectationRepository::class);
        $affectation = $affectationRepository->findOneBy(['signalement' => $signalement, 'partner' => $user->getPartnerInTerritoryOrFirstOne($signalement->getAddress()->getTerritory())]);
        $this->assertEquals(AffectationStatus::CLOSED, $affectation->getStatut());
        $this->assertEquals('LOGEMENT_MIS_EN_CONFORMITE', $affectation->getMotifCloture()->value);
        $this->assertEquals('OUI', $affectation->getTravauxMiseEnConformite()->value);
        $this->assertEquals('Lorem ipsum dolor sit amet, consectetur adipiscing elit', $affectation->getPrecisionsCloture());
    }

    public function testUserPartnerSubmitClotureSignalementWithEmailSentToPartnersAndRT(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy([
            'reference' => '2022-10',
            'statut' => SignalementStatus::ACTIVE->value,
        ]);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'user-13-01@signal-logement.fr']);
        $client->loginUser($user);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_signalement_view', ['uuid' => $signalement->getUuid()]);

        $client->request('GET', $route);
        $client->submitForm(
            'Fermer pour mon partenaire',
            [
                'close_affectation[motifCloture]' => 'DOUBLON',
                'close_affectation[precisionsCloture]' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit',
            ]
        );

        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $response = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('redirect', $response);
        $this->assertArrayHasKey('url', $response);
        $this->assertTrue($response['redirect']);
        $this->assertStringContainsString('/bo/signalements/', $response['url']);

        $client->enableProfiler();
        $this->assertEmailCount(2);

        $this->assertEmailSubjectContains($this->getMailerMessages()[0], 'Nouveau suivi');
        $this->assertEmailSubjectContains($this->getMailerMessages()[1], 'a terminé son intervention');
    }

    public function testUserPartnerSubmitClotureSignalementWithoutMotifSuivi(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy([
            'reference' => '2022-10',
            'statut' => SignalementStatus::ACTIVE->value,
        ]);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'user-13-01@signal-logement.fr']);
        $client->loginUser($user);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_signalement_view', ['uuid' => $signalement->getUuid()]);

        $client->request('GET', $route);
        $client->submitForm(
            'Fermer pour mon partenaire',
            [
                'close_affectation[motifCloture]' => 'DOUBLON',
                'close_affectation[precisionsCloture]' => 'bla',
            ]
        );
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertStringContainsString('La pr\u00e9cision doit contenir au moins 10 caract\u00e8res.', (string) $client->getResponse()->getContent());
        $this->assertEquals(400, $client->getResponse()->getStatusCode());
    }

    public function testNewDeleteSignalement(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy(['reference' => '2022-13']);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);
        $uuid = $signalement->getUuid();
        $csrfToken = $this->generateCsrfToken(
            $client,
            'signalement_delete_'.$signalement->getId()
        );

        $client->request(
            'POST',
            '/bo/signalements/'.$uuid.'/supprimer',
            [],
            [],
            ['Content-Type' => 'application/json'],
            (string) json_encode(['_token' => $csrfToken])
        );

        $this->assertEquals(Response::HTTP_OK, $client->getResponse()->getStatusCode());
        $response = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('message', $response);
        $this->assertStringContainsString('a bien été supprimé.', $response['message']);
    }

    public function testSaveNewTagSignalement(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var TagRepository $tagRepository */
        $tagRepository = static::getContainer()->get(TagRepository::class);
        $tag = $tagRepository->findOneBy(['label' => 'Péril', 'territory' => 13]);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy(['reference' => '2023-12']);

        $tagIds = array_map(
            static function (Tag $tag) {
                return $tag->getId();
            },
            $signalement->getTags()->toArray());

        $tagIds[] = $tag->getId();
        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_signalement_save_tags', ['uuid' => $signalement->getUuid()]);

        $client->request(
            'POST',
            $route,
            [
                'tag-ids' => implode(',', $tagIds),
                '_token' => $this->generateCsrfToken($client, 'signalement_save_tags'),
            ]
        );

        $response = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('stayOnPage', $response);
        $this->assertArrayHasKey('flashMessages', $response);
        $this->assertArrayHasKey('closeModal', $response);
        $this->assertArrayHasKey('htmlTargetContents', $response);
        $this->assertTrue($response['stayOnPage']);
        $this->assertTrue($response['closeModal']);
        $msgFlash = 'Les étiquettes ont bien été modifiées.';
        $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);

        $signalement = $signalementRepository->findOneBy(['reference' => '2023-12']);
        $this->assertCount(2, $signalement->getTags());
    }

    public function testSendMailBailleur(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();

        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        /** @var Signalement $signalement */
        $signalement = $signalementRepository->findOneBy(['uuid' => '00000000-0000-0000-2025-000000000011']);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);
        $uuid = $signalement->getUuid();

        $client->request(
            'GET',
            '/bo/signalements/'.$uuid.'/send-mail-injonction-bailleur',
            [],
            [],
            ['Content-Type' => 'application/json'],
        );

        $this->assertEquals(Response::HTTP_FOUND, $client->getResponse()->getStatusCode());
        $this->assertResponseRedirects('/bo/signalements/'.$signalement->getUuid());
        $this->assertEmailCount(1);
        $this->assertEmailSubjectContains($this->getMailerMessages()[0], 'Manquements aux réglementations concernant un de vos logements');
    }
}
