<?php

declare(strict_types=1);

namespace App\Settings\Business\Model;

/**
 * Способ шифрования SMTP-соединения.
 */
enum ShifrovaniePochty: string
{
    case NONE = 'none';
    case SSL = 'ssl';
    case TLS = 'tls';

    /**
     * Строгий разбор значения из БД/команды.
     *
     * @throws \DomainException `mail_settings.invalid_encryption`
     */
    public static function fromString(string $value): self
    {
        return match (strtolower(trim($value))) {
            self::NONE->value => self::NONE,
            self::SSL->value => self::SSL,
            self::TLS->value => self::TLS,
            default => throw new \DomainException('mail_settings.invalid_encryption'),
        };
    }
}
