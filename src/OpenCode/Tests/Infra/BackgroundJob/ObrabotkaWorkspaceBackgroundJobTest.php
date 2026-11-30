<?php

declare(strict_types=1);

namespace App\OpenCode\Tests\Infra\BackgroundJob;

use App\BackgroundJob\Infra\Service\BackgroundJobGroup;
use App\OpenCode\Business\Model\ProektWorkspace;
use App\OpenCode\Business\Model\StatusWorkspace;
use App\OpenCode\Business\Model\WorkspacePendingUpdate;
use App\OpenCode\Business\Port\UmeetProveryatRekvizityOpenCode;
use App\OpenCode\Business\Port\UmeetUpravlyatFaylamiWorkspace;
use App\OpenCode\Business\Port\UmeetUpravlyatProektamiWorkspace;
use App\OpenCode\Business\Port\UmeetUpravlyatWorkspace;
use App\OpenCode\Business\Port\UmeetVypolnyatHodOpenCode;
use App\OpenCode\Business\Port\UuidGenerator;
use App\OpenCode\Business\Utils\OpredelitelModeliHodaOpenCode;
use App\OpenCode\Business\Workspace\Port\WorkspaceSessionRepository;
use App\OpenCode\Business\Workspace\Port\WorkspaceTurnRepository;
use App\OpenCode\Business\Workspace\Utils\ZapuskatelHodaWorkspace;
use App\OpenCode\Infra\BackgroundJob\ObrabotkaWorkspace\ObrabotkaWorkspaceBackgroundJob;
use App\OpenCode\Tests\Support\FabrikaWorkspace;
use App\OpenCode\Tests\Support\ImitaciyaUpravleniyaFaylamiWorkspace;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Сверка lifecycle workspace на единственном агрегате.
 *
 * Легаси-репозитория в зависимостях больше нет: любой транзитный статус
 * доводится только через `opencode_workspace_session`.
 */
final class ObrabotkaWorkspaceBackgroundJobTest extends TestCase
{
    #[Test]
    public function parametri_zadachi_sootvetstvuyut_kontraktu(): void
    {
        $job = $this->job($this->createMock(WorkspaceSessionRepository::class));

        self::assertSame('opencode_workspace_reconcile', $job->getName());
        self::assertSame(BackgroundJobGroup::timers, $job->getGroup());
        self::assertSame(5, $job->getDelay());
        self::assertSame(1, $job->getProcessNum());
    }

    #[Test]
    public function uspeshnoe_sozdanie_perevodit_v_running_i_zapuskaet_pervyi_prompt(): void
    {
        $creating = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::CREATING);
        $running = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::RUNNING);

        $repository = $this->createMock(WorkspaceSessionRepository::class);
        $repository->expects($this->once())
            ->method('findAktivnieVTranzite')
            ->with(50)
            ->willReturn([$creating]);
        $repository->expects($this->once())
            ->method('perevestiStatus')
            ->with('workspace-1', [StatusWorkspace::CREATING], StatusWorkspace::RUNNING)
            ->willReturn(true);
        $repository->method('getById')->with('workspace-1')->willReturn($running);
        // Первый update — из запускателя хода, второй — фиксация старта промпта.
        $repository->expects($this->exactly(2))->method('update');

        $manager = $this->createMock(UmeetUpravlyatWorkspace::class);
        $manager->method('poluchitRezultatOperacii')
            ->willReturn(new \App\OpenCode\Business\ReadModel\RezultatOperaciiWorkspace(UmeetUpravlyatWorkspace::RESULT_SUCCESS));

        $runner = $this->createMock(UmeetVypolnyatHodOpenCode::class);
        $runner->expects($this->once())->method('nachatHod')->willReturn('workflow-1');

        $job = $this->job(
            $repository,
            $manager,
            $this->launcher($repository, $runner),
        );

        self::assertTrue($job->run());
        self::assertNotNull($running->getWorkspace()->getInitialPromptStartedAt());
    }

    #[Test]
    public function uspeshnaya_arhivaciya_stavit_archived_i_priznak_arhiva(): void
    {
        $archiving = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::ARCHIVING);
        $archived = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::ARCHIVED);

        $repository = $this->createMock(WorkspaceSessionRepository::class);
        $repository->method('findAktivnieVTranzite')->willReturn([$archiving]);
        $repository->expects($this->once())
            ->method('perevestiStatus')
            ->with('workspace-1', [StatusWorkspace::ARCHIVING], StatusWorkspace::ARCHIVED)
            ->willReturn(true);
        $repository->method('getById')->willReturn($archived);
        $repository->expects($this->once())->method('update');

        $manager = $this->createMock(UmeetUpravlyatWorkspace::class);
        $manager->method('poluchitRezultatOperacii')
            ->willReturn(new \App\OpenCode\Business\ReadModel\RezultatOperaciiWorkspace(UmeetUpravlyatWorkspace::RESULT_SUCCESS));

        $job = $this->job($repository, $manager);

        self::assertTrue($job->run());
        self::assertTrue($archived->estArhiv());
    }

    #[Test]
    public function uspeshnoe_udalenie_udalyayet_zapisi_bd(): void
    {
        $deleting = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::DELETING);

        $repository = $this->createMock(WorkspaceSessionRepository::class);
        $repository->method('findAktivnieVTranzite')->willReturn([$deleting]);
        $repository->expects($this->once())->method('delete')->with('workspace-1');

        $manager = $this->createMock(UmeetUpravlyatWorkspace::class);
        $manager->method('poluchitRezultatOperacii')
            ->willReturn(new \App\OpenCode\Business\ReadModel\RezultatOperaciiWorkspace(UmeetUpravlyatWorkspace::RESULT_SUCCESS));

        $job = $this->job($repository, $manager);

        self::assertTrue($job->run());
    }

    #[Test]
    public function udalenie_workspace_snachala_udalyayet_artefakty(): void
    {
        $deleting = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::DELETING);
        $porjadok = [];

        $fayly = $this->createMock(UmeetUpravlyatFaylamiWorkspace::class);
        $fayly->expects($this->once())
            ->method('udalitFajlyWorkspace')
            ->with('workspace-1')
            ->willReturnCallback(static function () use (&$porjadok): void {
                $porjadok[] = 'artifacts';
            });

        $repository = $this->createMock(WorkspaceSessionRepository::class);
        $repository->method('findAktivnieVTranzite')->willReturn([$deleting]);
        $repository->expects($this->once())
            ->method('delete')
            ->with('workspace-1')
            ->willReturnCallback(static function () use (&$porjadok): void {
                $porjadok[] = 'workspace';
            });

        $manager = $this->createMock(UmeetUpravlyatWorkspace::class);
        $manager->method('poluchitRezultatOperacii')
            ->willReturn(new \App\OpenCode\Business\ReadModel\RezultatOperaciiWorkspace(UmeetUpravlyatWorkspace::RESULT_SUCCESS));

        $job = $this->job($repository, $manager, null, $fayly);

        self::assertTrue($job->run());
        self::assertSame(['artifacts', 'workspace'], $porjadok);
    }

    #[Test]
    public function oshibka_udaleniya_artefaktov_ne_blokiruet_udalenie_sessii(): void
    {
        $deleting = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::DELETING);

        $fayly = $this->createMock(UmeetUpravlyatFaylamiWorkspace::class);
        $fayly->expects($this->once())
            ->method('udalitFajlyWorkspace')
            ->with('workspace-1')
            ->willThrowException(new \RuntimeException('storage down'));

        $repository = $this->createMock(WorkspaceSessionRepository::class);
        $repository->method('findAktivnieVTranzite')->willReturn([$deleting]);
        $repository->expects($this->once())->method('delete')->with('workspace-1');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with(
                'opencode.workspace.files_delete_failed',
                $this->callback(static fn (array $context): bool => $context['workspaceId'] === 'workspace-1'
                    && $context['exception'] instanceof \RuntimeException),
            );

        $manager = $this->createMock(UmeetUpravlyatWorkspace::class);
        $manager->method('poluchitRezultatOperacii')
            ->willReturn(new \App\OpenCode\Business\ReadModel\RezultatOperaciiWorkspace(UmeetUpravlyatWorkspace::RESULT_SUCCESS));

        $job = $this->job($repository, $manager, null, $fayly, $logger);

        self::assertTrue($job->run());
    }

    #[Test]
    public function oshibka_operacii_perevodit_v_error(): void
    {
        $creating = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::CREATING);
        $error = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::ERROR);

        $repository = $this->createMock(WorkspaceSessionRepository::class);
        $repository->method('findAktivnieVTranzite')->willReturn([$creating]);
        $repository->expects($this->once())
            ->method('perevestiStatus')
            ->with('workspace-1', [StatusWorkspace::CREATING], StatusWorkspace::ERROR)
            ->willReturn(true);
        $repository->method('getById')->with('workspace-1')->willReturn($error);
        $repository->expects($this->once())->method('update');

        $manager = $this->createMock(UmeetUpravlyatWorkspace::class);
        $manager->method('poluchitRezultatOperacii')
            ->willReturn(new \App\OpenCode\Business\ReadModel\RezultatOperaciiWorkspace(UmeetUpravlyatWorkspace::RESULT_FAILURE));

        $job = $this->job($repository, $manager);

        self::assertTrue($job->run());
        self::assertSame('opencode.workspace.operation_failed', $error->getWorkspace()->getErrorKey());
    }

    #[Test]
    public function uspeshnoe_obnovlenie_dobavlyaet_proekty_i_otmechaet_fayly(): void
    {
        $running = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::RUNNING);
        $running->getWorkspace()->otmetitStartPervogoPrompta(time());

        $pending = new WorkspacePendingUpdate(
            WorkspacePendingUpdate::KIND_PROJECT_AND_FILES,
            [FabrikaWorkspace::proekt('project-2', 'web', 'apps/web', true, 1, 'develop')],
            [['fileId' => 'file-1', 'name' => 'notes.txt']],
            [],
            false,
        );

        $repository = $this->createMock(WorkspaceSessionRepository::class);
        $repository->method('findAktivnieVTranzite')->willReturn([$running]);
        $repository->method('findPendingUpdate')
            ->with('workspace-1')
            ->willReturn(['workflowId' => 'wf-update', 'payload' => $pending->toArray()]);
        $repository->expects($this->once())->method('update');
        $repository->expects($this->once())->method('deletePendingUpdate')->with('workspace-1');

        $manager = $this->createMock(UmeetUpravlyatWorkspace::class);
        $manager->method('poluchitRezultatOperacii')
            ->willReturn(new \App\OpenCode\Business\ReadModel\RezultatOperaciiWorkspace(UmeetUpravlyatWorkspace::RESULT_SUCCESS));

        $fayly = new ImitaciyaUpravleniyaFaylamiWorkspace();

        $job = $this->job($repository, $manager, null, $fayly);

        self::assertTrue($job->run());

        $workspace = $running->getWorkspace();
        self::assertSame(
            ['project-1', 'project-2'],
            array_map(static fn (ProektWorkspace $project): string => $project->projectId, $workspace->getProjects()),
        );
        self::assertSame('', $workspace->getOperation());
        self::assertNull($workspace->getErrorKey());
        self::assertSame(['file-1'], $fayly->primenennye());
    }

    #[Test]
    public function oshibka_obnovleniya_otkatyvaet_fayly_i_ostavlyaet_running(): void
    {
        $running = FabrikaWorkspace::workspaceSessionVStatuse(StatusWorkspace::RUNNING);
        $running->getWorkspace()->otmetitStartPervogoPrompta(time());

        $pending = new WorkspacePendingUpdate(
            WorkspacePendingUpdate::KIND_FILES,
            [],
            [['fileId' => 'file-1', 'name' => 'notes.txt']],
            [],
            false,
        );

        $repository = $this->createMock(WorkspaceSessionRepository::class);
        $repository->method('findAktivnieVTranzite')->willReturn([$running]);
        $repository->method('findPendingUpdate')
            ->with('workspace-1')
            ->willReturn(['workflowId' => 'wf-update', 'payload' => $pending->toArray()]);
        $repository->expects($this->once())->method('update');
        $repository->expects($this->once())->method('deletePendingUpdate')->with('workspace-1');

        $manager = $this->createMock(UmeetUpravlyatWorkspace::class);
        $manager->method('poluchitRezultatOperacii')
            ->willReturn(new \App\OpenCode\Business\ReadModel\RezultatOperaciiWorkspace(UmeetUpravlyatWorkspace::RESULT_FAILURE));

        $fayly = new ImitaciyaUpravleniyaFaylamiWorkspace();

        $job = $this->job($repository, $manager, null, $fayly);

        self::assertTrue($job->run());

        $workspace = $running->getWorkspace();
        self::assertSame(StatusWorkspace::RUNNING, $workspace->getStatus());
        self::assertSame('opencode.workspace.update_failed', $workspace->getErrorKey());
        self::assertSame('', $workspace->getOperation());
        self::assertSame(['file-1'], $fayly->udalennye());
        self::assertSame([], $fayly->primenennye());
    }

    #[Test]
    public function pustaya_vyborka_ne_oshibka(): void
    {
        $repository = $this->createMock(WorkspaceSessionRepository::class);
        $repository->expects($this->once())->method('findAktivnieVTranzite')->with(50)->willReturn([]);
        $repository->expects($this->never())->method('delete');

        self::assertTrue($this->job($repository)->run());
    }

    private function job(
        WorkspaceSessionRepository $repository,
        ?UmeetUpravlyatWorkspace $manager = null,
        ?ZapuskatelHodaWorkspace $launcher = null,
        ?UmeetUpravlyatFaylamiWorkspace $fayly = null,
        ?LoggerInterface $logger = null,
    ): ObrabotkaWorkspaceBackgroundJob {
        return new ObrabotkaWorkspaceBackgroundJob(
            $repository,
            $manager ?? $this->createMock(UmeetUpravlyatWorkspace::class),
            $logger ?? $this->createMock(LoggerInterface::class),
            $fayly,
            $launcher,
        );
    }

    private function launcher(
        WorkspaceSessionRepository $workspaces,
        UmeetVypolnyatHodOpenCode $runner,
    ): ZapuskatelHodaWorkspace {
        $uuid = $this->createMock(UuidGenerator::class);
        $uuid->method('makeGuid')->willReturnOnConsecutiveCalls('turn-1', 'workflow-1');

        $credentials = $this->createMock(UmeetProveryatRekvizityOpenCode::class);
        $credentials->method('razreshitModel')->willReturn('default-model');

        $projectami = $this->createMock(UmeetUpravlyatProektamiWorkspace::class);
        $projectami->method('estDostupKProektam')->willReturn(true);

        $turns = $this->createMock(WorkspaceTurnRepository::class);
        $turns->method('sleduyushiiSeq')->willReturn(1);
        $turns->method('findBySessionId')->willReturn([]);
        $turns->expects($this->once())->method('save');

        return new ZapuskatelHodaWorkspace(
            $turns,
            $workspaces,
            $runner,
            $uuid,
            new OpredelitelModeliHodaOpenCode($credentials),
            $projectami,
        );
    }
}
