<?php

namespace App\Tests\Unit\EventListener;

use App\Dto\Command\CommandContext;
use App\EventListener\ConsoleCommandListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

class ConsoleCommandListenerTest extends TestCase
{
    public function testRecordsCommandName(): void
    {
        $context = new CommandContext();
        $event = new ConsoleCommandEvent(new Command('app:test'), new ArrayInput([]), new NullOutput());

        (new ConsoleCommandListener($context))->onConsoleCommand($event);

        self::assertSame('app:test', $context->getCommandName());
    }

    public function testIgnoresMissingCommandOrName(): void
    {
        $context = new CommandContext('app:previous');
        $listener = new ConsoleCommandListener($context);

        foreach ([null, new Command()] as $command) {
            $listener->onConsoleCommand(new ConsoleCommandEvent($command, new ArrayInput([]), new NullOutput()));
            self::assertSame('app:previous', $context->getCommandName());
        }
    }
}
