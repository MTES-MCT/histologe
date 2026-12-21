<?php

namespace App\Tests\Functional\Controller\Back;

use App\Entity\Bailleur;
use App\Entity\BailleurTerritory;
use App\Entity\Signalement;
use App\Entity\Territory;
use App\Repository\BailleurRepository;
use App\Repository\TerritoryRepository;
use App\Repository\UserRepository;
use App\Tests\SessionHelper;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

class BackBailleurControllerTest extends WebTestCase
{
    use SessionHelper;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $user = $userRepository->findOneBy(['email' => 'admin-01@signal-logement.fr']);
        $this->client->loginUser($user);
    }

    /**
     * @param array<mixed> $params
     */
    #[DataProvider('provideParamsBailleurList')]
    public function testBailleurList(array $params, int $nb): void
    {
        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);

        $route = $router->generate('back_bailleur_index');
        $this->client->request('GET', $route, $params);

        if ($nb > 1) {
            $this->assertSelectorTextContains('h2#desc-table', $nb.' bailleurs');
        } else {
            $this->assertSelectorTextContains('h2#desc-table', $nb.' bailleur');
        }
    }

    public static function provideParamsBailleurList(): \Generator
    {
        yield 'Search without params' => [[], 67];
        yield 'Search with queryName Habitat' => [['queryName' => 'Habitat'], 28];
        yield 'Search with territory 13' => [['territory' => 13], 47];
    }

    public function testBailleurEdit(): void
    {
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);
        $bailleur = $bailleurRepository->findOneBy(['name' => '13 HABITAT']);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_bailleur_edit', ['bailleur' => $bailleur->getId()]);

        $csrfToken = $this->generateCsrfToken($this->client, 'bailleur_type');
        $this->client->request('POST', $route, [
            '_token' => $csrfToken,
            'name' => 'Bailleur Test',
            'raisonSociale' => 'Bailleur Test SA',
            'siret' => '12345678900011',
            'bailleurTerritories' => [13],
        ]);

        $this->assertResponseRedirects($route);
        $this->assertEquals('Bailleur Test', $bailleur->getName());
        $this->assertEquals('Bailleur Test SA', $bailleur->getRaisonSociale());
        $this->assertEquals('12345678900011', $bailleur->getSiret());
    }

    public function testBailleurEditTerritories(): void
    {
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);
        $bailleur = $bailleurRepository->findOneBy(['name' => '13 HABITAT']);
        $this->assertCount(1, $bailleur->getBailleurTerritories());
        $firstTerritory = $bailleur->getBailleurTerritories()->first();
        if ($firstTerritory) {
            $this->assertEquals('Bouches-du-Rhône', $firstTerritory->getTerritory()->getName());
        }

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_bailleur_edit', ['bailleur' => $bailleur->getId()]);

        $csrfToken = $this->generateCsrfToken($this->client, 'bailleur_type');
        $this->client->request('POST', $route, [
            '_token' => $csrfToken,
            'name' => 'Bailleur Test',
            'raisonSociale' => 'Bailleur Test SA',
            'siret' => '12345678900011',
            'bailleurTerritories' => [13, 45],
        ]);

        $this->assertResponseRedirects($route);

        $this->assertEquals('Bailleur Test', $bailleur->getName());
        $this->assertCount(2, $bailleur->getBailleurTerritories());
        $firstTerritory = $bailleur->getBailleurTerritories()->first();
        if ($firstTerritory) {
            $this->assertEquals('Bouches-du-Rhône', $firstTerritory->getTerritory()->getName());
        }
        $lastTerritory = $bailleur->getBailleurTerritories()->last();
        if ($lastTerritory) {
            $this->assertEquals('Loire-Atlantique', $lastTerritory->getTerritory()->getName());
        }
    }

    public function testBailleurDeleteKO(): void
    {
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);
        $bailleur = $bailleurRepository->findOneBy(['name' => '13 HABITAT']);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_bailleur_delete', ['bailleur' => $bailleur->getId()]);

        $csrfToken = $this->generateCsrfToken($this->client, 'bailleur_delete');
        $this->client->request('POST', $route.'?_token='.$csrfToken);

        $bailleur = $bailleurRepository->findOneBy(['id' => $bailleur->getId()]);
        $this->assertNotNull($bailleur);

        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('stayOnPage', $response);
        $this->assertArrayHasKey('closeModal', $response);
        $this->assertTrue($response['stayOnPage']);
        $msgFlash = 'Le bailleur ne peut pas être supprimé car il est lié à 1 signalement.';
        $this->assertEquals($msgFlash, $response['flashMessages'][0]['message']);
    }

    public function testBailleurDeleteWithLinkedPartnerKO(): void
    {
        $bailleur = $this->getBailleur('Habitat 44');
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConnection()->update('signalement', ['bailleur_id' => null], ['bailleur_id' => $bailleur->getId()]);
        $route = $this->generateRoute('back_bailleur_delete', ['bailleur' => $bailleur->getId()]);

        $this->client->request('POST', $route.'?_token='.$this->generateCsrfToken($this->client, 'bailleur_delete'));

        $this->assertResponseIsSuccessful();
        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertEquals('Le bailleur ne peut pas être supprimé car il est lié à 1 partenaire.', $response['flashMessages'][0]['message']);
        $this->assertEquals('Habitat 44', $this->getBailleur('Habitat 44')->getName());
    }

    public function testBailleurDeleteWithLinkedSignalementsAndPartnerKO(): void
    {
        $bailleur = $this->getBailleur('Habitat 44');
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $entityManager->getConnection();
        $connection->update('signalement', ['bailleur_id' => null], ['bailleur_id' => $bailleur->getId()]);
        foreach ($connection->fetchFirstColumn('SELECT id FROM signalement ORDER BY id LIMIT 2') as $id) {
            $connection->update('signalement', ['bailleur_id' => $bailleur->getId()], ['id' => $id]);
        }
        $route = $this->generateRoute('back_bailleur_delete', ['bailleur' => $bailleur->getId()]);

        $this->client->request('POST', $route.'?_token='.$this->generateCsrfToken($this->client, 'bailleur_delete'));

        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertEquals('Le bailleur ne peut pas être supprimé car il est lié à 2 signalements et 1 partenaire.', $response['flashMessages'][0]['message']);
    }

    public function testBailleurDeleteOK(): void
    {
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);
        $bailleur = $bailleurRepository->findOneBy(['name' => '3F SUD SA HLM']);

        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->generate('back_bailleur_delete', ['bailleur' => $bailleur->getId()]);

        $csrfToken = $this->generateCsrfToken($this->client, 'bailleur_delete');
        $this->client->request('POST', $route.'?_token='.$csrfToken);

        $bailleur = $bailleurRepository->findOneBy(['id' => $bailleur->getId()]);
        $this->assertNull($bailleur);
    }

    #[DataProvider('provideDeleteButton')]
    public function testBailleurListDeleteButton(string $name, bool $withSignalement, ?string $disabledReason): void
    {
        $bailleur = $this->getBailleur($name);
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $connection = $entityManager->getConnection();
        $connection->update('signalement', ['bailleur_id' => null], ['bailleur_id' => $bailleur->getId()]);
        if ($withSignalement) {
            $connection->update('signalement', ['bailleur_id' => $bailleur->getId()], ['id' => $connection->fetchOne('SELECT MIN(id) FROM signalement')]);
        }
        $entityManager->clear();

        $crawler = $this->client->request('GET', $this->generateRoute('back_bailleur_index'), ['queryName' => $name]);

        $this->assertResponseIsSuccessful();
        $row = $crawler->filter('tr.signalement-row')->reduce(static fn ($row) => $row->filter('td')->eq(1)->text() === $name);
        $this->assertCount(1, $row);
        $this->assertCount(null === $disabledReason ? 1 : 0, $row->filter('button.open-modal-bailleur-delete'));
        $disabledButton = $row->filter('button[disabled]');
        $this->assertCount(null === $disabledReason ? 0 : 1, $disabledButton);
        if (null !== $disabledReason) {
            $this->assertSame('Suppression impossible : le bailleur '.$name.' est lié à '.$disabledReason, $disabledButton->attr('title'));
        }
    }

    public static function provideDeleteButton(): \Generator
    {
        yield 'Aucun lien' => ['3F SUD SA HLM', false, null];
        yield 'Lié à des signalements' => ['3F SUD SA HLM', true, 'des signalements'];
        yield 'Lié à des partenaires' => ['Habitat 44', false, 'des partenaires'];
        yield 'Lié à des signalements et des partenaires' => ['Habitat 44', true, 'des signalements et à des partenaires'];
    }

    public function testBailleurListHasAddButton(): void
    {
        $this->client->request('GET', $this->generateRoute('back_bailleur_index'));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('a[href="'.$this->generateRoute('back_bailleur_new').'"]');
    }

    public function testBailleurNewPage(): void
    {
        $this->client->request('GET', $this->generateRoute('back_bailleur_new'));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Nouveau bailleur');
        $this->assertSelectorExists('input[name="raisonSociale"]');
        $this->assertSelectorExists('input[name="siret"]');
        $this->assertSelectorNotExists('#panel-transfer-signalements-to-bailleur');
    }

    public function testBailleurNewOK(): void
    {
        $territory = $this->getTerritory('44');
        $this->client->request('POST', $this->generateRoute('back_bailleur_new'), [
            '_token' => $this->generateCsrfToken($this->client, 'bailleur_type'),
            'name' => 'Nouveau Bailleur Test',
            'raisonSociale' => 'Nouveau Bailleur Test SA',
            'siret' => '12345678900011',
            'bailleurTerritories' => [$territory->getId()],
        ]);

        $this->assertResponseRedirects($this->generateRoute('back_bailleur_index'), 303);
        $bailleur = $this->getBailleur('Nouveau Bailleur Test');
        $this->assertEquals('Nouveau Bailleur Test SA', $bailleur->getRaisonSociale());
        $this->assertEquals('12345678900011', $bailleur->getSiret());
        $this->assertCount(1, $bailleur->getBailleurTerritories());
        $bailleurTerritory = $bailleur->getBailleurTerritories()->first();
        $this->assertInstanceOf(BailleurTerritory::class, $bailleurTerritory);
        $this->assertSame($territory->getId(), $bailleurTerritory->getTerritory()->getId());
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('provideInvalidBailleurNew')]
    public function testBailleurNewKO(array $params, string $errorMessage): void
    {
        $existingBailleur = $this->getBailleur('ADOMA');
        $existingBailleur->setRaisonSociale('ADOMA SA')->setSiret('11111111100011');
        static::getContainer()->get(EntityManagerInterface::class)->flush();

        $params = array_merge([
            '_token' => $this->generateCsrfToken($this->client, 'bailleur_type'),
            'name' => 'Nouveau Bailleur Test',
            'raisonSociale' => 'Nouveau Bailleur Test SA',
            'siret' => '12345678900011',
            'bailleurTerritories' => [$this->getTerritory('13')->getId()],
        ], $params);
        $this->client->request('POST', $this->generateRoute('back_bailleur_new'), $params);

        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString($errorMessage, $this->client->getCrawler()->filter('main')->text());
        $this->assertNull(static::getContainer()->get(BailleurRepository::class)->findOneBy(['siret' => '12345678900011']));
    }

    public static function provideInvalidBailleurNew(): \Generator
    {
        yield 'Nom manquant' => [['name' => ''], 'Veuillez fournir le nom du bailleur.'];
        yield 'Raison sociale manquante' => [['raisonSociale' => ''], 'Veuillez fournir la raison sociale du bailleur.'];
        yield 'SIRET manquant' => [['siret' => ''], 'Veuillez fournir le SIRET du bailleur.'];
        yield 'SIRET trop court' => [['siret' => '1234567890001'], 'Le SIRET doit contenir 14 chiffres.'];
        yield 'SIRET trop long' => [['siret' => '123456789000111'], 'Le SIRET doit contenir 14 chiffres.'];
        yield 'SIRET non numérique' => [['siret' => '1234567890001A'], 'Le SIRET doit contenir 14 chiffres.'];
        yield 'Territoire manquant' => [['bailleurTerritories' => []], 'Veuillez sélectionner au moins un territoire associé.'];
        yield 'Nom déjà utilisé' => [['name' => 'ADOMA'], 'Un bailleur portant ce nom existe déjà.'];
        yield 'Raison sociale déjà utilisée' => [['raisonSociale' => 'ADOMA SA'], 'Un bailleur avec cette raison sociale existe déjà.'];
        yield 'SIRET déjà utilisé' => [['siret' => '11111111100011', 'name' => 'Autre Bailleur Test'], 'Un bailleur avec ce SIRET existe déjà.'];
    }

    public function testBailleurEditDuplicateSiret(): void
    {
        $existingBailleur = $this->getBailleur('ADOMA');
        $existingBailleur->setSiret('11111111100011');
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $bailleur = $this->getBailleur('13 HABITAT');

        $this->client->request('POST', $this->generateRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]), [
            '_token' => $this->generateCsrfToken($this->client, 'bailleur_type'),
            'name' => '13 HABITAT',
            'raisonSociale' => '13 HABITAT OPH',
            'siret' => '11111111100011',
            'bailleurTerritories' => [$this->getTerritory('13')->getId()],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('Un bailleur avec ce SIRET existe déjà.', $this->client->getCrawler()->filter('main')->text());
    }

    public function testBailleurEditPageWithLinkedSignalementsOnOneTerritory(): void
    {
        $bailleur = $this->getBailleur('13 HABITAT');
        /** @var Signalement $signalement */
        $signalement = $bailleur->getSignalements()->first();

        $crawler = $this->client->request('GET', $this->generateRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', '#'.$signalement->getReference().' (Territoire : Bouches-du-Rhône)');
        $this->assertSelectorExists('#form-transfer-signalements-to-bailleur');
        $this->assertSelectorNotExists('[data-transfer-territory-select]');
        $this->assertSelectorNotExists('[data-transfer-count-territory]');
        $this->assertSelectorTextContains('#form-transfer-signalements-to-bailleur', '1 signalement sera transféré.');

        $options = $crawler->filter('[data-transfer-bailleur-select] option');
        $optionLabels = $options->each(static fn ($option) => $option->text());
        $this->assertContains('3F SUD SA HLM', $optionLabels);
        $this->assertNotContains('13 HABITAT', $optionLabels, 'Le bailleur d\'origine ne doit pas être proposé.');
        $this->assertNotContains('Douarnenez Habitat', $optionLabels, 'Seuls les bailleurs du territoire des signalements sont proposés.');
        foreach ($optionLabels as $label) {
            $this->assertStringStartsNotWith(Bailleur::BAILLEUR_RADIE, $label);
        }
        $territoryId = (string) $this->getTerritory('13')->getId();
        $options->reduce(static fn ($option) => '' !== $option->attr('value'))->each(function ($option) use ($territoryId) {
            $this->assertContains($territoryId, explode(',', (string) $option->attr('data-territory-ids')));
        });
    }

    public function testBailleurEditPageWithoutLinkedSignalements(): void
    {
        $bailleur = $this->getBailleur('3F SUD SA HLM');

        $this->client->request('GET', $this->generateRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Aucun signalement lié à ce bailleur.');
        $this->assertSelectorNotExists('#form-transfer-signalements-to-bailleur');
    }

    public function testBailleurEditPageWithLinkedSignalementsOnSeveralTerritories(): void
    {
        $bailleur = $this->getBailleur('13 HABITAT');
        $this->attachSignalementOfTerritoryToBailleur('30', $bailleur);

        $crawler = $this->client->request('GET', $this->generateRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]));

        $this->assertResponseIsSuccessful();
        $territoryLabels = $crawler->filter('[data-transfer-territory-select] option')->each(static fn ($option) => $option->text());
        $this->assertSame(['Sélectionnez un territoire', '13 - Bouches-du-Rhône', '30 - Gard'], $territoryLabels);
        $bailleurLabels = $crawler->filter('[data-transfer-bailleur-select] option')->each(static fn ($option) => $option->text());
        $this->assertContains('3F SUD SA HLM', $bailleurLabels);
        $this->assertContains('Douarnenez Habitat', $bailleurLabels);
        foreach (['13', '30'] as $zip) {
            $this->assertSelectorTextSame('[data-transfer-count-territory="'.$this->getTerritory($zip)->getId().'"].fr-hidden', '1 signalement sera transféré.');
        }
    }

    public function testTransferSignalementsOK(): void
    {
        $bailleur = $this->getBailleur('13 HABITAT');
        $newBailleur = $this->getBailleur('3F SUD SA HLM');
        /** @var Signalement $signalement */
        $signalement = $bailleur->getSignalements()->first();

        $this->postTransfer($bailleur, ['newBailleur' => $newBailleur->getId()]);

        $this->assertSelectorTextContains('.fr-notice--success', '1 signalement(s) du territoire 13 - Bouches-du-Rhône transféré(s) vers le bailleur 3F SUD SA HLM.');
        $signalement = $this->reloadSignalement($signalement);
        $this->assertSame($newBailleur->getId(), $signalement->getBailleur()->getId());
        $this->assertEquals('3F SUD SA HLM', $signalement->getDenominationProprio());
    }

    public function testTransferSignalementsOnSeveralTerritoriesOK(): void
    {
        $bailleur = $this->getBailleur('13 HABITAT');
        $newBailleur = $this->getBailleur('Douarnenez Habitat');
        // Rattachement avant de charger la collection des signalements du bailleur, pour qu'elle les contienne tous les deux
        $signalement30 = $this->attachSignalementOfTerritoryToBailleur('30', $bailleur);
        /** @var Signalement $signalement13 */
        $signalement13 = $bailleur->getSignalements()->filter(static fn (Signalement $signalement) => $signalement !== $signalement30)->first();

        $this->postTransfer($bailleur, [
            'territory' => $this->getTerritory('30')->getId(),
            'newBailleur' => $newBailleur->getId(),
        ]);

        $this->assertSelectorTextContains('.fr-notice--success', '1 signalement(s) du territoire 30 - Gard transféré(s) vers le bailleur Douarnenez Habitat.');
        $this->assertSame($newBailleur->getId(), $this->reloadSignalement($signalement30)->getBailleur()->getId());
        $this->assertSame($bailleur->getId(), $this->reloadSignalement($signalement13)->getBailleur()->getId(), 'Les signalements des autres territoires ne doivent pas être transférés.');
    }

    public function testBailleurEditPageWithSignalementWithoutAddress(): void
    {
        $bailleur = $this->getBailleur('13 HABITAT');
        $signalement = $this->attachSignalementOfTerritoryToBailleur('30', $bailleur, removeAddress: true);

        $crawler = $this->client->request('GET', $this->generateRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main h3', 'Signalements sans adresse');
        $this->assertSelectorTextContains('main', '#'.$signalement->getReference());
        $this->assertSelectorExists('#form-transfer-signalements-to-bailleur');
        $this->assertSelectorNotExists('[data-transfer-territory-select]');
        $bailleurLabels = $crawler->filter('[data-transfer-bailleur-select] option')->each(static fn ($option) => $option->text());
        $this->assertNotContains('Douarnenez Habitat', $bailleurLabels);
    }

    public function testBailleurEditPageShowsLinkedPartnersWithTerritory(): void
    {
        $bailleur = $this->getBailleur('Habitat 44');

        $this->client->request('GET', $this->generateRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Partner Habitat 44 (Territoire : Loire-Atlantique)');
    }

    #[DataProvider('provideNbLinkedSignalements')]
    public function testBailleurEditPageShowsFirstLinkedSignalements(int $nbSignalements, int $nbHidden): void
    {
        $bailleur = $this->getBailleur('3F SUD SA HLM');
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        /** @var array<int, Signalement> $signalements */
        $signalements = $entityManager->getRepository(Signalement::class)->findBy([], ['id' => 'ASC'], $nbSignalements * 2);
        $this->assertCount($nbSignalements * 2, $signalements);
        // En SQL : les listeners Doctrine ne gèrent pas la mise à jour d'un signalement sans adresse
        foreach ($signalements as $index => $signalement) {
            $data = ['bailleur_id' => $bailleur->getId()];
            if ($index >= $nbSignalements) {
                $data['address_id'] = null;
            }
            $entityManager->getConnection()->update('signalement', $data, ['id' => $signalement->getId()]);
        }
        $entityManager->clear();

        $crawler = $this->client->request('GET', $this->generateRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]));

        $this->assertResponseIsSuccessful();
        foreach (['linked-signalements-more', 'linked-signalements-without-address-more'] as $collapseId) {
            $this->assertCount($nbHidden, $crawler->filter('#'.$collapseId.'.fr-collapse li'));
            $button = $crawler->filter('button[aria-controls="'.$collapseId.'"]');
            $this->assertCount($nbHidden > 0 ? 1 : 0, $button);
            if ($nbHidden > 0) {
                $this->assertStringContainsString('Voir plus ('.$nbHidden.' signalement', $button->text());
            }
        }
    }

    public static function provideNbLinkedSignalements(): \Generator
    {
        yield '5 signalements, pas de bouton' => [5, 0];
        yield '6 signalements' => [6, 1];
        yield '8 signalements' => [8, 3];
    }

    public function testTransferIgnoresSignalementsWithoutAddress(): void
    {
        $bailleur = $this->getBailleur('13 HABITAT');
        $newBailleur = $this->getBailleur('3F SUD SA HLM');
        $signalement = $this->attachSignalementOfTerritoryToBailleur('30', $bailleur, removeAddress: true);

        $this->postTransfer($bailleur, ['newBailleur' => $newBailleur->getId()]);

        $this->assertSelectorTextContains('.fr-notice--success', '1 signalement(s) du territoire 13 - Bouches-du-Rhône transféré(s)');
        $this->assertSame($bailleur->getId(), $this->reloadSignalement($signalement)->getBailleur()->getId());
    }

    public function testBailleurWithOnlySignalementsWithoutAddressCannotTransfer(): void
    {
        $bailleur = $this->getBailleur('3F SUD SA HLM');
        $signalement = $this->attachSignalementOfTerritoryToBailleur('30', $bailleur, removeAddress: true);

        $this->client->request('GET', $this->generateRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main h3', 'Signalements sans adresse');
        $this->assertSelectorNotExists('#form-transfer-signalements-to-bailleur');
        $this->assertSelectorNotExists('[data-panel-open="panel-transfer-signalements-to-bailleur"]');

        $this->postTransfer($bailleur, ['newBailleur' => $this->getBailleur('13 HABITAT')->getId()]);
        $this->assertSelectorTextContains('.fr-notice--alert', 'Le bailleur ne possède aucun signalement à transférer.');
        $this->assertSame($bailleur->getId(), $this->reloadSignalement($signalement)->getBailleur()->getId());
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('provideInvalidTransfer')]
    public function testTransferSignalementsKO(array $params, bool $severalTerritories, ?string $errorMessage): void
    {
        $bailleur = $this->getBailleur('13 HABITAT');
        /** @var Signalement $signalement */
        $signalement = $bailleur->getSignalements()->first();
        if ($severalTerritories) {
            $this->attachSignalementOfTerritoryToBailleur('30', $bailleur);
        }
        $params = array_map(fn (string $value) => match (true) {
            str_starts_with($value, 'bailleur:') => $this->getBailleur(substr($value, 9))->getId(),
            str_starts_with($value, 'territory:') => $this->getTerritory(substr($value, 10))->getId(),
            default => $value,
        }, $params);

        $this->postTransfer($bailleur, $params);

        $this->assertSelectorTextContains('.fr-notice--alert', 'Erreur de transfert');
        if ($errorMessage) {
            $this->assertSelectorTextContains('.fr-notice--alert', $errorMessage);
        }
        $this->assertSame($bailleur->getId(), $this->reloadSignalement($signalement)->getBailleur()->getId());
    }

    public static function provideInvalidTransfer(): \Generator
    {
        yield 'Aucun bailleur sélectionné' => [['newBailleur' => ''], false, 'Veuillez sélectionner le nouveau bailleur.'];
        yield 'Bailleur d\'origine' => [['newBailleur' => 'bailleur:13 HABITAT'], false, null];
        yield 'Bailleur radié' => [['newBailleur' => 'bailleur:[Radié(e)] S.A. FIAC'], false, null];
        yield 'Bailleur hors territoire' => [['newBailleur' => 'bailleur:Douarnenez Habitat'], false, null];
        yield 'Plusieurs territoires, territoire non sélectionné' => [['newBailleur' => 'bailleur:3F SUD SA HLM'], true, 'Veuillez sélectionner le territoire.'];
        yield 'Plusieurs territoires, bailleur absent du territoire' => [
            ['territory' => 'territory:30', 'newBailleur' => 'bailleur:3F SUD SA HLM'],
            true,
            'Le bailleur sélectionné n\'est pas présent sur le territoire 30 - Gard.',
        ];
        yield 'Plusieurs territoires, territoire sans signalement du bailleur' => [
            ['territory' => 'territory:44', 'newBailleur' => 'bailleur:3F SUD SA HLM'],
            true,
            null,
        ];
    }

    public function testTransferSignalementsWithInvalidCsrfToken(): void
    {
        $bailleur = $this->getBailleur('13 HABITAT');
        /** @var Signalement $signalement */
        $signalement = $bailleur->getSignalements()->first();

        $this->postTransfer($bailleur, ['newBailleur' => $this->getBailleur('3F SUD SA HLM')->getId()], 'invalid-token');

        $this->assertSelectorTextContains('.fr-notice--alert', 'Erreur de transfert');
        $this->assertSame($bailleur->getId(), $this->reloadSignalement($signalement)->getBailleur()->getId());
    }

    public function testTransferSignalementsFromBailleurWithoutSignalement(): void
    {
        $bailleur = $this->getBailleur('3F SUD SA HLM');

        $this->postTransfer($bailleur, ['newBailleur' => $this->getBailleur('13 HABITAT')->getId()]);

        $this->assertSelectorTextContains('.fr-notice--alert', 'Le bailleur ne possède aucun signalement à transférer.');
    }

    /**
     * @param array<string, mixed> $params
     */
    private function postTransfer(Bailleur $bailleur, array $params, ?string $csrfToken = null): void
    {
        $params['_token'] = $csrfToken ?? $this->generateCsrfToken($this->client, 'transfer_signalements_to_bailleur_type');
        $this->client->request('POST', $this->generateRoute('back_transfer_signalements_to_bailleur', ['bailleur' => $bailleur->getId()]), $params);

        $this->assertResponseRedirects($this->generateRoute('back_bailleur_edit', ['bailleur' => $bailleur->getId()]));
        $this->client->followRedirect();
    }

    private function attachSignalementOfTerritoryToBailleur(string $zip, Bailleur $bailleur, bool $removeAddress = false): Signalement
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        /** @var Signalement $signalement */
        $signalement = $entityManager->createQueryBuilder()
            ->select('s')
            ->from(Signalement::class, 's')
            ->innerJoin('s.address', 'a')
            ->innerJoin('a.territory', 't')
            ->where('t.zip = :zip')
            ->setParameter('zip', $zip)
            ->orderBy('s.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getSingleResult();
        $signalement->setBailleur($bailleur);
        $entityManager->flush();
        if ($removeAddress) {
            // En SQL : les listeners Doctrine ne gèrent pas la mise à jour d'un signalement sans adresse
            $entityManager->getConnection()->update('signalement', ['address_id' => null], ['id' => $signalement->getId()]);
            $entityManager->refresh($signalement);
        }

        return $signalement;
    }

    private function reloadSignalement(Signalement $signalement): Signalement
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        /** @var Signalement $reloaded */
        $reloaded = $entityManager->find(Signalement::class, $signalement->getId());

        return $reloaded;
    }

    private function getBailleur(string $name): Bailleur
    {
        /** @var BailleurRepository $bailleurRepository */
        $bailleurRepository = static::getContainer()->get(BailleurRepository::class);
        /** @var Bailleur $bailleur */
        $bailleur = $bailleurRepository->findOneBy(['name' => $name]);

        return $bailleur;
    }

    private function getTerritory(string $zip): Territory
    {
        /** @var TerritoryRepository $territoryRepository */
        $territoryRepository = static::getContainer()->get(TerritoryRepository::class);
        /** @var Territory $territory */
        $territory = $territoryRepository->findOneBy(['zip' => $zip]);

        return $territory;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function generateRoute(string $name, array $parameters = []): string
    {
        /** @var RouterInterface $router */
        $router = static::getContainer()->get(RouterInterface::class);

        return $router->generate($name, $parameters);
    }
}
