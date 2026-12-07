<?php

namespace App\Tests\Functional\Controller\Back;

use App\Entity\Enum\CreationSource;
use App\Entity\Enum\SignalementStatus;
use App\Entity\Enum\UserStatus;
use App\Entity\Signalement;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\SessionHelper;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class SignalementListControllerTest extends WebTestCase
{
    use SessionHelper;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
    }

    /**
     * @param array<string> $filter
     */
    #[DataProvider('provideNewFilterSearch')]
    public function testFilterSignalements(array $filter, int $results, string $email = 'admin-01@signal-logement.fr'): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => $email]);
        $client->loginUser($user);
        $route = $generatorUrl->generate('back_signalements_list_json');

        $client->request('GET', $route, $filter, [], ['HTTP_Accept' => 'application/json']);
        $result = json_decode((string) $client->getResponse()->getContent(), true);

        $this->assertEquals($results, $result['pagination']['total_items'], (string) json_encode($result['list']));
    }

    public static function provideNewFilterSearch(): \Generator
    {
        yield 'Search Terms with Reference' => [['searchTerms' => '2022-1', 'isImported' => 'oui'], 1];
        yield 'Search Terms with cp Occupant' => [['searchTerms' => '13003', 'isImported' => 'oui'], 12];
        yield 'Search Terms with cp Occupant 13005' => [['searchTerms' => '13005', 'isImported' => 'oui'], 3];
        yield 'Search Terms with city Occupant' => [['searchTerms' => 'Gex', 'isImported' => 'oui'], 5];
        yield 'Search Terms with Firstname Occupant' => [['searchTerms' => 'Mapaire', 'isImported' => 'oui'], 1];
        yield 'Search Terms with Lastname Occupant' => [['searchTerms' => 'Nawell', 'isImported' => 'oui'], 2];
        yield 'Search Terms with Email Occupant' => [['searchTerms' => 'nawell.mapaire@yopmail.com', 'isImported' => 'oui'], 1];
        yield 'Search Terms with Email Occupant containing numbers' => [['searchTerms' => 'georges.brassens34300@yopmail.com', 'isImported' => 'oui'], 1];
        yield 'Search Terms with street' => [['searchTerms' => 'chemin de la route', 'isImported' => 'oui'], 2];
        yield 'Search Terms with partial street' => [['searchTerms' => 'route', 'isImported' => 'oui'], 3];
        yield 'Search Terms with housenumber and street' => [['searchTerms' => '15 chemin de la route', 'isImported' => 'oui'], 2];
        yield 'Search Terms with inexistant housenumber and street' => [['searchTerms' => '5 chemin de la route', 'isImported' => 'oui'], 0];

        yield 'Search by Territory 13' => [['territoire' => '13', 'isImported' => 'oui'], 26];
        yield 'Search by Commune' => [['communes' => ['gex', 'marseille'], 'isImported' => 'oui'], 31];
        yield 'Search by Commune code postal' => [['communes' => ['13002'], 'isImported' => 'oui'], 2];
        yield 'Search by EPCIS' => [['epcis' => ['244400503'], 'isImported' => 'oui'], 4];
        yield 'Search by Partner' => [['partenaires' => ['5'], 'isImported' => 'oui'], 2];
        yield 'Search by Etiquettes' => [['etiquettes' => ['5'], 'isImported' => 'oui'], 4];
        yield 'Search by Parc public' => [['natureParc' => 'public', 'isImported' => 'oui'], 7];
        yield 'Search by Parc public/prive non renseigné' => [['natureParc' => 'non_renseigne', 'isImported' => 'oui'], 1];
        yield 'Search by Enfant moins de 6ans (non)' => [['enfantsM6' => 'non', 'isImported' => 'oui'], 2];
        yield 'Search by Enfant moins de 6ans (oui)' => [['enfantsM6' => 'oui', 'isImported' => 'oui'], 50];
        yield 'Search by Enfant moins de 6ans (non_renseignee)' => [['enfantsM6' => 'non_renseigne', 'isImported' => 'oui'], 0];
        yield 'Search by Date de depot' => [['dateDepotDebut' => '2023-03-08', 'dateDepotFin' => '2023-03-16', 'isImported' => 'oui'], 2];
        yield 'Search by Procédure estimée' => [['procedure' => 'rsd', 'isImported' => 'oui'], 7];
        yield 'Search by Partenaires affectés' => [['partenaires' => ['5'], 'isImported' => 'oui'], 2];
        yield 'Search by Statut de la visite "Planifié"' => [['visiteStatus' => 'Planifiée', 'isImported' => 'oui'], 5];
        yield 'Search by Statut de la visite "Conclusion à renseigner"' => [['visiteStatus' => 'Conclusion à renseigner', 'isImported' => 'oui'], 2];
        yield 'Search by Statut de la visite "Terminé"' => [['visiteStatus' => 'Terminée', 'isImported' => 'oui'], 7];
        yield 'Search by Type de dernier suivi' => [['typeDernierSuivi' => 'automatique', 'isImported' => 'oui'], 7];
        yield 'Search by Date de dernier suivi' => [['dateDernierSuiviDebut' => '2023-04-01', 'dateDernierSuiviFin' => '2023-04-18', 'isImported' => 'oui'], 2];
        yield 'Search by Statut de l\'affectation' => [['statusAffectation' => 'refuse', 'isImported' => 'oui'], 1];
        yield 'Search by Declarant' => [['typeDeclarant' => 'locataire', 'isImported' => 'oui'], 53];
        yield 'Search by Nature du parc' => [['natureParc' => 'public', 'isImported' => 'oui'], 7];
        yield 'Search by Allocataire CAF' => [['allocataire' => 'caf', 'isImported' => 'oui'], 16];
        yield 'Search by Allocataire MSA' => [['allocataire' => 'msa', 'isImported' => 'oui'], 1];
        yield 'Search by Allocataire Oui (CAF+MSA+1)' => [['allocataire' => 'oui', 'isImported' => 'oui'], 18];
        yield 'Search by Allocataire Non (null+empty)' => [['allocataire' => 'non', 'isImported' => 'oui'], 13];
        yield 'Search by Situation Bail en cours' => [['situation' => 'bail_en_cours', 'isImported' => 'oui'], 17];
        yield 'Search by Situation Prévis de départ' => [['situation' => 'preavis_de_depart', 'isImported' => 'oui'], 1];
        yield 'Search by Situation Attente de relogement' => [['situation' => 'attente_relogement', 'isImported' => 'oui'], 2];
        yield 'Search by Occupation logement Vacant' => [['occupationLogement' => 'logement_vacant', 'isImported' => 'oui'], 1];
        yield 'Search by Occupation logement Occupé' => [['occupationLogement' => 'logement_occupe', 'isImported' => 'oui'], 17];
        yield 'Search by Occupation logement Occupé locataire' => [['occupationLogement' => 'logement_occupe_locataire', 'isImported' => 'oui'], 17];
        yield 'Search by Signalement Imported' => [['isImported' => 'oui'], 59];
        yield 'Search by Zones' => [['isImported' => 'oui', 'zones' => [1, 2, 3]], 5];
        yield 'Search by Zones on Territory 34' => [['isImported' => 'oui', 'zones' => [1, 2, 3], 'territoire' => '35'], 1];
        yield 'Search by dates depot and dates of last suivi' => [['isImported' => 'oui', 'dateDepotDebut' => '2023-01-01', 'dateDepotFin' => '2023-03-31', 'dateDernierSuiviDebut' => '2023-04-01', 'dateDernierSuiviFin' => '2023-12-31'], 2];
        yield 'Search by Demande fermeture usager territoire 13' => [['territoire' => '13', 'usagerAbandonProcedure' => '1'], 1];
        yield 'Search by Demande fermeture usager all' => [['usagerAbandonProcedure' => '1'], 2];
        yield 'Search by Created from CREATED_FROM_FORMULAIRE_PRO' => [['createdFrom' => CreationSource::CREATED_FROM_FORMULAIRE_PRO], 12];
        yield 'Search by Created from CREATED_FROM_FORMULAIRE_PRO_BO_API' => [['createdFrom' => CreationSource::CREATED_FROM_FORMULAIRE_PRO_BO_API], 12];
        yield 'Search by Created from CREATED_FROM_FORMULAIRE_USAGER' => [['createdFrom' => CreationSource::CREATED_FROM_FORMULAIRE_USAGER, 'isImported' => 'oui'], 47];
        yield 'Search by Provenance IMPORT' => [['createdFrom' => CreationSource::IMPORT->value, 'isImported' => 'oui'], 6];
        yield 'Search by Provenance FORM_USAGER_V1' => [['createdFrom' => CreationSource::FORM_USAGER_V1->value], 35];
        yield 'Search by Provenance FORM_USAGER_V2' => [['createdFrom' => CreationSource::FORM_USAGER_V2->value], 6];
        yield 'Search by Provenance FORM_SERVICE_SECOURS' => [['createdFrom' => CreationSource::FORM_SERVICE_SECOURS->value], 0];
        yield 'Search by Provenance FORM_PRO_BO' => [['createdFrom' => CreationSource::FORM_PRO_BO->value], 12];
        yield 'Search by Provenance API' => [['createdFrom' => CreationSource::API->value], 0];
        yield 'Search by Mes dossiers' => [['showMySignalementsOnly' => 'oui', 'isImported' => 'oui'], 0];
        yield 'Search by isDossiersSansAgent for admin' => [['territoire' => 13, 'isImported' => 'oui', 'isDossiersSansAgent' => 'oui'], 0];
        yield 'Search by isDossiersSansAgent for territory admin' => [['territoire' => 13, 'isImported' => 'oui', 'isDossiersSansAgent' => 'oui'], 0, 'admin-territoire-13-01@signal-logement.fr'];
        yield 'Search by relanceUsagerSansReponse' => [['relanceUsagerSansReponse' => 'oui', 'isImported' => 'oui'], 1];
        yield 'Search by Messages usagers après fermeture' => [['isMessagePostCloture' => 'oui', 'isImported' => 'oui'], 1];
        yield 'Search by Nouveaux messages usagers' => [['isNouveauMessage' => 'oui', 'isImported' => 'oui'], 1];
        yield 'Search by Messages usagers sans réponse' => [['isMessageWithoutResponse' => 'oui', 'isImported' => 'oui'], 0];
        yield 'Search by Status Refuse for agent 38' => [['status' => 'refuse', 'isImported' => 'oui'], 1, 'user-38-01@signal-logement.fr'];
        yield 'Search by all for agent CAF30' => [['isImported' => 'oui'], 3, 'user-partenaire-30@signal-logement.fr'];
        yield 'Search by Partner Ales agglo for agent CAF30' => [['partenaires' => ['86'], 'isImported' => 'oui'], 1, 'user-partenaire-30@signal-logement.fr'];
        yield 'Search by all for agent Partenaire 13-05' => [['isImported' => 'oui'], 6, 'user-13-05@signal-logement.fr'];
        yield 'Search by Partner 13-01 & 13-06 for agent Partenaire 13-05' => [['partenaires' => ['2', '7'], 'isImported' => 'oui'], 2, 'user-13-05@signal-logement.fr'];
        yield 'Search by PersonalTags Lundi for RT 30' => [['personalTags' => [1], 'isImported' => 'oui'], 1, 'admin-territoire-30@signal-logement.fr'];
        yield 'Search by PersonalTags Mardi for RT 30' => [['personalTags' => [2], 'isImported' => 'oui'], 2, 'admin-territoire-30@signal-logement.fr'];
        yield 'Search by PersonalTags Lundi and Mardi for RT 30' => [['personalTags' => [1, 2], 'isImported' => 'oui'], 2, 'admin-territoire-30@signal-logement.fr'];
        yield 'Search by PersonalTags Lundi for RT 30-02' => [['personalTags' => [1, 2], 'isImported' => 'oui'], 0, 'admin-territoire-30-02@signal-logement.fr'];
    }

    #[DataProvider('provideSearchByContactEmail')]
    public function testSearchTermsWithContactEmail(string $setter, string $contactEmail, string $searchTerms): void
    {
        $client = static::createClient();
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        // Les emails bailleur des fixtures sont aléatoires : on fixe la valeur recherchée
        $signalement = $entityManager->getRepository(Signalement::class)->findOneBy(['reference' => '2023-12']);
        $signalement->$setter($contactEmail);
        $entityManager->flush();

        $user = $entityManager->getRepository(User::class)->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);
        $client->request('GET', $generatorUrl->generate('back_signalements_list_json'), [
            'searchTerms' => $searchTerms,
            'isImported' => 'oui',
        ]);

        $this->assertResponseIsSuccessful();
        $result = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertSame(['2023-12'], array_column($result['list'], 'reference'));
    }

    public static function provideSearchByContactEmail(): \Generator
    {
        foreach (['Declarant' => 'setMailDeclarant', 'Proprio' => 'setMailProprio'] as $contact => $setter) {
            yield "Email $contact" => [$setter, 'contact.recherche@example.org', 'contact.recherche@example.org'];
            yield "Partial email $contact" => [$setter, 'contact.recherche@example.org', 'contact.recherche'];
            yield "Email $contact case insensitive" => [$setter, 'Contact.Recherche@example.org', 'contact.RECHERCHE@example.org'];
            // Un terme commençant par un chiffre est interprété comme un numéro de rue
            yield "Email $contact starting with a number" => [$setter, '13contact.recherche@example.org', '13contact.recherche@example.org'];
        }
    }

    #[DataProvider('provideUserEmail')]
    public function testListSignalementSuccessfullyOrRedirectWithoutError500(string $email): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => $email]);
        $client->loginUser($user);
        $route = $generatorUrl->generate('back_signalements_index');
        $client->request('GET', $route);
        $this->assertLessThan(
            Response::HTTP_INTERNAL_SERVER_ERROR,
            $client->getResponse()->getStatusCode(),
            \sprintf('Result value: %d', $client->getResponse()->getStatusCode())
        );
    }

    public static function provideUserEmail(): \Generator
    {
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $users = $userRepository->findBy(['statut' => UserStatus::ACTIVE]);
        $users = array_filter($users, static function (User $user) {
            return !in_array('ROLE_API_USER', $user->getRoles(), true);
        });
        /** @var User $user */
        foreach ($users as $user) {
            if ($user->getFirstTerritoryOrNull()) {
                yield $user->getEmail() => [$user->getEmail()];
            }
        }
    }

    public function testDisplaySignalementMDLRoleAdminTerritory(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);

        $user = $userRepository->findOneBy(['email' => 'admin-territoire-69-mdl@signal-logement.fr']);
        $client->loginUser($user);
        $route = $generatorUrl->generate('back_signalements_list_json');
        $client->request('GET', $route);

        $content = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertEquals('2023-4', $content['list'][0]['reference']);
        $this->assertEquals('2023-3', $content['list'][1]['reference']);
        $this->assertEquals(2, $content['pagination']['total_items']);
    }

    public function testDisplaySignalementCORRoleAdminTerritory(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);

        $user = $userRepository->findOneBy(['email' => 'admin-territoire-69-cor@signal-logement.fr']);
        $client->loginUser($user);
        $route = $generatorUrl->generate('back_signalements_list_json');
        $client->request('GET', $route);

        $content = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertEquals('2023-5', $content['list'][0]['reference']);
        $this->assertEquals('2023-2', $content['list'][1]['reference']);
        $this->assertEquals(2, $content['pagination']['total_items']);
    }

    #[DataProvider('provideLinkFilter')]
    public function testLinkFilter(string $emailUser, string $filter): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);

        $user = $userRepository->findOneBy(['email' => $emailUser]);
        $client->loginUser($user);
        $route = $generatorUrl->generate('back_signalements_index').$filter;
        $client->request('GET', $route);

        $this->assertResponseIsSuccessful();
    }

    public static function provideLinkFilter(): \Generator
    {
        $adminUser = 'admin-01@signal-logement.fr';
        yield 'SUPER_ADMIN - Nouveaux signalements' => [$adminUser, '?statut='.SignalementStatus::NEED_VALIDATION->value];
        yield 'SUPER_ADMIN - Clotures globales' => [$adminUser, '?statut='.SignalementStatus::CLOSED->value];
        yield 'SUPER_ADMIN - Clotures partenaires' => [$adminUser, '?closed_affectation=ONE_CLOSED'];
        yield 'SUPER_ADMIN - Nouveautés non-décence énergétique' => [$adminUser, '?nde=1&statut=1'];
        yield 'SUPER_ADMIN - Non-décence énergétique en cours' => [$adminUser, '?nde=1&statut=2'];
        yield 'SUPER_ADMIN - Demande fermeture usager' => [$adminUser, '?usagerAbandonProcedure=1'];

        $adminTerritoryUser = 'admin-territoire-13-01@signal-logement.fr';
        yield 'ADMIN_T - Nouveaux signalements' => [$adminTerritoryUser, '?statut='.SignalementStatus::NEED_VALIDATION->value];
        yield 'ADMIN_T - Clotures partenaires' => [$adminTerritoryUser, '?closed_affectation=ONE_CLOSED'];
        yield 'ADMIN_T - Mes affectations' => [$adminTerritoryUser, '?territoire_id=13'];
        yield 'ADMIN_T - Demande fermeture usager' => [$adminTerritoryUser, '?usagerAbandonProcedure=1'];

        $partnerUser = 'user-13-01@signal-logement.fr';
        yield 'PARTNER - Nouvelles affectations' => [$partnerUser, '?statut=1&territoire_id=13'];
        yield 'PARTNER - Tous les signalements' => [$partnerUser, '?territoire_id=13'];
    }

    #[DataProvider('provideUserEmail')]
    public function testListSignalementAsJson(string $email): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => $email]);
        $client->loginUser($user);
        $route = $generatorUrl->generate('back_signalements_list_json');

        $client->request('GET', $route, [], [], ['HTTP_Accept' => 'application/json']);
        $result = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('pagination', $result);
        $this->assertArrayHasKey('list', $result);
        $this->assertArrayHasKey('filters', $result);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
    }

    public static function provideFilterSearchMultiTerritorAdminPartner(): \Generator
    {
        yield 'Search All' => [['isImported' => 'oui'], 7];
        yield 'Search by Commune' => [['communes' => ['gex', 'marseille'], 'isImported' => 'oui'], 7];
        yield 'Search by Territory 1' => [['territoire' => '1', 'isImported' => 'oui'], 1];
        yield 'Search by Territory 13' => [['territoire' => '13', 'isImported' => 'oui'], 6];
        yield 'Search by Status En cours' => [['isImported' => 'oui', 'status' => 'en_cours'], 3];
        yield 'Search by Status En cours on Territory 1' => [['territoire' => '1', 'isImported' => 'oui', 'status' => 'en_cours'], 0];
        yield 'Search by Status En cours on Territory 13' => [['territoire' => '13', 'isImported' => 'oui', 'status' => 'en_cours'], 3];
        yield 'Search by Status Fermé' => [['isImported' => 'oui', 'status' => 'ferme'], 3];
        yield 'Search by Status Fermé on Territory 1' => [['territoire' => '1', 'isImported' => 'oui', 'status' => 'ferme'], 1];
        yield 'Search by Status Fermé on Territory 13' => [['territoire' => '13', 'isImported' => 'oui', 'status' => 'ferme'], 2];
    }

    /**
     * @param array<string> $filter
     */
    #[DataProvider('provideFilterSearchMultiTerritorAdminPartner')]
    public function testFilterSignalementsMultiTerritorAdminPartner(array $filter, int $results): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-partenaire-multi-ter-13-01@signal-logement.fr']);
        $client->loginUser($user);
        $route = $generatorUrl->generate('back_signalements_list_json');

        $client->request('GET', $route, $filter, [], ['HTTP_Accept' => 'application/json']);
        $result = json_decode((string) $client->getResponse()->getContent(), true);

        $this->assertEquals($results, $result['pagination']['total_items'], (string) json_encode($result['list']));
    }

    #[DataProvider('provideUserEmail')]
    public function testTotalFilterByUser(string $email): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => $email]);
        $client->loginUser($user);
        $route = $generatorUrl->generate('back_signalements_list_json');

        $client->request('GET', $route, [], [], ['HTTP_Accept' => 'application/json']);
        $result = json_decode((string) $client->getResponse()->getContent(), true);

        if (\count($result['list']) > 0) {
            $this->assertGreaterThanOrEqual(1, \count($result['list']));
        } else {
            $this->assertEmpty($result['list']);
        }
    }

    public function testListWhenAdminSubscribeToSignalement(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        /** @var UrlGeneratorInterface $generatorUrl */
        $generatorUrl = static::getContainer()->get(UrlGeneratorInterface::class);

        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $client->loginUser($user);

        $route = $generatorUrl->generate('back_signalements_list_json');
        $client->request('GET', $route, ['showMySignalementsOnly' => 'oui', 'isImported' => 'oui'], [], ['HTTP_Accept' => 'application/json']);
        $result = json_decode((string) $client->getResponse()->getContent(), true);

        $this->assertEquals(0, $result['pagination']['total_items']);
    }
}
