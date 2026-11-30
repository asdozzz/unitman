<?php

declare(strict_types=1);

namespace App\Unitman\Tests\Unit\Unit;

use App\Runner\Tests\Support\InMemoryUnitRunnerRepository;
use App\Unitman\Business\Command\Project\AddProject;
use App\Unitman\Business\Command\Unit\Redaktor\PoluchitSsylkuRedaktora;
use App\Unitman\Business\Model\Project;
use App\Unitman\Business\Model\Repo;
use App\Unitman\Business\Model\Unit;
use App\Unitman\Business\Model\Unit\Event\DobavlenProzesVUnit;
use App\Unitman\Business\Model\Unit\Event\KonfigUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\UnitSozdan;
use App\Unitman\Business\Model\Unit\Event\UspehPodgotovkiUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\Event\UspehSborkiUnitaUstanovlen;
use App\Unitman\Business\Model\Unit\UnitId;
use App\Unitman\Business\Port\LichniyToken\LichniyTokenListRepository;
use App\Unitman\Business\Port\Project\ProjectRepository;
use App\Unitman\Business\Port\Project\UmeetPoluchatSpisokProektovDlyPolzovatelya;
use App\Unitman\Business\Port\Project\UmeetProveryatPushTokenom;
use App\Unitman\Business\Port\Redaktor\UmeetPodpisivatSsylkuRedaktora;
use App\Unitman\Business\Port\Repo\RepoRepository;
use App\Unitman\Business\Port\RunnerPublicAddressProvider;
use App\Unitman\Business\Port\RunnerService;
use App\Unitman\Business\Port\Unit\CanGetUnitReadModelById;
use App\Unitman\Business\Port\Unit\UmeetPoluchatTokenRedaktirovaniya;
use App\Unitman\Business\ReadModel\Unit\SpisokUnitovReadModel;
use App\Unitman\Business\UseCase\Unit\Redaktor\OpredelitelRezhimaRedaktora;
use App\Unitman\Business\UseCase\Unit\Redaktor\PoluchitSsylkuRedaktoraQuery;
use App\Unitman\Business\UseCase\Unit\Redaktor\PravilaRedaktora;
use App\Unitman\Business\Utils\IdePort;
use App\Unitman\Tests\Support\FakeUnitmanSecurityService;
use App\Unitman\Tests\Support\InMemoryProjectRepository;
use App\Unitman\Tests\Support\InMemoryUnitRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Персональная ссылка редактора всегда абсолютная.
 *
 * Регрессия: при `redaktorLink = null` query возвращал голый подписанный токен.
 * Фронтенд передаёт значение в `location.replace()` / `window.open()`, поэтому
 * браузер трактовал токен как относительный путь и SPA показывал страницу 404.
 */
final class PoluchitSsylkuRedaktoraQueryTest extends TestCase
{
    private const UNIT_ID = 'unit-1';

    private const PROJECT_ID = 'project-1';

    private const AUTHOR_ID = 'author-1';

    private const RUNNER_ID = 'runner-1';

    private const PUBLIC_ADDRESS = 'https://runner.example.com';

    private const SIGNED = 'payload.signature';

    private const PROJECT_NAME = 'my-app';

    private const MINIMAL_CONFIG = [
        'variables' => [],
        'prepare' => ['echo prepare'],
        'reset_prepare' => ['echo reset'],
        'up' => ['echo up'],
        'down' => ['echo down'],
        'services' => ['web' => []],
    ];

    #[Test]
    public function bez_redaktor_link_v_read_modeli_ssylka_stroitsya_iz_publichnogo_adresa(): void
    {
        $result = $this->query($this->readModel(), $this->podgotovlenniiUnit())
            ->handle(new PoluchitSsylkuRedaktora(self::UNIT_ID));

        // Схема берётся из публичного адреса раннера (https), порт IDE — из env.
        $baza = 'https://'.IdePort::izOkruzheniya().'.unit-name.'.self::PROJECT_NAME.'.runner.example.com';

        self::assertSame($baza.'?redaktorToken='.rawurlencode(self::SIGNED), $result->ssylka);
        self::assertSame('view', $result->redaktorMode);
        self::assertGreaterThan(time(), $result->expiresAt);
    }

    #[Test]
    public function redaktor_link_iz_read_modeli_ispolzuetsya_kak_baza(): void
    {
        $baza = 'https://47000.unit-name.my-app.runner.example.com';

        $result = $this->query(
            $this->readModel()->copyAndUpdateData(['redaktorLink' => $baza]),
            $this->sozdanniiUnit(),
        )->handle(new PoluchitSsylkuRedaktora(self::UNIT_ID));

        self::assertSame($baza.'?redaktorToken='.rawurlencode(self::SIGNED), $result->ssylka);
    }

    #[Test]
    public function nepodgotovlennii_unit_daet_domennuyu_oshibku_vmesto_gologo_tokena(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('unit.podgotovka_ne_zavershena');

        $this->query($this->readModel(), $this->sozdanniiUnit())
            ->handle(new PoluchitSsylkuRedaktora(self::UNIT_ID));
    }

    private function query(SpisokUnitovReadModel $readModel, Unit $unit): PoluchitSsylkuRedaktoraQuery
    {
        $projects = new InMemoryProjectRepository();
        $projects->projects[self::PROJECT_ID] = $this->project();

        $units = new InMemoryUnitRepository();
        $units->save($unit);

        $readModels = new class($readModel) implements CanGetUnitReadModelById {
            public function __construct(private SpisokUnitovReadModel $row)
            {
            }

            public function getById(string $unitId): SpisokUnitovReadModel
            {
                if ($unitId !== $this->row->id) {
                    throw new \DomainException('unit.not_found');
                }

                return $this->row;
            }
        };

        $tokenListRepository = $this->createMock(LichniyTokenListRepository::class);
        $tokenListRepository->method('findByAccountId')->willReturn([]);

        $signer = new class(self::SIGNED) implements UmeetPodpisivatSsylkuRedaktora {
            public function __construct(private string $signed)
            {
            }

            public function podpisat(string $unitId, string $userId, string $mode, int $ttlSeconds): string
            {
                return $this->signed;
            }

            public function proverit(string $ssylka): array
            {
                throw new \LogicException('proverit() в этом сценарии не вызывается');
            }
        };

        $publicAddressProvider = new class(self::RUNNER_ID, self::PUBLIC_ADDRESS) implements RunnerPublicAddressProvider {
            public function __construct(
                private string $runnerId,
                private string $publicAddress,
            ) {
            }

            public function getPublicAddress(string $runnerId): ?string
            {
                return $runnerId === $this->runnerId ? $this->publicAddress : null;
            }
        };

        return new PoluchitSsylkuRedaktoraQuery(
            $units,
            $projects,
            $readModels,
            new OpredelitelRezhimaRedaktora($tokenListRepository, $projects),
            $this->pravila(),
            $signer,
            $this->createMock(RunnerService::class),
            new FakeUnitmanSecurityService(self::AUTHOR_ID, false),
            new InMemoryUnitRunnerRepository([self::UNIT_ID => self::RUNNER_ID]),
            $publicAddressProvider,
        );
    }

    private function pravila(): PravilaRedaktora
    {
        $repoRepository = $this->createMock(RepoRepository::class);
        $repoRepository->method('getById')->willReturn($this->repo());

        $tokenResolver = $this->createMock(UmeetPoluchatTokenRedaktirovaniya::class);
        $pushCheck = $this->createMock(UmeetProveryatPushTokenom::class);
        $spisokProektov = $this->createMock(UmeetPoluchatSpisokProektovDlyPolzovatelya::class);

        return new PravilaRedaktora(
            new FakeUnitmanSecurityService(self::AUTHOR_ID, false),
            $repoRepository,
            $tokenResolver,
            $pushCheck,
            $spisokProektov,
        );
    }

    private function repo(): Repo
    {
        return Repo::addRepo(
            'repo-1',
            'GITLAB',
            'group/repo',
            'https://git.local/group/repo.git',
            'admin-token',
            '',
        );
    }

    private function project(): Project
    {
        return Project::addProject(
            self::PROJECT_ID,
            new AddProject('repo-1', 'group/project', self::PROJECT_NAME, 'main', memoryLimit: 300),
            self::AUTHOR_ID,
        );
    }

    private function readModel(): SpisokUnitovReadModel
    {
        return new SpisokUnitovReadModel(
            self::UNIT_ID,
            self::AUTHOR_ID,
            'author@example.com',
            'unit-name',
            self::PROJECT_ID,
            self::PROJECT_NAME,
            'feature/1',
            [],
            [],
        );
    }

    private function sozdanniiUnit(): Unit
    {
        return $this->rekonstruirovat([
            $this->sozdanie(),
        ]);
    }

    /**
     * Юнит в состоянии PODGOTOVLEN: без этого IDE негде запускать
     * (контейнера юнита ещё нет).
     */
    private function podgotovlenniiUnit(): Unit
    {
        $sborka = $this->prozess('prozes-1', 'SBORKA', 'SUCCESS', 'job-1', 'SUCCESS');
        $podgotovka = $this->prozess('prozes-2', 'PODGOTOVKA', 'SUCCESS', 'job-2', 'SUCCESS');

        return $this->rekonstruirovat([
            $this->sozdanie(),
            new DobavlenProzesVUnit(self::UNIT_ID, $sborka),
            new UspehSborkiUnitaUstanovlen(
                self::UNIT_ID,
                'job-1',
                ['code' => 'USPESHNO_SOBRAN', 'commands' => []],
                $sborka,
            ),
            new KonfigUnitaUstanovlen(self::UNIT_ID, self::MINIMAL_CONFIG),
            new DobavlenProzesVUnit(self::UNIT_ID, $podgotovka),
            new UspehPodgotovkiUnitaUstanovlen(
                self::UNIT_ID,
                'job-2',
                ['code' => 'USPESHNO_PODGOTOVLEN_K_ZAPUSKU', 'commands' => []],
                $podgotovka,
            ),
        ]);
    }

    private function sozdanie(): UnitSozdan
    {
        return new UnitSozdan(
            self::UNIT_ID,
            self::AUTHOR_ID,
            self::PROJECT_ID,
            'unit-name',
            'feature/1',
            ['code' => 'SOZDAN', 'commands' => []],
            [],
            3000,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function prozess(
        string $id,
        string $type,
        string $state,
        string $jobId,
        string $jobState,
    ): array {
        return [
            'id' => $id,
            'userId' => self::AUTHOR_ID,
            'type' => $type,
            'state' => $state,
            'jobs' => [
                [
                    'id' => $jobId,
                    'type' => $type,
                    'state' => $jobState,
                    'steps' => [],
                ],
            ],
        ];
    }

    /**
     * @param list<object> $events
     */
    private function rekonstruirovat(array $events): Unit
    {
        return Unit::reconstituteFromEvents(UnitId::fromString(self::UNIT_ID), $this->potok($events));
    }

    /**
     * @param list<object> $events
     *
     * @return \Generator<int, object, mixed, int>
     */
    private function potok(array $events): \Generator
    {
        foreach ($events as $event) {
            yield $event;
        }

        return count($events);
    }
}
