<?php

declare(strict_types=1);

namespace App\Settings\Business\Command;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Отправка тестового письма.
 *
 * Пустой `recipient` означает «использовать email текущего администратора».
 */
final class ProveritPochtu
{
    public function __construct(
        #[Assert\Email]
        public readonly string $recipient = '',
    ) {
    }
}
