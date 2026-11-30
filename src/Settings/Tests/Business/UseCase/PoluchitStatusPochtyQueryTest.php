<?php

declare(strict_types=1);

namespace App\Settings\Tests\Business\UseCase;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;
use App\Settings\Business\UseCase\PoluchitStatusPochtyQuery;
use App\Settings\Business\Utils\DeystvuyushchieNastroikiPochti;
use App\Settings\Business\Utils\ProverkaPravAdministratora;
use App\Settings\Tests\Support\InMemoryNastroikiPochtiRepository;
use App\Settings\Tests\Support\PravaAdministratoraStub;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class PoluchitStatusPochtyQueryTest extends TestCase
{
    #[Test]
    public function ne_administrator_poluchaet_403(): void
    {
        $query = new PoluchitStatusPochtyQuery(
            $this->resolver(null, 'null://null'),
            new ProverkaPravAdministratora(new PravaAdministratoraStub(false)),
        );

        $this->expectException(AccessDeniedHttpException::class);

        $query->handle();
    }

    #[Test]
    public function vozvratyvaet_istochnik_i_missing_fields(): void
    {
        $incomplete = NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            'user',
            null,
            'noreply@example.com',
            'Unitman',
            1,
        );

        $query = new PoluchitStatusPochtyQuery(
            $this->resolver($incomplete, 'smtp://env.example.com:25'),
            new ProverkaPravAdministratora(new PravaAdministratoraStub(true)),
        );

        $model = $query->handle();

        self::assertSame('env', $model->source);
        self::assertTrue($model->configured);
        self::assertSame(['password'], $model->missingFields);
        self::assertSame(
            ['source' => 'env', 'configured' => true, 'missingFields' => ['password']],
            $model->toArray(),
        );
    }

    #[Test]
    public function bez_konfiguracii_daet_none(): void
    {
        $query = new PoluchitStatusPochtyQuery(
            $this->resolver(null, 'null://null'),
            new ProverkaPravAdministratora(new PravaAdministratoraStub(true)),
        );

        $model = $query->handle();

        self::assertSame('none', $model->source);
        self::assertFalse($model->configured);
        self::assertSame([], $model->missingFields);
    }

    private function resolver(?NastroikiPochti $settings, string $dsn): DeystvuyushchieNastroikiPochti
    {
        return new DeystvuyushchieNastroikiPochti(
            new InMemoryNastroikiPochtiRepository($settings),
            $dsn,
        );
    }
}
