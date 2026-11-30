<?php

declare(strict_types=1);

namespace App\Settings\Tests\Support;

use App\Settings\Business\Port\UmeetShifrovatParolPochty;

final class ShifrParolyaPochtyStub implements UmeetShifrovatParolPochty
{
    /**
     * @var list<array{plain: string, aad: string}>
     */
    public array $zashifrovano = [];

    public function zashifrovat(string $plain, string $aad): string
    {
        $this->zashifrovano[] = ['plain' => $plain, 'aad' => $aad];

        return 'cipher:' . $plain;
    }

    public function rasshifrovat(string $cipher, string $aad): string
    {
        return str_starts_with($cipher, 'cipher:') ? substr($cipher, 7) : '';
    }
}
