<?php

declare(strict_types=1);

namespace App\Settings\Tests\Support;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Port\NastroikiPochtiRepository;

final class InMemoryNastroikiPochtiRepository implements NastroikiPochtiRepository
{
    private ?NastroikiPochti $settings = null;

    public int $saveCount = 0;

    public function __construct(?NastroikiPochti $settings = null)
    {
        $this->settings = $settings;
    }

    public function find(): ?NastroikiPochti
    {
        return $this->settings;
    }

    public function save(NastroikiPochti $settings): void
    {
        $this->settings = $settings;
        $this->saveCount++;
    }

    public function delete(): void
    {
        $this->settings = null;
    }

    public function ustanovit(?NastroikiPochti $settings): void
    {
        $this->settings = $settings;
    }
}
