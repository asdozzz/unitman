<?php

declare(strict_types=1);

namespace App\Settings\Tests\Support;

use App\Settings\Business\Port\UmeetProveryatPravaAdministratora;

final class PravaAdministratoraStub implements UmeetProveryatPravaAdministratora
{
    public function __construct(public bool $admin = true)
    {
    }

    public function estAdministrator(): bool
    {
        return $this->admin;
    }
}
