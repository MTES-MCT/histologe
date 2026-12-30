<?php

namespace App\Tests\Unit\Service\Commune;

use App\Entity\Address;
use App\Entity\Commune;
use App\Repository\AddressRepository;
use App\Service\Commune\CommuneRenamer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CommuneRenamerTest extends TestCase
{
    private MockObject&AddressRepository $addressRepository;
    private CommuneRenamer $communeRenamer;

    protected function setUp(): void
    {
        $this->addressRepository = $this->createMock(AddressRepository::class);
        $this->communeRenamer = new CommuneRenamer($this->addressRepository);
    }

    private function createCommune(string $nom, string $codeInsee): Commune
    {
        return (new Commune())->setNom($nom)->setCodeInsee($codeInsee)->setCodePostal('27600');
    }

    private function createAddress(string $city): Address
    {
        return (new Address())->setCity($city)->setCityCode('27022');
    }

    public function testRenameUpdatesAddressesWithOldName(): void
    {
        $commune = $this->createCommune('Val d\'Hazey (Le)', '27022');
        $address = $this->createAddress('Val d\'Hazey (Le)');

        $this->addressRepository
            ->expects($this->once())
            ->method('findBy')
            ->with(['cityCode' => '27022', 'city' => 'Val d\'Hazey (Le)'])
            ->willReturn([$address]);

        $nbUpdated = $this->communeRenamer->rename($commune, 'Le Val d\'Hazey');

        $this->assertSame('Le Val d\'Hazey', $commune->getNom(true));
        $this->assertSame('Le Val d\'Hazey', $address->getCity());
        $this->assertSame(1, $nbUpdated);
    }

    public function testRenameDoesNotCountAddressesAlreadyUpdated(): void
    {
        // Seconde commune (autre code postal) du même code INSEE : l'adresse est déjà à jour en mémoire
        $commune = $this->createCommune('Val d\'Hazey (Le)', '27022');
        $address = $this->createAddress('Le Val d\'Hazey');

        $this->addressRepository->method('findBy')->willReturn([$address]);

        $this->assertSame(0, $this->communeRenamer->rename($commune, 'Le Val d\'Hazey'));
    }

    public function testRenameWithAllModeUsesInconsistentAddresses(): void
    {
        $commune = $this->createCommune('Val d\'Hazey (Le)', '27022');
        $address = $this->createAddress('Aubevoye');

        $this->addressRepository->expects($this->never())->method('findBy');
        $this->addressRepository
            ->expects($this->once())
            ->method('findWithInconsistentCommuneName')
            ->with($commune)
            ->willReturn([$address]);

        $nbUpdated = $this->communeRenamer->rename($commune, 'Le Val d\'Hazey', CommuneRenamer::ADDRESSES_ALL);

        $this->assertSame('Le Val d\'Hazey', $address->getCity());
        $this->assertSame(1, $nbUpdated);
    }

    public function testRenameWithNoneModeDoesNotUpdateAddresses(): void
    {
        $commune = $this->createCommune('Val d\'Hazey (Le)', '27022');

        $this->addressRepository->expects($this->never())->method('findBy');
        $this->addressRepository->expects($this->never())->method('findWithInconsistentCommuneName');

        $nbUpdated = $this->communeRenamer->rename($commune, 'Le Val d\'Hazey', CommuneRenamer::ADDRESSES_NONE);

        $this->assertSame('Le Val d\'Hazey', $commune->getNom(true));
        $this->assertSame(0, $nbUpdated);
    }

    public function testRenameDoesNothingIfSameName(): void
    {
        $commune = $this->createCommune('Le Val d\'Hazey', '27022');

        $this->addressRepository->expects($this->never())->method('findBy');

        $this->assertSame(0, $this->communeRenamer->rename($commune, 'Le Val d\'Hazey'));
    }
}
