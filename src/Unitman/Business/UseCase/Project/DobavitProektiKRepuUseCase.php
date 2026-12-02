<?php

namespace App\Unitman\Business\UseCase\Project;

use App\Unitman\Business\Command\Project\AddProject;
use App\Unitman\Business\Command\Project\DobavitProektiKRepu;
use App\Unitman\Business\Port\Project\CanGetProjectList;
use App\Unitman\Business\Port\Repo\RepoRepository;
use App\Unitman\Business\Port\UnitmanSecurityService;
use App\Unitman\Business\ReadModel\PropuzhenniyProekt;
use App\Unitman\Business\ReadModel\RezultatDobavleniyaProektov;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Массово создаёт проекты Unitman из выбранных проектов хранилища.
 *
 * Ошибка по одному проекту не отменяет остальные: администратор получает
 * отчёт `created`/`skipped`, а репозиторий остаётся в согласованном виде.
 */
final class DobavitProektiKRepuUseCase
{
    public const MEMORY_LIMIT_MB = 2048;

    public function __construct(
        private UnitmanSecurityService $securityService,
        private RepoRepository $repoRepository,
        private CanGetProjectList $projectList,
        private AddProjectUseCase $addProjectUseCase,
    ) {
    }

    function handle(DobavitProektiKRepu $command): RezultatDobavleniyaProektov
    {
        if (!$this->securityService->isAdmin()) {
            throw new AccessDeniedHttpException('security.access_denied');
        }

        // Репозиторий должен существовать: создавать «висячие» проекты нельзя.
        $this->repoRepository->getById($command->repoId);

        $sushchestvuyushchie = [];
        foreach ($this->projectList->getListByRepoId($command->repoId) as $project) {
            $sushchestvuyushchie[$project->code] = true;
        }

        $created = [];
        $skipped = [];
        $obrabotannieKody = [];

        foreach ($command->projects as $project) {
            $code = trim($project->code);

            if ($code === '') {
                $skipped[] = new PropuzhenniyProekt('', 'project.code_is_empty');
                continue;
            }

            if (isset($obrabotannieKody[$code]) || isset($sushchestvuyushchie[$code])) {
                $skipped[] = new PropuzhenniyProekt($code, 'project.double');
                continue;
            }

            $obrabotannieKody[$code] = true;

            $mainBranch = trim((string)$project->mainBranch);
            if ($mainBranch === '') {
                $mainBranch = 'master';
            }

            try {
                $created[] = $this->addProjectUseCase->handle(new AddProject(
                    $command->repoId,
                    $code,
                    $this->normalizovatImya($project->name, $code),
                    $mainBranch,
                    self::MEMORY_LIMIT_MB,
                    [],
                ));
            } catch (\Throwable $exception) {
                $skipped[] = new PropuzhenniyProekt($code, $this->prichinaPropyska($exception));
            }
        }

        return new RezultatDobavleniyaProektov($created, $skipped);
    }

    /**
     * Приводит имя проекта хранилища к валидному `ProjectName`.
     *
     * Домен допускает только `[a-zA-Z0-9_-]` длиной 3–60 символов. Пути
     * вроде `group/sub/api` или короткие имена (`ui`) не проходят валидацию,
     * поэтому имя нормализуется, а при необходимости дополняется.
     */
    private function normalizovatImya(?string $name, string $code): string
    {
        $istochnik = trim((string)$name);
        if ($istochnik === '') {
            $istochnik = $code;
        }

        $normalizovannoe = preg_replace('/[^a-zA-Z0-9_-]+/u', '_', $istochnik) ?? '';
        $normalizovannoe = trim($normalizovannoe, '_');

        if (strlen($normalizovannoe) < 3) {
            $normalizovannoe = trim($normalizovannoe.'_p', '_');
        }

        if (strlen($normalizovannoe) < 3) {
            $normalizovannoe = 'proj_'.substr(hash('crc32b', $code), 0, 8);
        }

        if (strlen($normalizovannoe) > 60) {
            $normalizovannoe = rtrim(substr($normalizovannoe, 0, 60), '_-');
        }

        return $normalizovannoe;
    }

    private function prichinaPropyska(\Throwable $exception): string
    {
        if ($exception instanceof \DomainException) {
            return $exception->getMessage();
        }

        return 'project.create_failed';
    }
}
