<?php

declare(strict_types=1);

namespace App\Settings\Business\Port;

/**
 * Симметричное шифрование SMTP-пароля с привязкой к контексту (AAD).
 */
interface UmeetShifrovatParolPochty
{
    /**
     * @throws \DomainException `mail_settings.encrypt_failed` | `mail_settings.key_not_configured` | `mail_settings.invalid_key`
     */
    public function zashifrovat(string $plain, string $aad): string;

    /**
     * @throws \DomainException `mail_settings.decrypt_failed` | `mail_settings.key_not_configured` | `mail_settings.invalid_key`
     */
    public function rasshifrovat(string $cipher, string $aad): string;
}
