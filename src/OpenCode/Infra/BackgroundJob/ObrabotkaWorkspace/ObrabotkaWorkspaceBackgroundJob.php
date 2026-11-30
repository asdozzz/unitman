<?php

declare(strict_types=1);

namespace App\OpenCode\Infra\BackgroundJob\ObrabotkaWorkspace;

use App\BackgroundJob\Infra\Service\AbstractBackgroundJob;
use App\BackgroundJob\Infra\Service\BackgroundJobGroup;
use App\OpenCode\Business\Model\IstochnikRekvizitovOpenCode;
use App\OpenCode\Business\Model\StatusWorkspace;
use App\OpenCode\Business\Model\WorkspacePendingUpdate;
use App\OpenCode\Business\Port\UmeetUpravlyatFaylamiWorkspace;
use App\OpenCode\Business\Port\UmeetUpravlyatWorkspace;
use App\OpenCode\Business\ReadModel\RezultatOperaciiWorkspace;
use App\OpenCode\Business\Workspace\Model\WorkspaceSession;
use App\OpenCode\Business\Workspace\Port\WorkspaceSessionRepository;
use App\OpenCode\Business\Workspace\Utils\ZapuskatelHodaWorkspace;
use Psr\Log\LoggerInterface;

/**
 * Сверка операций workspace на единственном агрегате.
 *
 * Каждый переход выполняется атомарно (`perevestiStatus` с ожидаемыми
 * статусами), поэтому повторный запуск не создаёт вторую остановку/удаление.
 * Ошибка одного workspace логируется и не прерывает обработку пачки.
 *
 * В выборку входят и архивные сессии с транзитным статусом: удаление архива
 * (`ARCHIVED → DELETING`) и восстановление из архива (`ARCHIVED → STARTING`)
 * нельзя терять, иначе они навсегда залипают.
 */
final class ObrabotkaWorkspaceBackgroundJob extends AbstractBackgroundJob
{
    private const BATCH_LIMIT = 50;

    private const ERROR_KEY = 'opencode.workspace.operation_failed';

    private const ARCHIVE_REASON_MANUAL = 'manual';

    public function __construct(
        private WorkspaceSessionRepository $workspaces,
        private UmeetUpravlyatWorkspace $workspaceManager,
        private LoggerInterface $logger,
        private ?UmeetUpravlyatFaylamiWorkspace $fayly = null,
        private ?ZapuskatelHodaWorkspace $workspaceLauncher = null,
    ) {
    }

    public function getName(): string
    {
        return 'opencode_workspace_reconcile';
    }

    public function getGroup(): BackgroundJobGroup
    {
        return BackgroundJobGroup::timers;
    }

    public function getDelay(): int
    {
        return 5;
    }

    public function getProcessNum(): int
    {
        return 1;
    }

    public function run(): bool
    {
        try {
            $workspaces = $this->workspaces->findAktivnieVTranzite(self::BATCH_LIMIT);
        } catch (\Throwable $error) {
            $this->logger->error('opencode.workspace_reconcile.batch_load_failed', [
                'exception' => $error,
            ]);

            return true;
        }

        foreach ($workspaces as $workspace) {
            $this->obrabotatWorkspace($workspace);
        }

        return true;
    }

    private function obrabotatWorkspace(WorkspaceSession $workspace): void
    {
        try {
            match ($workspace->getWorkspace()->getStatus()) {
                StatusWorkspace::CREATING => $this->obrabotatSozdanie($workspace),
                StatusWorkspace::STARTING => $this->obrabotatZapusk($workspace),
                StatusWorkspace::ARCHIVING => $this->obrabotatArhivaciyu($workspace),
                StatusWorkspace::DELETING => $this->obrabotatUdalenie($workspace),
                StatusWorkspace::RUNNING => $this->obrabotatObnovlenieIliPrompt($workspace),
                default => null,
            };
        } catch (\Throwable $error) {
            $this->logger->error('opencode.workspace_reconcile.workspace_failed', [
                'workspaceId' => $workspace->getId(),
                'status' => $workspace->getWorkspace()->getStatus()->value,
                'exception' => $error,
            ]);
        }
    }

    private function obrabotatSozdanie(WorkspaceSession $workspace): void
    {
        $result = $this->workspaceManager->poluchitRezultatOperacii($workspace);

        if ($result === null) {
            return;
        }

        if ($result->status === UmeetUpravlyatWorkspace::RESULT_FAILURE) {
            $this->otmetitOshibku($workspace, StatusWorkspace::CREATING, $result);

            return;
        }

        if (!$this->workspaces->perevestiStatus(
            $workspace->getId(),
            [StatusWorkspace::CREATING],
            StatusWorkspace::RUNNING,
        )) {
            return;
        }

        $this->zapustitPervyiPrompt($this->workspaces->getById($workspace->getId()));
    }

    private function obrabotatZapusk(WorkspaceSession $workspace): void
    {
        $result = $this->workspaceManager->poluchitRezultatOperacii($workspace);

        if ($result === null) {
            return;
        }

        if ($result->status === UmeetUpravlyatWorkspace::RESULT_FAILURE) {
            $this->otmetitOshibku($workspace, StatusWorkspace::STARTING, $result);

            return;
        }

        if (!$this->workspaces->perevestiStatus(
            $workspace->getId(),
            [StatusWorkspace::STARTING],
            StatusWorkspace::RUNNING,
        )) {
            return;
        }

        $fresh = $this->workspaces->getById($workspace->getId());
        $fresh->snovaAktivna(time());
        $this->workspaces->update($fresh);
    }

    private function obrabotatArhivaciyu(WorkspaceSession $workspace): void
    {
        $result = $this->workspaceManager->poluchitRezultatOperacii($workspace);

        if ($result === null) {
            return;
        }

        if ($result->status === UmeetUpravlyatWorkspace::RESULT_FAILURE) {
            $this->otmetitOshibku($workspace, StatusWorkspace::ARCHIVING, $result);

            return;
        }

        if (!$this->workspaces->perevestiStatus(
            $workspace->getId(),
            [StatusWorkspace::ARCHIVING],
            StatusWorkspace::ARCHIVED,
        )) {
            return;
        }

        $fresh = $this->workspaces->getById($workspace->getId());
        $fresh->arhivirovat(self::ARCHIVE_REASON_MANUAL, time());
        $this->workspaces->update($fresh);
    }

    private function obrabotatUdalenie(WorkspaceSession $workspace): void
    {
        $result = $this->workspaceManager->poluchitRezultatOperacii($workspace);

        if ($result === null) {
            return;
        }

        if ($result->status === UmeetUpravlyatWorkspace::RESULT_FAILURE) {
            $this->otmetitOshibku($workspace, StatusWorkspace::DELETING, $result);

            return;
        }

        // Артефакты удаляем до строк БД: сбой Mediateka не должен блокировать
        // финальное удаление сессии (best-effort).
        try {
            $this->fayly?->udalitFajlyWorkspace($workspace->getId());
        } catch (\Throwable $error) {
            $this->logger->error('opencode.workspace.files_delete_failed', [
                'workspaceId' => $workspace->getId(),
                'exception' => $error,
            ]);
        }

        $this->workspaces->delete($workspace->getId());
    }

    private function obrabotatObnovlenieIliPrompt(WorkspaceSession $workspace): void
    {
        $pending = $this->workspaces->findPendingUpdate($workspace->getId());

        if ($pending === null) {
            $this->zapustitPervyiPrompt($workspace);

            return;
        }

        $result = $this->workspaceManager->poluchitRezultatOperacii($workspace);

        if ($result === null) {
            return;
        }

        $update = WorkspacePendingUpdate::fromArray($pending['payload']);
        $state = $workspace->getWorkspace();

        if ($result->status === UmeetUpravlyatWorkspace::RESULT_FAILURE) {
            $this->otkatitObnovlenie($update->files);
            $this->workspaces->deletePendingUpdate($workspace->getId());
            $workspace->sbrositOperaciyu(time());
            $workspace->otmetitOshibku(
                'opencode.workspace.update_failed',
                time(),
                $result->errorMessage,
            );
            $this->workspaces->update($workspace);

            return;
        }

        $now = time();

        if ($update->projects !== []) {
            $workspace->dobavitProekty($update->projects, $now);
        }

        if ($update->files !== []) {
            $this->fayly?->otmetitPrimenenimi(array_map(
                static fn (array $file): string => $file['fileId'],
                $update->files,
            ));
        }

        foreach ($update->filesToDelete as $file) {
            $this->fayly?->udalitFayl($file['fileId']);
        }

        $workspace->sbrositOperaciyu($now);
        $workspace->ochistitOshibku($now);
        $this->workspaces->update($workspace);
        $this->workspaces->deletePendingUpdate($workspace->getId());

        $this->zapustitPervyiPrompt($workspace);
    }

    private function zapustitPervyiPrompt(WorkspaceSession $workspace): void
    {
        if ($this->workspaceLauncher === null) {
            return;
        }

        $state = $workspace->getWorkspace();

        if ($state->getInitialPromptStartedAt() !== null) {
            return;
        }

        try {
            $this->workspaceLauncher->zapustit(
                $workspace,
                $state->getInitialPrompt(),
                [],
                null,
                new IstochnikRekvizitovOpenCode(
                    $workspace->getAccountId(),
                    $workspace->getCredentialId(),
                    $workspace->getModel(),
                ),
            );
        } catch (\Throwable $error) {
            $this->logger->error('opencode.workspace_reconcile.initial_prompt_failed', [
                'workspaceId' => $workspace->getId(),
                'exception' => $error,
            ]);

            return;
        }

        $state->otmetitStartPervogoPrompta(time());
        $this->workspaces->update($workspace);
    }

    private function otmetitOshibku(
        WorkspaceSession $workspace,
        StatusWorkspace $from,
        ?RezultatOperaciiWorkspace $result = null,
    ): void {
        if (!$this->workspaces->perevestiStatus($workspace->getId(), [$from], StatusWorkspace::ERROR)) {
            return;
        }

        $fresh = $this->workspaces->getById($workspace->getId());
        $fresh->otmetitOshibku(
            $result?->errorKey ?? self::ERROR_KEY,
            time(),
            $result?->errorMessage,
        );
        $this->workspaces->update($fresh);
    }

    /**
     * Откатывает только что прикреплённые файлы, если обновление не удалось.
     *
     * @param list<array{fileId: string, name: string}> $files
     */
    private function otkatitObnovlenie(array $files): void
    {
        foreach ($files as $file) {
            try {
                $this->fayly?->udalitFayl($file['fileId']);
            } catch (\Throwable $error) {
                $this->logger->error('opencode.workspace_reconcile.rollback_file_failed', [
                    'fileId' => $file['fileId'],
                    'exception' => $error,
                ]);
            }
        }
    }
}
