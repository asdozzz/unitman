<?php

declare(strict_types=1);

namespace App\Settings\Business\ReadModel;

use App\Settings\Business\Model\NastroikiPochti;

/**
 * Безопасная read-модель SMTP-настроек для API.
 *
 * Никогда не содержит пароль или шифротекст — только `hasPassword`.
 */
final class NastroikiPochtiReadModel
{
    public function __construct(
        public readonly bool $enabled,
        public readonly string $host,
        public readonly int $port,
        public readonly string $encryption,
        public readonly string $username,
        public readonly string $fromAddress,
        public readonly string $fromName,
        public readonly bool $hasPassword,
        public readonly int $updatedAt,
    ) {
    }

    public static function izNastroek(NastroikiPochti $settings): self
    {
        return new self(
            $settings->isEnabled(),
            $settings->getHost(),
            $settings->getPort(),
            $settings->getEncryption()->value,
            $settings->getUsername(),
            $settings->getFromAddress(),
            $settings->getFromName(),
            $settings->hasPassword(),
            $settings->getUpdatedAt(),
        );
    }

    public static function pustye(): self
    {
        return new self(
            false,
            '',
            587,
            'tls',
            '',
            '',
            '',
            false,
            0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'host' => $this->host,
            'port' => $this->port,
            'encryption' => $this->encryption,
            'username' => $this->username,
            'fromAddress' => $this->fromAddress,
            'fromName' => $this->fromName,
            'hasPassword' => $this->hasPassword,
            'updatedAt' => $this->updatedAt,
        ];
    }
}
