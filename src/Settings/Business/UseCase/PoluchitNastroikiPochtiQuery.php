<?php

declare(strict_types=1);

namespace App\Settings\Business\UseCase;

use App\Settings\Business\Port\NastroikiPochtiRepository;
use App\Settings\Business\ReadModel\NastroikiPochtiReadModel;
use App\Settings\Business\Utils\ProverkaPravAdministratora;

/**
 * Текущие SMTP-настройки для администратора (или дефолты, если строки нет).
 *
 * Пароль/шифротекст в модель не попадают — только `hasPassword`.
 */
final class PoluchitNastroikiPochtiQuery
{
    public function __construct(
        private readonly NastroikiPochtiRepository $repository,
        private readonly ProverkaPravAdministratora $prava,
    ) {
    }

    public function handle(): NastroikiPochtiReadModel
    {
        $this->prava->trebovat();

        $settings = $this->repository->find();

        return $settings === null
            ? NastroikiPochtiReadModel::pustye()
            : NastroikiPochtiReadModel::izNastroek($settings);
    }
}
