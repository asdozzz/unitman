<?php

namespace App\Unitman\Business\UseCase\Project;

use App\Unitman\Business\Command\Project\PostavitVOcheredNaUdalenie;
use App\Unitman\Business\Port\Project\ProjectRepository;
use App\Unitman\Business\Port\RunnerService;
use App\Unitman\Business\Port\UnitmanSecurityService;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class PostavitVOcheredNaUdalenieUseCase
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private RunnerService $runnerService,
        private UnitmanSecurityService $securityService
    )
    {
    }

    public function handle(PostavitVOcheredNaUdalenie $command): void
    {
        if (!$this->securityService->isAdmin()) {
            throw new AccessDeniedHttpException('security.access_denied');
        }

        $project = $this->projectRepository->getById($command->id);

        $jobId = $this->runnerService->nachatUdalenieProekta($project);
        $project->postavitVOcheredNaUdanlenie((string)$jobId);

        $this->projectRepository->save($project);
    }
}
