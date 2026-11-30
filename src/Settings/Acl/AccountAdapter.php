<?php

declare(strict_types=1);

namespace App\Settings\Acl;

use App\Account\Api\AccountApi;
use App\Settings\Business\Port\UmeetProveryatPravaAdministratora;

/**
 * ACL-адаптер к модулю Account: только проверка роли администратора.
 *
 * Намеренно не содержит иной логики — единственный вызов AccountApi::isAdmin().
 */
final class AccountAdapter implements UmeetProveryatPravaAdministratora
{
    public function __construct(private readonly AccountApi $accountApi)
    {
    }

    public function estAdministrator(): bool
    {
        return $this->accountApi->isAdmin();
    }
}
