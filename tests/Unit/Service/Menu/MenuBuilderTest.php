<?php

namespace App\Tests\Unit\Service\Menu;

use App\Entity\User;
use App\Service\Menu\MenuBuilder;
use App\Tests\FixturesHelper;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;

class MenuBuilderTest extends KernelTestCase
{
    use FixturesHelper;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testBuild(): void
    {
        $user = $this->getUser([User::ROLE_ADMIN]);
        /** @var Stub&Security $security */
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);

        $menuBuilder = new MenuBuilder($security, true, true);
        $this->assertCount(7, $menuBuilder->build()->getChildren());
        $this->assertEquals('Tableau de bord', $menuBuilder->build()->getChildren()[0]->getLabel());
        $this->assertEquals('Signalements', $menuBuilder->build()->getChildren()[1]->getLabel());
        $this->assertEquals('Calendrier', $menuBuilder->build()->getChildren()[2]->getLabel());
        $this->assertEquals('Données chiffrées', $menuBuilder->build()->getChildren()[3]->getLabel());
        $this->assertEquals('Mes outils', $menuBuilder->build()->getChildren()[4]->getLabel());
        $this->assertEquals('Best of', $menuBuilder->build()->getChildren()[5]->getLabel());
        $this->assertEquals('Maxi Best of', $menuBuilder->build()->getChildren()[6]->getLabel());
        $this->assertEquals('État des services', $menuBuilder->build()->getChildren()[6]->getChildren()[8]->getLabel());
    }
}
