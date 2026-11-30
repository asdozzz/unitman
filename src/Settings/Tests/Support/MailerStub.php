<?php

declare(strict_types=1);

namespace App\Settings\Tests\Support;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

final class MailerStub implements MailerInterface
{
    /**
     * @var list<RawMessage>
     */
    public array $sent = [];

    public ?\Throwable $error = null;

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        if ($this->error !== null) {
            throw $this->error;
        }

        $this->sent[] = $message;
    }
}
