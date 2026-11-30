<?php

declare(strict_types=1);

namespace App\Settings\Acl;

use App\Account\Api\AccountApi;
use App\Settings\Business\Port\UmeetPoluchatEmailAdministratora;

/**
 * ACL-адаптер к модулю Account: email текущего администратора.
 *
 * Использует публичный AccountApi::getCurrentUser() (JWTUser::getEmail()),
 * чтобы не обращаться к инфраструктуре безопасности напрямую.
 */
final class EmailAdministratoraAdapter implements UmeetPoluchatEmailAdministratora
{
    public function __construct(private readonly AccountApi $accountApi)
    {
    }

    public function emailAdministratora(): ?string
    {
        return $this->accountApi->getCurrentUser()->getEmail();
    }
}
