<?php

declare(strict_types=1);

namespace App\Settings\Tests\Support;

use App\Settings\Infra\Service\SozdatelTransportaPochty;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Фейковая фабрика транспорта для API-тестов: запоминает DSN, но возвращает
 * записывающий транспорт вместо реального SMTP. Гарантирует отсутствие сети.
 */
final class FakeSozdatelTransportaPochty implements SozdatelTransportaPochty
{
    /**
     * @var list<string>
     */
    public array $dsns = [];

    /**
     * @var list<RecordingTransport>
     */
    public array $created = [];

    public int $createCount = 0;

    public function create(string $dsn): TransportInterface
    {
        $this->createCount++;
        $this->dsns[] = $dsn;

        $transport = new RecordingTransport('fake-db');
        $this->created[] = $transport;

        return $transport;
    }
}
