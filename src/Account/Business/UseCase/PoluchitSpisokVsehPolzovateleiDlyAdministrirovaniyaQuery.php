<?php

namespace App\Account\Business\UseCase;

use App\Account\Business\Command\PoluchitSpisokVsehPolzovateleiDlyAdministrirovaniya;
use App\Account\Business\Port\SecurityService;
use App\Account\Business\Port\UmeetPoluchatSpisokVsehPolzovatelei;
use App\Account\Business\ReadModel\AccountForManaging;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class PoluchitSpisokVsehPolzovateleiDlyAdministrirovaniyaQuery
{
    public function __construct(
        private SecurityService $securityService,
        private UmeetPoluchatSpisokVsehPolzovatelei $umeetPoluchatSpisokVsehPolzovatelei
    )
    {
    }

    /**
     * @return AccountForManaging[]
     * */
    function handle(PoluchitSpisokVsehPolzovateleiDlyAdministrirovaniya $command): array
    {
        if (!$this->securityService->isAdmin()) {
            throw new AccessDeniedHttpException('security.access_denied');
        }
        return $this->umeetPoluchatSpisokVsehPolzovatelei->poluchitSpisokVsehPolzovateleiDlyAdministrirovaniya($command);
    }
}
