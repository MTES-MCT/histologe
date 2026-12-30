<?php

namespace App\Tests\Unit\Security\Voter;

use App\Entity\Enum\ProfileDeclarant;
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
    public function testInviteTiersAidant(ProfileDeclarant $profileDeclarant, ?string $mailDeclarant, string $role, int $expected): void
    {
        $signalement = (new Signalement())
            ->setProfileDeclarant($profileDeclarant)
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
        yield 'Occupant sans tiers - super admin' => [ProfileDeclarant::LOCATAIRE, null, User::ROLE_ADMIN, VoterInterface::ACCESS_GRANTED];
        yield 'Occupant sans tiers - agent partenaire' => [ProfileDeclarant::LOCATAIRE, null, User::ROLE_USER_PARTNER, VoterInterface::ACCESS_GRANTED];
        yield 'Occupant bailleur sans tiers' => [ProfileDeclarant::BAILLEUR_OCCUPANT, null, User::ROLE_USER_PARTNER, VoterInterface::ACCESS_GRANTED];
        yield 'Occupant avec un e-mail vide' => [ProfileDeclarant::LOCATAIRE, '', User::ROLE_USER_PARTNER, VoterInterface::ACCESS_GRANTED];
        yield 'Occupant avec un tiers aidant' => [ProfileDeclarant::LOCATAIRE, 'aidant@example.com', User::ROLE_ADMIN, VoterInterface::ACCESS_DENIED];
        yield 'Tiers déclarant' => [ProfileDeclarant::TIERS_PARTICULIER, 'tiers@example.com', User::ROLE_ADMIN, VoterInterface::ACCESS_DENIED];
        yield 'Tiers déclarant sans e-mail' => [ProfileDeclarant::TIERS_PARTICULIER, null, User::ROLE_ADMIN, VoterInterface::ACCESS_DENIED];
        yield 'Service de secours déclarant' => [ProfileDeclarant::SERVICE_SECOURS, 'sdis@example.com', User::ROLE_ADMIN, VoterInterface::ACCESS_DENIED];
    }
}
