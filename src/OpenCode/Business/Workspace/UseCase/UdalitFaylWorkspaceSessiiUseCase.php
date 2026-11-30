<?php

declare(strict_types=1);

namespace App\OpenCode\Business\Workspace\UseCase;

use App\OpenCode\Business\Command\UdalitFaylWorkspace;
use App\OpenCode\Business\Model\StatusWorkspace;
use App\OpenCode\Business\Model\Workspace;
use App\OpenCode\Business\Model\WorkspacePendingUpdate;
use App\OpenCode\Business\Port\UmeetProveryatRekvizityOpenCode;
use App\OpenCode\Business\Port\UmeetUpravlyatFaylamiWorkspace;
use App\OpenCode\Business\Port\UmeetUpravlyatWorkspace;
use App\OpenCode\Business\Workspace\Port\WorkspaceSessionRepository;

/**
 * Удаление файла workspace на самостоятельном агрегате.
 *
 * Поведение совпадает с прежним путём: файл удаляется из контейнера только
 * через операцию обновления Runner, метаданные удаляются после её успеха.
 */
final class UdalitFaylWorkspaceSessiiUseCase
{
    public function __construct(
        private readonly WorkspaceSessionRepository $workspaces,
        private readonly UmeetProveryatRekvizityOpenCode $credentials,
        private readonly UmeetUpravlyatFaylamiWorkspace $fayly,
        private readonly UmeetUpravlyatWorkspace $workspaceManager,
    ) {
    }

    public function handle(UdalitFaylWorkspace $command): void
    {
        $this->credentials->tekuschiiAccountId();

        $workspace = $this->workspaces->getById(trim($command->workspaceId));
        $state = $workspace->getWorkspace();
        $fileId = trim($command->fileId);

        if ($fileId === '') {
            throw new \DomainException('mediateka.file.not_found');
        }

        if ($state->getStatus() !== StatusWorkspace::RUNNING) {
            throw new \DomainException('opencode.workspace.not_running');
        }

        if ($this->workspaces->findPendingUpdate($workspace->getId()) !== null) {
            throw new \DomainException('opencode.workspace.update_in_progress');
        }

        $target = null;

        foreach ($this->fayly->poluchitFayly($workspace->getId()) as $file) {
            if ($file->fileId === $fileId) {
                $target = $file;
                break;
            }
        }

        if ($target === null) {
            throw new \DomainException('mediateka.file.not_found');
        }

        $pending = new WorkspacePendingUpdate(
            WorkspacePendingUpdate::KIND_FILES_DELETE,
            [],
            [],
            [['fileId' => $target->fileId, 'name' => $target->name]],
            $state->isReadOnly(),
        );

        $workflowId = $this->workspaceManager->obnovit($workspace, $pending);

        $this->workspaces->savePendingUpdate(
            $workspace->getId(),
            $workflowId,
            $pending->toArray(),
            time(),
        );
        $workspace->zapomnitOperaciyu(Workspace::OPERATION_UPDATE, $workflowId, time());
        $this->workspaces->update($workspace);
    }
}
