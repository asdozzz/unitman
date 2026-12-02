<?php

namespace App\Unitman\Business\UseCase\Repo;

use App\Unitman\Business\Command\Repo\PoluchitSpisokProektovRepi;
use App\Unitman\Business\Model\Repo;
use App\Unitman\Business\Model\Repo\RepoTokenHint;
use App\Unitman\Business\Model\Repo\RepoType;
use App\Unitman\Business\Port\CanGenerateGuid;
use App\Unitman\Business\Port\Repo\RepoRepository;
use App\Unitman\Business\Port\Repo\UmeetPoluchatSpisokProektovHranilisha;
use App\Unitman\Business\Port\Repo\UmeetPoluchatUrlHranilisha;
use App\Unitman\Business\Port\UmeetShifrovatSekrety;
use App\Unitman\Business\Port\UnitmanSecurityService;
use App\Unitman\Business\ReadModel\ProektHranilisha;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class PoluchitSpisokProektovRepiUseCase
{
    public function __construct(
        private RepoRepository $repoRepository,
        private UmeetPoluchatSpisokProektovHranilisha $umeetPoluchatSpisokProektovHranilisha,
        private UnitmanSecurityService $securityService,
        private CanGenerateGuid $canGenerateGuid,
        private UmeetShifrovatSekrety $shifr,
        private UmeetPoluchatUrlHranilisha $umeetPoluchatUrlHranilisha,
    )
    {
    }

    /**
     * @return ProektHranilisha[]
     * */
    function handle(PoluchitSpisokProektovRepi $command): array
    {
        // Fail closed: список проектов хранилища — админская операция.
        if (!$this->securityService->isAdmin()) {
            throw new AccessDeniedHttpException('security.access_denied');
        }

        $repo = $this->repoDlyaZaprosa($command);

        return $this->umeetPoluchatSpisokProektovHranilisha->poluchitSpisokProektovHranilisha($repo, $command->query);
    }

    /**
     * Возвращает сохранённый репозиторий либо временный агрегат для preview.
     *
     * Временный `Repo` никогда не сохраняется: он нужен только чтобы
     * существующие адаптеры могли расшифровать токен по тому же контракту,
     * что и для сохранённого репозитория. AAD привязан к временному UUID.
     */
    private function repoDlyaZaprosa(PoluchitSpisokProektovRepi $command): Repo
    {
        if ($command->id !== null && $command->id !== '') {
            return $this->repoRepository->getById($command->id);
        }

        $repoType = trim((string)$command->repoType);
        $token = trim((string)$command->token);

        if ($repoType === '') {
            throw new \DomainException('repo.type_is_empty');
        }

        if ($token === '') {
            throw new \DomainException('repo.credentials.token_is_empty');
        }

        $type = RepoType::tryFrom($repoType);

        if ($type === null) {
            throw new \DomainException('repo.type_invalid');
        }

        $url = $this->umeetPoluchatUrlHranilisha->poluchitUrlHranilisha($type, $command->repoUrl);
        $transientId = $this->canGenerateGuid->makeGuid();
        $tokenCipher = $this->shifr->zashifrovat($token, $transientId);

        return Repo::addRepo(
            $transientId,
            $type->value,
            'transient-preview',
            $url,
            $tokenCipher,
            RepoTokenHint::fromPlainText($token),
        );
    }
}
