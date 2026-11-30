<?php

declare(strict_types=1);

namespace App\Settings\Business\Port;

/**
 * Проверка, что текущий аутентифицированный пользователь — администратор.
 *
 * Реализация делегирует в AccountApi; бизнес-слой не знает о механизме
 * аутентификации.
 */
interface UmeetProveryatPravaAdministratora
{
    public function estAdministrator(): bool;
}
