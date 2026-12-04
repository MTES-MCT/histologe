<?php

namespace App\Tests\Unit\Form;

use App\Form\Type\PhoneType;
use libphonenumber\PhoneNumberUtil;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\Test\TypeTestCase;

#[AllowMockObjectsWithoutExpectations]
class PhoneTypeTest extends TypeTestCase
{
    public function testAllSupportedRegionsAreListed(): void
    {
        $countryCodes = $this->factory->create(PhoneType::class)->createView()->vars['countryCodes'];

        $this->assertEqualsCanonicalizing(
            PhoneNumberUtil::getInstance()->getSupportedRegions(),
            array_keys($countryCodes)
        );
        $this->assertSame('+262', $countryCodes['RE']['code']);
        $this->assertSame('+262', $countryCodes['YT']['code']);
    }

    #[DataProvider('providePhoneNumbers')]
    public function testSelectedRegion(?string $phoneNumber, string $expectedRegion, string $expectedInput): void
    {
        $view = $this->factory->create(PhoneType::class, $phoneNumber)->createView();

        $this->assertSame($expectedRegion, $view->vars['selectedRegion']);
        $this->assertSame($expectedInput, $view->vars['inputNumber']);
    }

    public static function providePhoneNumbers(): \Generator
    {
        yield 'Aucun numéro' => [null, 'FR', ''];
        yield 'France' => ['+33702030405', 'FR', '0702030405'];
        yield 'La Réunion' => ['+262692123456', 'RE', '0692123456'];
        yield 'Mayotte' => ['+262639012345', 'YT', '0639012345'];
        yield 'Région indéterminée, région principale de l\'indicatif' => ['+262111111111', 'RE', '0111111111'];
    }
}
