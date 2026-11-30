<?php

declare(strict_types=1);

namespace App\Settings\Business\Model;

use App\Settings\Business\Exception\NastroikiPochtiNevalidny;

/**
 * Настройки SMTP — singleton-агрегат (id = 1).
 *
 * Аутентификация на SMTP необязательна: пустые username/passwordCipher
 * допустимы для анонимных relay. Но если username задан, то обязателен и
 * сохранённый пароль (шифротекст) — isConfigured()/trebovatValidnost()
 * считают такую конфигурацию неполной.
 *
 * Пароль хранится только как шифротекст. AAD фиксирован константой
 * AAD_PAROLYA: смена значения или id строки сделает сохранённые пароли
 * нерасшифровываемыми.
 */
final class NastroikiPochti
{
    public const ID = 1;

    public const AAD_PAROLYA = 'system_mail_settings:1:password';

    public const MAX_HOST = 255;
    public const MAX_USERNAME = 255;
    public const MAX_FROM_ADDRESS = 255;
    public const MAX_FROM_NAME = 128;

    public const MIN_PORT = 1;
    public const MAX_PORT = 65535;

    private function __construct(
        private readonly int $id,
        private readonly bool $enabled,
        private readonly string $host,
        private readonly int $port,
        private readonly ShifrovaniePochty $encryption,
        private readonly string $username,
        private readonly ?string $passwordCipher,
        private readonly string $fromAddress,
        private readonly string $fromName,
        private readonly int $updatedAt,
    ) {
    }

    public static function sozdat(
        bool $enabled,
        string $host,
        int $port,
        ShifrovaniePochty $encryption,
        string $username,
        ?string $passwordCipher,
        string $fromAddress,
        string $fromName,
        int $updatedAt,
    ): self {
        return new self(
            self::ID,
            $enabled,
            $host,
            $port,
            $encryption,
            $username,
            self::normalizeCipher($passwordCipher),
            $fromAddress,
            $fromName,
            $updatedAt,
        );
    }

    /**
     * Толерантный маппер строки БД: неизвестное шифрование не роняет чтение,
     * а откатывается к TLS (значение по умолчанию в схеме).
     *
     * @param array<string, mixed> $row
     */
    public static function izStroki(array $row): self
    {
        try {
            $encryption = ShifrovaniePochty::fromString((string) ($row['encryption'] ?? ''));
        } catch (\DomainException) {
            $encryption = ShifrovaniePochty::TLS;
        }

        $passwordCipher = $row['password_cipher'] ?? null;

        return new self(
            (int) ($row['id'] ?? self::ID),
            (bool) ($row['enabled'] ?? false),
            (string) ($row['host'] ?? ''),
            (int) ($row['port'] ?? 587),
            $encryption,
            (string) ($row['username'] ?? ''),
            self::normalizeCipher($passwordCipher === null ? null : (string) $passwordCipher),
            (string) ($row['from_address'] ?? ''),
            (string) ($row['from_name'] ?? ''),
            (int) ($row['updated_at'] ?? 0),
        );
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    public function getEncryption(): ShifrovaniePochty
    {
        return $this->encryption;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function getPasswordCipher(): ?string
    {
        return $this->passwordCipher;
    }

    public function hasPassword(): bool
    {
        return $this->passwordCipher !== null;
    }

    public function getFromAddress(): string
    {
        return $this->fromAddress;
    }

    public function getFromName(): string
    {
        return $this->fromName;
    }

    public function getUpdatedAt(): int
    {
        return $this->updatedAt;
    }

    /**
     * Включено и структурно заполнено: host, port, fromAddress.
     *
     * Аутентификация необязательна, но если username задан, то должен быть
     * и сохранённый пароль (шифротекст): без него SMTP-вход невозможен.
     */
    public function isConfigured(): bool
    {
        return $this->enabled
            && trim($this->host) !== ''
            && $this->port >= self::MIN_PORT
            && $this->port <= self::MAX_PORT
            && filter_var($this->fromAddress, FILTER_VALIDATE_EMAIL) !== false
            && ($this->username === '' || $this->passwordCipher !== null);
    }

    /**
     * @throws NastroikiPochtiNevalidny со стабильными ключами полей
     */
    public function trebovatValidnost(): void
    {
        $fields = [];

        if (trim($this->host) === '' || mb_strlen($this->host) > self::MAX_HOST) {
            $fields[] = 'host';
        }

        if ($this->port < self::MIN_PORT || $this->port > self::MAX_PORT) {
            $fields[] = 'port';
        }

        if (
            trim($this->fromAddress) === ''
            || mb_strlen($this->fromAddress) > self::MAX_FROM_ADDRESS
            || filter_var($this->fromAddress, FILTER_VALIDATE_EMAIL) === false
        ) {
            $fields[] = 'from_address';
        }

        if (mb_strlen($this->fromName) > self::MAX_FROM_NAME) {
            $fields[] = 'from_name';
        }

        if (mb_strlen($this->username) > self::MAX_USERNAME) {
            $fields[] = 'username';
        }

        if ($this->username !== '' && $this->passwordCipher === null) {
            $fields[] = 'password';
        }

        if ($fields !== []) {
            throw new NastroikiPochtiNevalidny($fields);
        }
    }

    /**
     * Вернуть копию с новым шифротекстом пароля (null — очистить).
     */
    public function sParolem(?string $passwordCipher, int $updatedAt): self
    {
        return new self(
            $this->id,
            $this->enabled,
            $this->host,
            $this->port,
            $this->encryption,
            $this->username,
            self::normalizeCipher($passwordCipher),
            $this->fromAddress,
            $this->fromName,
            $updatedAt,
        );
    }

    /**
     * Вернуть копию без пароля.
     */
    public function bezParolya(int $updatedAt): self
    {
        return $this->sParolem(null, $updatedAt);
    }

    /**
     * Вернуть копию с новым флагом enabled.
     */
    public function sEnabled(bool $enabled, int $updatedAt): self
    {
        return new self(
            $this->id,
            $enabled,
            $this->host,
            $this->port,
            $this->encryption,
            $this->username,
            $this->passwordCipher,
            $this->fromAddress,
            $this->fromName,
            $updatedAt,
        );
    }

    private static function normalizeCipher(?string $passwordCipher): ?string
    {
        return $passwordCipher === null || $passwordCipher === '' ? null : $passwordCipher;
    }
}
