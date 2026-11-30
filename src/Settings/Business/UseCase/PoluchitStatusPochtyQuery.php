<?php

declare(strict_types=1);

namespace App\Settings\Business\UseCase;

use App\Settings\Business\ReadModel\StatusPochtyReadModel;
use App\Settings\Business\Utils\DeystvuyushchieNastroikiPochti;
use App\Settings\Business\Utils\ProverkaPravAdministratora;

/**
 * Статус эффективной конфигурации почты (source/configured/missingFields).
 */
final class PoluchitStatusPochtyQuery
{
    public function __construct(
        private readonly DeystvuyushchieNastroikiPochti $effective,
        private readonly ProverkaPravAdministratora $prava,
    ) {
    }

    public function handle(): StatusPochtyReadModel
    {
        $this->prava->trebovat();

        return new StatusPochtyReadModel(
            $this->effective->istochnik(),
            $this->effective->nastroena(),
            $this->effective->otsutstvuyushchiePolya(),
        );
    }
}
