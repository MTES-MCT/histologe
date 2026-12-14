<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Enum\ProfileDeclarant;
use App\Entity\Enum\ProfileOccupant;
use App\Entity\Enum\Qualification;
use App\Entity\Signalement;
use App\Entity\SignalementDraft;
use App\Entity\SignalementQualification;
use App\Repository\SignalementRepository;
use App\Tests\FixturesHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class SignalementTest extends KernelTestCase
{
    use FixturesHelper;

    public function testSignalementHasRSD(): void
    {
        $signalement = $this->getSignalement($this->getTerritory('Pas-de-calais', '62'));
        $signalement
            ->addSignalementQualification((new SignalementQualification())->setQualification(
                Qualification::NON_DECENCE
            ))
            ->addSignalementQualification((new SignalementQualification())->setQualification(
                Qualification::RSD
            ))
            ->addSignalementQualification((new SignalementQualification())->setQualification(
                Qualification::NON_DECENCE_ENERGETIQUE
            ));

        $this->assertTrue($signalement->hasQualificaton(Qualification::RSD));
    }

    public function testSignalementHasNotRSD(): void
    {
        $signalement = $this->getSignalement($this->getTerritory('Pas-de-calais', '62'));
        $signalement
            ->addSignalementQualification((new SignalementQualification())->setQualification(
                Qualification::NON_DECENCE
            ))
            ->addSignalementQualification((new SignalementQualification())->setQualification(
                Qualification::NON_DECENCE
            ))
            ->addSignalementQualification((new SignalementQualification())->setQualification(
                Qualification::NON_DECENCE_ENERGETIQUE
            ));

        $this->assertFalse($signalement->hasQualificaton(Qualification::RSD));
    }

    public function testGetProfileDeclarant(): void
    {
        $signalement = $this->getSignalement(
            territory: $this->getTerritory('Pas-de-calais', '62'),
            profileDeclarant: ProfileDeclarant::LOCATAIRE
        );
        $this->assertEquals(ProfileDeclarant::LOCATAIRE, $signalement->getProfileDeclarant());
    }

    #[DataProvider('provideProfile')]
    public function testSetProfileDeclarantFromDraft(ProfileDeclarant $profileDeclarant): void
    {
        $signalement = new Signalement();
        $signalement->setCreatedFrom(new SignalementDraft());
        $signalement->setProfileDeclarant($profileDeclarant);

        $this->assertEquals($profileDeclarant, $signalement->getProfileDeclarant());
    }

    public static function provideProfile(): \Generator
    {
        yield 'TIERS_PRO' => [ProfileDeclarant::TIERS_PRO];
        yield 'BAILLEUR' => [ProfileDeclarant::BAILLEUR];
        yield 'TIERS_PARTICULIER' => [ProfileDeclarant::TIERS_PARTICULIER];
        yield 'BAILLEUR_OCCUPANT' => [ProfileDeclarant::BAILLEUR_OCCUPANT];
        yield 'SERVICE_SECOURS' => [ProfileDeclarant::SERVICE_SECOURS];
        yield 'LOCATAIRE' => [ProfileDeclarant::LOCATAIRE];
    }

    public function testSetProfileOccupantFromDraft(): void
    {
        $signalement = new Signalement();
        $signalement->setCreatedFrom(new SignalementDraft());
        $signalement->setProfileOccupant(ProfileOccupant::LOCATAIRE);

        $this->assertEquals(ProfileOccupant::LOCATAIRE, $signalement->getProfileOccupant());
    }

    public function testHasNoSuiviUsagerPostCloture(): void
    {
        $signalement = $this->getSignalement($this->getTerritory('Pas-de-calais', '62'));
        $this->assertFalse($signalement->hasSuiviUsagerPostCloture());
    }

    public function testHasSuiviUsagerPostCloture(): void
    {
        /** @var SignalementRepository $signalementRepository */
        $signalementRepository = static::getContainer()->get(SignalementRepository::class);
        $signalement = $signalementRepository->findOneBy(['reference' => '2022-2']);
        $this->assertTrue($signalement->hasSuiviUsagerPostCloture());
    }

    public function testRemoveSignalementQualificationDoesNotThrowTypeError(): void
    {
        $signalement = $this->getSignalement($this->getTerritory('Pas-de-calais', '62'));
        $qualification = (new SignalementQualification())->setQualification(Qualification::SUROCCUPATION);
        $signalement->addSignalementQualification($qualification);

        $this->assertCount(1, $signalement->getSignalementQualifications());

        $signalement->removeSignalementQualification($qualification);

        $this->assertCount(0, $signalement->getSignalementQualifications());
    }

    #[DataProvider('provideHasTiersAidant')]
    public function testHasTiersAidant(bool $isNotOccupant, ProfileDeclarant $profileDeclarant, ?string $mailDeclarant, bool $expected): void
    {
        $signalement = (new Signalement())
            ->setIsNotOccupant($isNotOccupant)
            ->setProfileDeclarant($profileDeclarant)
            ->setMailDeclarant($mailDeclarant);

        $this->assertSame($expected, $signalement->hasTiersAidant());
    }

    public static function provideHasTiersAidant(): \Generator
    {
        yield 'Occupant locataire avec un tiers aidant' => [false, ProfileDeclarant::LOCATAIRE, 'aidant@example.com', true];
        yield 'Occupant bailleur avec un tiers aidant' => [false, ProfileDeclarant::BAILLEUR_OCCUPANT, 'aidant@example.com', true];
        yield 'Occupant sans tiers' => [false, ProfileDeclarant::LOCATAIRE, null, false];
        yield 'Occupant avec un e-mail vide' => [false, ProfileDeclarant::LOCATAIRE, '', false];
        yield 'Tiers particulier déclarant' => [true, ProfileDeclarant::TIERS_PARTICULIER, 'tiers@example.com', false];
        // Signalements V1 : isNotOccupant à 1 alors que le profil est resté LOCATAIRE
        yield 'Tiers déclarant V1 avec profil locataire' => [true, ProfileDeclarant::LOCATAIRE, 'tiers@example.com', false];
    }
}
