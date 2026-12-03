<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Enum\RelanceContext;
use App\Entity\Enum\RelanceType;
use App\Entity\Signalement;
use App\Entity\SignalementRelanceState;
use PHPUnit\Framework\TestCase;

class SignalementRelanceStateTest extends TestCase
{
    public function testConstructorKeepsSignalementAndType(): void
    {
        $types = RelanceType::cases();
        $this->assertNotEmpty($types);

        foreach ($types as $type) {
            $signalement = new Signalement();
            $state = new SignalementRelanceState($signalement, $type);

            $this->assertNull($state->getId());
            $this->assertSame($signalement, $state->getSignalement());
            $this->assertSame(RelanceContext::FEEDBACK_USAGER, $state->getRelanceContext());
            $this->assertSame($type, $state->getNextRelanceType());
            $this->assertNull($state->getNextRelanceAt());
            $this->assertNull($state->getLastRelanceAt());
            $this->assertNull($state->getLastRelanceType());
        }
    }

    public function testSettersUpdateTypeAndNullableDates(): void
    {
        $state = new SignalementRelanceState(new Signalement(), RelanceType::RELANCE_1);
        $next = new \DateTimeImmutable('2026-03-20 12:30:00');
        $last = new \DateTimeImmutable('2026-02-18 10:15:00');

        $this->assertSame($state, $state->setNextRelanceType(RelanceType::RELANCE_2));
        $this->assertSame($state, $state->setNextRelanceAt($next));
        $this->assertSame($state, $state->setLastRelanceAt($last));
        $this->assertSame($state, $state->setLastRelanceType(RelanceType::RELANCE_1));
        $this->assertSame(RelanceType::RELANCE_2, $state->getNextRelanceType());
        $this->assertSame($next, $state->getNextRelanceAt());
        $this->assertSame($last, $state->getLastRelanceAt());
        $this->assertSame(RelanceType::RELANCE_1, $state->getLastRelanceType());

        $state->setNextRelanceAt(null)->setLastRelanceAt(null)->setLastRelanceType(null);
        $this->assertNull($state->getNextRelanceAt());
        $this->assertNull($state->getLastRelanceAt());
        $this->assertNull($state->getLastRelanceType());
    }
}
