<?php

namespace App\Unitman\Business\UseCase\Project;

use App\Unitman\Business\Command\Project\DisableProject;
use App\Unitman\Business\Port\Project\ProjectRepository;
use App\Unitman\Business\Port\UnitmanSecurityService;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class DisableProjectUseCase
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private UnitmanSecurityService $securityService
    )
    {
    }

    public function handle(DisableProject $command): void
    {
        if (!$this->securityService->isAdmin()) {
            throw new AccessDeniedHttpException('security.access_denied');
        }

        $project = $this->projectRepository->getById($command->id);
        $project->disable();
        $this->projectRepository->save($project);
    }
}
