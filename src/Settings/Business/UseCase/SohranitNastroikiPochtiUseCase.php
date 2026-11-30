<?php

declare(strict_types=1);

namespace App\Settings\Business\UseCase;

use App\Settings\Business\Command\SohranitNastroikiPochti;
use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;
use App\Settings\Business\Port\NastroikiPochtiRepository;
use App\Settings\Business\Port\UmeetShifrovatParolPochty;
use App\Settings\Business\ReadModel\NastroikiPochtiReadModel;
use App\Settings\Business\Utils\ProverkaPravAdministratora;

/**
 * Сохранение SMTP-настроек администратором.
 *
 * Семантика пароля:
 *  - `clearPassword = true` — очистить пароль (приоритетнее `password`);
 *  - непустой `password` — зашифровать с AAD_PAROLYA;
 *  - пустой/`null` — сохранить существующий шифротекст.
 *
 * `updatedAt = max(time(), previous + 1)` — монотонная инвалидация кэша
 * транспорта в следующем подзадании (точность секунды).
 */
final class SohranitNastroikiPochtiUseCase
{
    public function __construct(
        private readonly NastroikiPochtiRepository $repository,
        private readonly UmeetShifrovatParolPochty $shifr,
        private readonly ProverkaPravAdministratora $prava,
    ) {
    }

    public function handle(SohranitNastroikiPochti $command): NastroikiPochtiReadModel
    {
        $this->prava->trebovat();

        $existing = $this->repository->find();

        $encryption = ShifrovaniePochty::fromString($command->encryption);
        $passwordCipher = $this->resolvePasswordCipher($command, $existing);

        $updatedAt = max(time(), ($existing?->getUpdatedAt() ?? 0) + 1);

        $settings = NastroikiPochti::sozdat(
            $command->enabled,
            trim($command->host),
            $command->port,
            $encryption,
            trim($command->username),
            $passwordCipher,
            trim($command->fromAddress),
            trim($command->fromName),
            $updatedAt,
        );

        $settings->trebovatValidnost();

        $this->repository->save($settings);

        return NastroikiPochtiReadModel::izNastroek($settings);
    }

    private function resolvePasswordCipher(
        SohranitNastroikiPochti $command,
        ?NastroikiPochti $existing,
    ): ?string {
        if ($command->clearPassword) {
            return null;
        }

        $password = $command->password;

        if ($password !== null && $password !== '') {
            return $this->shifr->zashifrovat($password, NastroikiPochti::AAD_PAROLYA);
        }

        return $existing?->getPasswordCipher();
    }
}
