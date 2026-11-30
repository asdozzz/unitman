<?php

declare(strict_types=1);

namespace App\Settings\Business\Command;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Сохранение SMTP-настроек.
 *
 * Семантика пароля:
 *  - `clearPassword = true` — очистить сохранённый пароль (приоритетнее `password`);
 *  - непустой `password` — зашифровать и заменить;
 *  - пустой/`null` `password` — сохранить существующий шифротекст.
 */
final class SohranitNastroikiPochti
{
    public function __construct(
        public readonly bool $enabled = true,
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public readonly string $host = '',
        #[Assert\Range(min: 1, max: 65535)]
        public readonly int $port = 587,
        #[Assert\Choice(choices: ['none', 'tls', 'ssl'])]
        public readonly string $encryption = 'tls',
        #[Assert\Length(max: 255)]
        public readonly string $username = '',
        public readonly ?string $password = null,
        public readonly bool $clearPassword = false,
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public readonly string $fromAddress = '',
        #[Assert\Length(max: 128)]
        public readonly string $fromName = '',
    ) {
    }
}
