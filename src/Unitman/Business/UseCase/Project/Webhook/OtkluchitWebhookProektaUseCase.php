<?php

namespace App\Unitman\Business\UseCase\Project\Webhook;

use App\Unitman\Business\Port\Project\WebhookProjectRepository;
use App\Unitman\Business\Port\UnitmanSecurityService;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class OtkluchitWebhookProektaUseCase
{
    public function __construct(
        private WebhookProjectRepository $repository,
        private UnitmanSecurityService $securityService,
    )
    {
    }

    function handle(string $id): void
    {
        if (!$this->securityService->isAdmin()) {
            throw new AccessDeniedHttpException('security.access_denied');
        }
        $model = $this->repository->getById($id);
        $model->otkluchit();
        $this->repository->obnovit($model);
    }
}
