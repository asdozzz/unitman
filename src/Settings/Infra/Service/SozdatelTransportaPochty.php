<?php

declare(strict_types=1);

namespace App\Settings\Infra\Service;

use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Инъектируемая абстракция над `Transport::fromDsn()`.
 *
 * Нужна, чтобы декоратор транспорта можно было тестировать без реальных
 * сетевых транспортов: тесты подменяют фабрику фейком.
 */
interface SozdatelTransportaPochty
{
    /**
     * @throws \DomainException `mail_settings.invalid_dsn` без раскрытия DSN
     */
    public function create(string $dsn): TransportInterface;
}
