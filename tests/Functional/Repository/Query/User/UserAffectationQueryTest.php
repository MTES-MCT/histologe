<?php

namespace App\Tests\Functional\Repository\Query\User;

use App\Repository\Query\User\UserAffectationQuery;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class UserAffectationQueryTest extends KernelTestCase
{
    public function testFindInactiveUserWithNbAffectations(): void
    {
        /** @var UserAffectationQuery $userAffectationQuery */
        $userAffectationQuery = static::getContainer()->get(UserAffectationQuery::class);

        $users = $userAffectationQuery->findInactiveWithNbAffectationPending();

        $this->assertCount(11, $users);

        $nbSignalementsByEmail = array_column($users, 'nb_signalements', 'email');
        $expected = [
            'user-13-14@signal-logement.fr' => 1,
            'user-13-04@signal-logement.fr' => 0,
            'user-01-02@signal-logement.fr' => 0,
            'user-01-04@signal-logement.fr' => 0,
            'user-01-05@signal-logement.fr' => 0,
            'user-13-03@signal-logement.fr' => 0,
            'user-13-11@signal-logement.fr' => 0,
            'user-13-13@signal-logement.fr' => 0,
            'user-2A-01@signal-logement.fr' => 0,
            'user-63-02@signal-logement.fr' => 0,
            'user-63-04@signal-logement.fr' => 0,
        ];
        ksort($expected);
        ksort($nbSignalementsByEmail);

        $this->assertSame($expected, $nbSignalementsByEmail);
    }
}
