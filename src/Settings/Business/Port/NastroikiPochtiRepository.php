<?php

declare(strict_types=1);

namespace App\Settings\Business\Port;

use App\Settings\Business\Model\NastroikiPochti;

/**
 * Singleton-хранилище настроек SMTP (строка id = 1).
 */
interface NastroikiPochtiRepository
{
    public function find(): ?NastroikiPochti;

    public function save(NastroikiPochti $settings): void;

    public function delete(): void;
}
