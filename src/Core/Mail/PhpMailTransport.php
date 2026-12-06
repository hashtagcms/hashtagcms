<?php

namespace HashtagCms\Core\Mail;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\NativeTransportFactory;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * The "mail" mailer: sends the way PHP's mail() does, through the server's sendmail_path from php.ini (on
 * Windows, php.ini's SMTP and smtp_port). Symfony's native transport does the sending.
 *
 * Built on the first send, not when the mailer is made, so a server without sendmail fails only that send (and a
 * failover mailer can still use SMTP) instead of breaking every mailer at start.
 */
final class PhpMailTransport implements TransportInterface
{
    private ?TransportInterface $transport = null;

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $this->transport ??= (new NativeTransportFactory())->create(new Dsn('native', 'default'));

        return $this->transport->send($message, $envelope);
    }

    public function __toString(): string
    {
        return 'mail://default';
    }
}
