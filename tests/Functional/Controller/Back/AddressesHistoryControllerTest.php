<?php

namespace App\Tests\Functional\Controller\Back;

use App\Entity\Zone;
use App\Repository\Query\Address\AddressesHistoryQuery;
use App\Repository\UserRepository;
use App\Repository\ZoneRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class AddressesHistoryControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        // La fonctionnalité est désactivée par défaut
        $_ENV['FEATURE_HISTO_ADDRESS'] = $_SERVER['FEATURE_HISTO_ADDRESS'] = '1';
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        unset($_ENV['FEATURE_HISTO_ADDRESS'], $_SERVER['FEATURE_HISTO_ADDRESS']);
        parent::tearDown();
    }

    #[DataProvider('provideAuthorizedUsers')]
    public function testZoneAddressesForAuthorizedUser(string $email): void
    {
        $zone = $this->getZone('StMars');
        $this->loginAndRequestZoneAddresses($email, $zone);

        $this->assertResponseIsSuccessful();
        /** @var array{addressIds: array<int, int>} $response */
        $response = json_decode((string) $this->client->getResponse()->getContent(), true);

        /** @var AddressesHistoryQuery $addressesHistoryQuery */
        $addressesHistoryQuery = static::getContainer()->get(AddressesHistoryQuery::class);
        $expected = $addressesHistoryQuery->findAddressIdsInZone((int) $zone->getId());
        $this->assertNotEmpty($expected, 'La zone doit contenir des adresses dans les fixtures');
        $this->assertEqualsCanonicalizing($expected, $response['addressIds']);
    }

    public static function provideAuthorizedUsers(): \Generator
    {
        yield 'Super admin' => ['admin-01@signal-logement.fr'];
        yield 'RT du territoire de la zone' => ['admin-territoire-44-01@signal-logement.fr'];
    }

    public function testZoneAddressesForbiddenForOtherTerritory(): void
    {
        $this->loginAndRequestZoneAddresses('admin-territoire-13-01@signal-logement.fr', $this->getZone('StMars'));

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    private function getZone(string $name): Zone
    {
        /** @var ZoneRepository $zoneRepository */
        $zoneRepository = static::getContainer()->get(ZoneRepository::class);
        $zone = $zoneRepository->findOneBy(['name' => $name]);
        $this->assertNotNull($zone);

        return $zone;
    }

    private function loginAndRequestZoneAddresses(string $email, Zone $zone): void
    {
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);
        $this->client->loginUser($userRepository->findOneBy(['email' => $email]));

        $url = static::getContainer()->get('router')->generate('back_addresses_history_zone_addresses', ['zone' => $zone->getId()]);
        $this->client->request('GET', $url);
    }
}
