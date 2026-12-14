<?php

namespace App\Tests\Unit\Security\Voter;

use App\Entity\Signalement;
use App\Entity\User;
use App\Security\Voter\SignalementVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class SignalementVoterTest extends TestCase
{
    #[DataProvider('provideInviteTiersAidant')]
    public function testInviteTiersAidant(bool $isNotOccupant, ?string $mailDeclarant, string $role, int $expected): void
    {
        $signalement = (new Signalement())
            ->setIsNotOccupant($isNotOccupant)
            ->setMailDeclarant($mailDeclarant);

        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn (string $attribute) => $attribute === $role);
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn((new User())->setRoles([$role]));

        $result = (new SignalementVoter($security))->vote($token, $signalement, [SignalementVoter::SIGN_INVITE_TIERS_AIDANT]);

        $this->assertSame($expected, $result);
    }

    public static function provideInviteTiersAidant(): \Generator
    {
        // Le vote ne dépend que de l'état du signalement, pas du rôle de l'utilisateur
        yield 'Occupant sans tiers - super admin' => [false, null, User::ROLE_ADMIN, VoterInterface::ACCESS_GRANTED];
        yield 'Occupant sans tiers - agent partenaire' => [false, null, User::ROLE_USER_PARTNER, VoterInterface::ACCESS_GRANTED];
        yield 'Occupant avec un e-mail vide' => [false, '', User::ROLE_USER_PARTNER, VoterInterface::ACCESS_GRANTED];
        yield 'Occupant avec un tiers aidant' => [false, 'aidant@example.com', User::ROLE_ADMIN, VoterInterface::ACCESS_DENIED];
        yield 'Tiers déclarant' => [true, 'tiers@example.com', User::ROLE_ADMIN, VoterInterface::ACCESS_DENIED];
        yield 'Tiers déclarant sans e-mail' => [true, null, User::ROLE_ADMIN, VoterInterface::ACCESS_DENIED];
    }
}
