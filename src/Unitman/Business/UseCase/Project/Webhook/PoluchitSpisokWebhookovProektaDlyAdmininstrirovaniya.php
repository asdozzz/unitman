<?php

namespace App\Unitman\Business\UseCase\Project\Webhook;

use App\Unitman\Business\Port\Project\WebhookProjectRepository;
use App\Unitman\Business\Port\UnitmanSecurityService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class PoluchitSpisokWebhookovProektaDlyAdmininstrirovaniya
{
    public function __construct(
        private UnitmanSecurityService $securityService,
        private WebhookProjectRepository $repository
    )
    {
    }

    function handle(string $id): array
    {
        if (!$this->securityService->isAdmin()) {
            throw new AccessDeniedHttpException('security.access_denied');
        }

        return $this->repository->poluchitWebhookiProekta($id);
    }
}
