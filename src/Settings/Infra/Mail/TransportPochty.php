<?php

declare(strict_types=1);

namespace App\Settings\Infra\Mail;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Port\UmeetShifrovatParolPochty;
use App\Settings\Business\Utils\DeystvuyushchieNastroikiPochti;
use App\Settings\Business\Utils\PostroitelDsnPochty;
use App\Settings\Infra\Service\SozdatelTransportaPochty;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\RawMessage;

/**
 * Декоратор `mailer.transports`: применяет SMTP-настройки из БД.
 *
 * Рендеринг `TemplatedEmail` выполняется до `TransportInterface::send()`
 * (Twig-рендерер — слушатель событий mailer), поэтому декорируется именно
 * транспорт, а не `mailer.mailer` и не диспетчер событий.
 *
 * Семантика отправки:
 *  1. Явный заголовок `X-Transport` -> внутренний `mailer.transports`
 *     без изменений (сохраняется штатная маршрутизация Symfony).
 *  2. БД авторитетна (строка есть, включена и структурно полна) ->
 *     расшифрованный пароль, DSN из `PostroitelDsnPochty`, транспорт из
 *     фабрики; построенный транспорт кэшируется по `updated_at`.
 *  3. Иначе -> внутренний транспорт (`MAILER_DSN`, включая `null://null`).
 *
 * Ошибки расшифровки/сборки DSN при авторитетной БД не приводят к тихому
 * fallback: наружу летит санитизированный `TransportException` без DSN,
 * логина, пароля, шифротекста и ключевого материала. Исходная причина
 * сохраняется только в `previous`.
 */
#[AsDecorator('mailer.transports')]
final class TransportPochty implements TransportInterface
{
    private ?int $cachedUpdatedAt = null;

    private ?TransportInterface $cachedTransport = null;

    public function __construct(
        #[AutowireDecorated]
        private readonly TransportInterface $inner,
        private readonly DeystvuyushchieNastroikiPochti $effective,
        private readonly UmeetShifrovatParolPochty $shifr,
        private readonly SozdatelTransportaPochty $factory,
    ) {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        // Явная маршрутизация Symfony имеет приоритет над настройками из БД.
        if ($message instanceof Message && $message->getHeaders()->has('X-Transport')) {
            return $this->inner->send($message, $envelope);
        }

        $settings = $this->effective->find();

        // Нет строки, выключено или неполно -> env fallback (inner).
        // isConfigured() эквивалентно источнику `db` в DeystvuyushchieNastroikiPochti.
        if ($settings === null || !$settings->isConfigured()) {
            return $this->inner->send($message, $envelope);
        }

        return $this->transportDlya($settings)->send($message, $envelope);
    }

    public function __toString(): string
    {
        return (string) $this->inner;
    }

    private function transportDlya(NastroikiPochti $settings): TransportInterface
    {
        $updatedAt = $settings->getUpdatedAt();

        if ($this->cachedTransport !== null && $this->cachedUpdatedAt === $updatedAt) {
            return $this->cachedTransport;
        }

        $plainPassword = '';

        if ($settings->getUsername() !== '' && $settings->hasPassword()) {
            try {
                $plainPassword = $this->shifr->rasshifrovat(
                    (string) $settings->getPasswordCipher(),
                    NastroikiPochti::AAD_PAROLYA,
                );
            } catch (\Throwable $exception) {
                throw new TransportException('mail_settings.decrypt_failed', 0, $exception);
            }
        }

        try {
            $dsn = PostroitelDsnPochty::sobrat($settings, $plainPassword);
            $transport = $this->factory->create($dsn);
        } catch (\Throwable $exception) {
            throw new TransportException('mail_settings.invalid_dsn', 0, $exception);
        }

        $this->cachedUpdatedAt = $updatedAt;
        $this->cachedTransport = $transport;

        return $transport;
    }
}
