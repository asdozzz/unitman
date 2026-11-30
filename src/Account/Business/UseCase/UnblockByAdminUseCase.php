<?php

namespace App\Account\Business\UseCase;

use App\Account\Business\Command\UnblockByAdmin;
use App\Account\Business\Port\AccountRepository;
use App\Account\Business\Port\SecurityService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class UnblockByAdminUseCase
{
    public function __construct(
        private SecurityService $securityService,
        private AccountRepository $accountRepository,
    )
    {
    }

    function handle(UnblockByAdmin $command): void
    {
        if (!$this->securityService->isAdmin()) {
            throw new AccessDeniedHttpException('security.access_denied');
        }

        $account = $this->accountRepository->getBy($command->accountId);
        $account->unblockByAdmin($command->reason);
        $this->accountRepository->save($account);
    }
}
