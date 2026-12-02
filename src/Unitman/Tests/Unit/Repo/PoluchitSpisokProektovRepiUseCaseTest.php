<?php

declare(strict_types=1);

namespace App\Unitman\Tests\Unit\Repo;

use App\Unitman\Business\Command\Repo\PoluchitSpisokProektovRepi;
use App\Unitman\Business\Model\Repo;
use App\Unitman\Business\Model\Repo\RepoType;
use App\Unitman\Business\Port\Repo\RepoRepository;
use App\Unitman\Business\Port\Repo\UmeetPoluchatSpisokProektovHranilisha;
use App\Unitman\Business\Port\Repo\UmeetPoluchatUrlHranilisha;
use App\Unitman\Business\ReadModel\ProektHranilisha;
use App\Unitman\Business\UseCase\Repo\PoluchitSpisokProektovRepiUseCase;
use App\Unitman\Infra\Adapter\MemoryGuidGenerator;
use App\Unitman\Infra\Adapter\PersonalTokenOpenSslShifr;
use App\Unitman\Tests\Support\FakeUnitmanSecurityService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PoluchitSpisokProektovRepiUseCaseTest extends TestCase
{
    private const TOKEN = 'PREVIEW-TOKEN-12345678';

    private function shifr(): PersonalTokenOpenSslShifr
    {
        return PersonalTokenOpenSslShifr::fromBase64Key(base64_encode(str_repeat("\0", 32)));
    }

    #[Test]
    public function preview_po_tokenu_stroit_vremenniy_repo_i_ne_chitaet_bd(): void
    {
        $adapter = new class implements UmeetPoluchatSpisokProektovHranilisha {
            public ?Repo $repo = null;

            public function poluchitSpisokProektovHranilisha(Repo $repo, ?string $query): array
            {
                $this->repo = $repo;

                return [new ProektHranilisha('group/api', 'Group / API', 'main')];
            }
        };

        $repoRepository = new class implements RepoRepository {
            public bool $called = false;

            public function getById(string $repoId): Repo
            {
                $this->called = true;
                throw new \RuntimeException('БД не должна читаться в preview-режиме');
            }

            public function save(Repo $repo): void
            {
            }
        };

        $useCase = new PoluchitSpisokProektovRepiUseCase(
            $repoRepository,
            $adapter,
            new FakeUnitmanSecurityService('admin-1', true),
            new MemoryGuidGenerator(['preview-repo-uuid']),
            $this->shifr(),
            new class implements UmeetPoluchatUrlHranilisha {
                public function poluchitUrlHranilisha(RepoType $repoType, ?string $repoUrl): string
                {
                    return 'https://gitlab.example.test';
                }
            },
        );

        $result = $useCase->handle(new PoluchitSpisokProektovRepi(
            repoType: RepoType::GITLAB->value,
            repoUrl: 'https://gitlab.example.test',
            token: self::TOKEN,
        ));

        self::assertFalse($repoRepository->called);
        self::assertCount(1, $result);
        self::assertSame('main', $result[0]->defaultBranch);
        self::assertNotNull($adapter->repo);
        self::assertSame(RepoType::GITLAB, $adapter->repo->getType());
        self::assertSame('https://gitlab.example.test', $adapter->repo->getCredentials()->url);
        self::assertSame(self::TOKEN, $adapter->repo->rasshifrovatToken($this->shifr()));
        self::assertSame('5678', $adapter->repo->getTokenHint());
    }

    #[Test]
    public function preview_zapreshchen_ne_adminu(): void
    {
        $useCase = new PoluchitSpisokProektovRepiUseCase(
            new class implements RepoRepository {
                public function getById(string $repoId): Repo
                {
                    throw new \LogicException('not used');
                }

                public function save(Repo $repo): void
                {
                }
            },
            new class implements UmeetPoluchatSpisokProektovHranilisha {
                public function poluchitSpisokProektovHranilisha(Repo $repo, ?string $query): array
                {
                    throw new \LogicException('adapter must not be called');
                }
            },
            new FakeUnitmanSecurityService('user-1', false),
            new MemoryGuidGenerator(['preview-repo-uuid']),
            $this->shifr(),
            new class implements UmeetPoluchatUrlHranilisha {
                public function poluchitUrlHranilisha(RepoType $repoType, ?string $repoUrl): string
                {
                    return 'https://gitlab.example.test';
                }
            },
        );

        $this->expectException(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException::class);

        $useCase->handle(new PoluchitSpisokProektovRepi(
            repoType: RepoType::GITLAB->value,
            repoUrl: 'https://gitlab.example.test',
            token: self::TOKEN,
        ));
    }
}
