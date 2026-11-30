<?php

declare(strict_types=1);

namespace App\Settings\Tests\Support;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Записывающий транспорт для тестов: сохраняет отправленные письма и никогда
 * не открывает сетевых соединений.
 */
final class RecordingTransport implements TransportInterface
{
    /**
     * @var list<RawMessage>
     */
    public array $sent = [];

    public int $sendCount = 0;

    public function __construct(private readonly string $name = 'fake')
    {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $this->sent[] = $message;
        $this->sendCount++;

        return null;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
