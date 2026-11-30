<?php

declare(strict_types=1);

namespace App\Settings\Business\UseCase;

use App\Settings\Business\Command\ProveritPochtu;
use App\Settings\Business\Port\UmeetPoluchatEmailAdministratora;
use App\Settings\Business\Utils\DeystvuyushchieNastroikiPochti;
use App\Settings\Business\Utils\ProverkaPravAdministratora;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Отправка тестового письма администратору.
 *
 * Использует Symfony MailerInterface (не собирает транспорт вручную):
 * настройки БД применит декоратор транспорта, который появится в следующем
 * подзадании. Сейчас письмо уходит через настроенный `MAILER_DSN`.
 *
 * Получатель: явный `recipient` команды, иначе email текущего администратора
 * через публичный AccountApi. Ошибки транспорта маппятся в
 * `mail_settings.send_failed` без DSN/пароля.
 */
final class ProveritPochtuUseCase
{
    public function __construct(
        private readonly DeystvuyushchieNastroikiPochti $effective,
        private readonly UmeetPoluchatEmailAdministratora $emailAdministratora,
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly ProverkaPravAdministratora $prava,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @throws \DomainException `mail_settings.not_configured` | `mail_settings.invalid_recipient` | `mail_settings.send_failed`
     */
    public function handle(ProveritPochtu $command): void
    {
        $this->prava->trebovat();

        if (!$this->effective->nastroena()) {
            throw new \DomainException('mail_settings.not_configured');
        }

        $recipient = $this->resolveRecipient($command);

        $settings = $this->effective->find();

        $fromAddress = $recipient;
        $fromName = '';

        if (
            $settings !== null
            && filter_var($settings->getFromAddress(), FILTER_VALIDATE_EMAIL) !== false
        ) {
            $fromAddress = $settings->getFromAddress();
            $fromName = $settings->getFromName();
        }

        $email = (new Email())
            ->from($fromName !== '' ? sprintf('%s <%s>', $fromName, $fromAddress) : $fromAddress)
            ->to($recipient)
            ->subject($this->translator->trans('mail_settings.test.subject'))
            ->text($this->translator->trans('mail_settings.test.body'));

        try {
            $this->mailer->send($email);
        } catch (\Throwable $exception) {
            // Причина остаётся в previous, но без DSN/пароля в сообщении.
            // Логируем полный exception, чтобы диагностировать сбои SMTP.
            $this->logger->error('Не удалось отправить тестовое письмо через SMTP.', [
                'exception' => $exception,
            ]);

            throw new \DomainException('mail_settings.send_failed', 0, $exception);
        }
    }

    private function resolveRecipient(ProveritPochtu $command): string
    {
        $recipient = trim($command->recipient);

        if ($recipient === '') {
            $recipient = trim((string) $this->emailAdministratora->emailAdministratora());
        }

        if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            throw new \DomainException('mail_settings.invalid_recipient');
        }

        return $recipient;
    }
}
