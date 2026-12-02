<?php

declare(strict_types=1);

namespace App\Unitman\Tests\Unit\Project;

use App\Unitman\Business\Command\Project\DobavlyaemiyProektHranilisha;
use App\Unitman\Business\Command\Project\DobavitProektiKRepu;
use App\Unitman\Business\Command\Project\GetProjectList;
use App\Unitman\Business\Model\Project;
use App\Unitman\Business\Model\Repo;
use App\Unitman\Business\Model\Repo\RepoType;
use App\Unitman\Business\Port\Project\CanFindProjectDouble;
use App\Unitman\Business\Port\Project\CanGetProjectList;
use App\Unitman\Business\Port\Project\ProjectRepository;
use App\Unitman\Business\Port\Repo\RepoRepository;
use App\Unitman\Business\ReadModel\ProjectList;
use App\Unitman\Business\ReadModel\ProjectList\NastroikiHukaProekta;
use App\Unitman\Business\ReadModel\ProjectList\ProjectListStateType;
use App\Unitman\Business\UseCase\Project\AddProjectUseCase;
use App\Unitman\Business\UseCase\Project\DobavitProektiKRepuUseCase;
use App\Unitman\Infra\Adapter\MemoryGuidGenerator;
use App\Unitman\Tests\Support\FakeUnitmanSecurityService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DobavitProektiKRepuUseCaseTest extends TestCase
{
    private const REPO_ID = 'repo-1';

    #[Test]
    public function sozdaet_vybrannie_i_propuskaet_dubli_i_pustie_kody(): void
    {
        $security = new FakeUnitmanSecurityService('admin-1', true);

        $repoRepository = new class implements RepoRepository {
            public function getById(string $repoId): Repo
            {
                return Repo::addRepo(
                    'repo-1',
                    RepoType::GITLAB->value,
                    'repo',
                    'https://gitlab.example.test',
                    'cipher',
                    '',
                );
            }

            public function save(Repo $repo): void
            {
            }
        };

        $projectList = new class implements CanGetProjectList {
            public function getList(GetProjectList $query): array
            {
                return [];
            }

            public function getListByRepoId(string $repoId): array
            {
                return [
                    new ProjectList(
                        'project-existing',
                        $repoId,
                        'group/existing',
                        'Existing',
                        'main',
                        true,
                        ProjectListStateType::NEW,
                        new NastroikiHukaProekta(false, false, false),
                    ),
                ];
            }
        };

        $projectRepository = new class implements ProjectRepository {
            /** @var Project[] */
            public array $saved = [];

            public function getById(string $id): Project
            {
                throw new \LogicException('not used');
            }

            public function save(Project $project): void
            {
                $this->saved[] = $project;
            }
        };

        $addProject = new AddProjectUseCase(
            new class implements CanFindProjectDouble {
                public function isExistDouble(string $projectCode, string $projectName): bool
                {
                    return false;
                }

                public function isExistDoubleByName(string $projectId, string $projectName): bool
                {
                    return false;
                }
            },
            new MemoryGuidGenerator(['project-api', 'project-web']),
            $projectRepository,
            $security,
        );

        $useCase = new DobavitProektiKRepuUseCase(
            $security,
            $repoRepository,
            $projectList,
            $addProject,
        );

        $result = $useCase->handle(new DobavitProektiKRepu(self::REPO_ID, [
            new DobavlyaemiyProektHranilisha('group/existing'),
            new DobavlyaemiyProektHranilisha('group/api', null, 'main'),
            new DobavlyaemiyProektHranilisha('group/api'),
            new DobavlyaemiyProektHranilisha(''),
            new DobavlyaemiyProektHranilisha('group/web', 'Web Service!'),
        ]));

        self::assertSame(['project-api', 'project-web'], $result->created);
        self::assertSame(
            ['group/existing', 'group/api', ''],
            array_map(static fn($item): string => $item->code, $result->skipped),
        );
        self::assertCount(2, $projectRepository->saved);

        $api = $projectRepository->saved[0];
        self::assertSame('group/api', $api->getCode());
        self::assertSame('group_api', $api->getName());
        self::assertSame('main', $api->getMainBranchName());
        self::assertSame(2048, $api->poluchitMemoryLimit());
        self::assertSame(['main'], $api->poluchitZashishennieVetki());

        $web = $projectRepository->saved[1];
        self::assertSame('group/web', $web->getCode());
        self::assertSame('Web_Service', $web->getName());
        self::assertSame('master', $web->getMainBranchName());
        self::assertSame(2048, $web->poluchitMemoryLimit());
        self::assertSame(['master'], $web->poluchitZashishennieVetki());
    }
}
