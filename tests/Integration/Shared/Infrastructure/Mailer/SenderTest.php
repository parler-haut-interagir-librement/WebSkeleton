<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Mailer;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * The sender of the site, framework.mailer.headers.From in config/packages/mailer.yaml, read from MAILER_FROM: a
 * message that names no sender goes out from it, a message that names its own keeps it. The messages go through
 * mailer.transports, as those of phil/contact-form-bundle do: the header comes from the MessageEvent of the transport.
 */
#[CoversNothing]
final class SenderTest extends KernelTestCase
{
    public function testAMessageWithoutSenderGoesOutFromMailerFrom(): void
    {
        $this->transports()->send(new Email()->to('ada@example.com')->subject('Hello')->text('Hello.'));

        self::assertEmailCount(1);
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertSame(
            [$this->mailerFrom()],
            array_map(static fn (Address $address): string => $address->getAddress(), $message->getFrom()),
        );
    }

    public function testAMessageThatNamesItsSenderKeepsIt(): void
    {
        $this->transports()->send(
            new Email()->from('contact@example.com')->to('ada@example.com')->subject('Hello')->text('Hello.'),
        );

        self::assertEmailCount(1);
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertSame(
            ['contact@example.com'],
            array_map(static fn (Address $address): string => $address->getAddress(), $message->getFrom()),
        );
    }

    private function transports(): TransportInterface
    {
        $transports = self::getContainer()->get('mailer.transports');
        self::assertInstanceOf(TransportInterface::class, $transports);

        return $transports;
    }

    private function mailerFrom(): string
    {
        $from = $_SERVER['MAILER_FROM'] ?? $_ENV['MAILER_FROM'] ?? null;
        self::assertIsString($from);
        self::assertNotSame('', $from);

        return $from;
    }
}
