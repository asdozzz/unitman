<?php

declare(strict_types=1);

namespace App\Settings\Business\Port;

/**
 * Email текущего администратора для адресных действий (тестовое письмо).
 *
 * Реализация берёт значение из публичного AccountApi, не обращаясь к
 * инфраструктуре аутентификации напрямую.
 */
interface UmeetPoluchatEmailAdministratora
{
    public function emailAdministratora(): ?string;
}
