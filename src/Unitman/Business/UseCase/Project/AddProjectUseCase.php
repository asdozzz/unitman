<?php

namespace App\Unitman\Business\UseCase\Project;

use App\Unitman\Business\Command\Project\AddProject;
use App\Unitman\Business\Model\Project;
use App\Unitman\Business\Port\CanGenerateGuid;
use App\Unitman\Business\Port\Project\CanFindProjectDouble;
use App\Unitman\Business\Port\Project\ProjectRepository;
use App\Unitman\Business\Port\UnitmanSecurityService;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class AddProjectUseCase
{
    public function __construct(
        private CanFindProjectDouble $canFindDouble,
        private CanGenerateGuid $canGenerateGuid,
        private ProjectRepository $projectRepository,
        private UnitmanSecurityService $securityService
    )
    {
    }

    function handle(AddProject $command): string
    {
        if (!$this->securityService->isAdmin()) {
            throw new AccessDeniedHttpException('security.access_denied');
        }

        if ($this->canFindDouble->isExistDouble($command->projectCode, $command->projectName)) {
            throw new \DomainException('project.double');
        }

        $projectId = $this->canGenerateGuid->makeGuid();

        $project = Project::addProject($projectId, $command, $this->securityService->getCurrentUserId());
        $this->projectRepository->save($project);

        return $projectId;
    }
}
