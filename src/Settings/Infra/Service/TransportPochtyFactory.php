<?php

declare(strict_types=1);

namespace App\Settings\Infra\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Единственная точка сборки SMTP-транспорта из DSN.
 *
 * DSN содержит открытый пароль SMTP, поэтому ошибки разбора не должны
 * пробрасывать ни исходное сообщение, ни сам DSN: наружу отдаётся только
 * стабильный ключ, а причина остаётся в `previous`.
 *
 * Используется сервис `mailer.transport_factory`, а НЕ статический
 * `Transport::fromDsn()`: фабрики framework-сервиса сконфигурированы с
 * `event_dispatcher`/логгером, поэтому построенный транспорт диспатчит
 * `MessageEvent`, и `TemplatedEmail` корректно рендерится `BodyRenderer`.
 * Без dispatcher'а письма без явного `text()`/`html()` падают с
 * `LogicException("A message must have a text or an HTML part or attachments.")`.
 */
final class TransportPochtyFactory implements SozdatelTransportaPochty
{
    public function __construct(
        #[Autowire(service: 'mailer.transport_factory')]
        private readonly Transport $transportFactory,
    ) {
    }

    public function create(string $dsn): TransportInterface
    {
        try {
            return $this->transportFactory->fromString($dsn);
        } catch (\Throwable $exception) {
            throw new \DomainException('mail_settings.invalid_dsn', 0, $exception);
        }
    }
}
