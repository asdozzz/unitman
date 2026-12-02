<?php

namespace App\Unitman\Tests\UseCase\Proekt;

use App\Unitman\Business\Command\Project\UpdateProjectData;
use App\Unitman\Business\Model\Account;
use App\Unitman\Business\Port\UnitmanSecurityService;
use App\Unitman\Business\UseCase\Project\UpdateProjectDataUseCase;
use App\Unitman\Infra\Repository\Project\SqlProjectListRepository;
use PHPUnit\Framework\Attributes\Test;
use Ramsey\Uuid\Uuid;

final class DannieProektaIzmeneniTest extends AbstractProjectUseCase
{
    #[Test]
    function dannie_proekta_izmeneni()
    {
        [$projectId, $projectListRepo] = $this->podgotovitProekt();

        $command = new UpdateProjectData($projectId, 'Units2', memoryLimit: 500);
        $useCase = self::$container->get(UpdateProjectDataUseCase::class);
        $useCase->handle($command);

        $project = $projectListRepo->getById($projectId);

        $this->assertEquals($project->name, 'Units2');
        $this->assertEquals($project->memoryLimit, 500);
    }

    #[Test]
    function dannie_proekta_izmeneni_s_osnovnoi_vetkoi()
    {
        [$projectId, $projectListRepo] = $this->podgotovitProekt();

        $command = new UpdateProjectData($projectId, 'Units2', memoryLimit: 500, mainBranch: 'develop');
        $useCase = self::$container->get(UpdateProjectDataUseCase::class);
        $useCase->handle($command);

        $project = $projectListRepo->getById($projectId);

        $this->assertEquals($project->name, 'Units2');
        $this->assertEquals($project->memoryLimit, 500);
        $this->assertEquals($project->mainBranch, 'develop');
    }

    #[Test]
    function osnovnaya_vetka_ne_menyaetsya_pri_null()
    {
        [$projectId, $projectListRepo] = $this->podgotovitProekt();

        $command = new UpdateProjectData($projectId, 'Units2', memoryLimit: 500, mainBranch: null);
        $useCase = self::$container->get(UpdateProjectDataUseCase::class);
        $useCase->handle($command);

        $project = $projectListRepo->getById($projectId);

        $this->assertEquals($project->mainBranch, 'main');
    }

    #[Test]
    function osnovnaya_vetka_obrezhetsya_trim()
    {
        [$projectId, $projectListRepo] = $this->podgotovitProekt();

        $command = new UpdateProjectData($projectId, 'Units2', memoryLimit: 500, mainBranch: ' develop ');
        $useCase = self::$container->get(UpdateProjectDataUseCase::class);
        $useCase->handle($command);

        $project = $projectListRepo->getById($projectId);

        $this->assertEquals($project->mainBranch, 'develop');
    }

    #[Test]
    function pustaya_osnovnaya_vetka_otklonyaetsya()
    {
        [$projectId, $projectListRepo] = $this->podgotovitProekt();

        $command = new UpdateProjectData($projectId, 'Units2', memoryLimit: 500, mainBranch: '');
        $useCase = self::$container->get(UpdateProjectDataUseCase::class);

        try {
            $useCase->handle($command);
            $this->fail('Ожидалась ошибка project.branch_invalid');
        } catch (\DomainException $exception) {
            $this->assertSame('project.branch_invalid', $exception->getMessage());
        }

        $project = $projectListRepo->getById($projectId);
        $this->assertEquals($project->name, $this->imyaProekta);
        $this->assertEquals($project->mainBranch, 'main');
    }

    #[Test]
    function nekorektnaya_osnovnaya_vetka_otklonyaetsya()
    {
        [$projectId, $projectListRepo] = $this->podgotovitProekt();

        $command = new UpdateProjectData($projectId, 'Units2', memoryLimit: 500, mainBranch: 'bad..name');
        $useCase = self::$container->get(UpdateProjectDataUseCase::class);

        try {
            $useCase->handle($command);
            $this->fail('Ожидалась ошибка project.branch_invalid');
        } catch (\DomainException $exception) {
            $this->assertSame('project.branch_invalid', $exception->getMessage());
        }

        $project = $projectListRepo->getById($projectId);
        $this->assertEquals($project->name, $this->imyaProekta);
        $this->assertEquals($project->mainBranch, 'main');
    }

    /**
     * @return array{0: string, 1: SqlProjectListRepository}
     */
    private function podgotovitProekt(): array
    {
        $repoId = Uuid::uuid7()->toString();
        $adminId = Uuid::uuid7()->toString();

        $securityService = $this->getMockBuilder(UnitmanSecurityService::class)->getMock();
        $securityService->expects($this->any())->method('isAdmin')->willReturn(true);
        $securityService->expects($this->any())->method('getCurrentUserId')->willReturn($adminId);
        // Без этого стаба мок возвращает Account с неинициализированными
        // readonly-свойствами и проекция websocket-событий падает.
        $securityService->expects($this->any())->method('getSystemUser')->willReturn(new Account($adminId, 'asd@asd.ru', false));
        self::$container->set(UnitmanSecurityService::class, $securityService);

        $this->imyaProekta = $this->poluchitUnikalnoeImyaProekta();
        $projectId = $this->addProject($repoId, $this->poluchitUnikalnyiKodProekta(), $this->imyaProekta, 'main', $adminId);

        $projectListRepo = self::$container->get(SqlProjectListRepository::class);
        /** @var SqlProjectListRepository $projectListRepo */

        return [$projectId, $projectListRepo];
    }

    private string $imyaProekta = '';
}
