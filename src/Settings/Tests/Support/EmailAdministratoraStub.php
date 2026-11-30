<?php

declare(strict_types=1);

namespace App\Settings\Tests\Support;

use App\Settings\Business\Port\UmeetPoluchatEmailAdministratora;

final class EmailAdministratoraStub implements UmeetPoluchatEmailAdministratora
{
    public function __construct(public ?string $email = 'admin@example.com')
    {
    }

    public function emailAdministratora(): ?string
    {
        return $this->email;
    }
}
