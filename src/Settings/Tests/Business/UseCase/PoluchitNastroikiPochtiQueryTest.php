<?php

declare(strict_types=1);

namespace App\Settings\Tests\Business\UseCase;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;
use App\Settings\Business\UseCase\PoluchitNastroikiPochtiQuery;
use App\Settings\Business\Utils\ProverkaPravAdministratora;
use App\Settings\Tests\Support\InMemoryNastroikiPochtiRepository;
use App\Settings\Tests\Support\PravaAdministratoraStub;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class PoluchitNastroikiPochtiQueryTest extends TestCase
{
    #[Test]
    public function ne_administrator_poluchaet_403(): void
    {
        $query = new PoluchitNastroikiPochtiQuery(
            new InMemoryNastroikiPochtiRepository(),
            new ProverkaPravAdministratora(new PravaAdministratoraStub(false)),
        );

        $this->expectException(AccessDeniedHttpException::class);

        $query->handle();
    }

    #[Test]
    public function bez_stroki_vozvrashchaet_defaulty(): void
    {
        $query = new PoluchitNastroikiPochtiQuery(
            new InMemoryNastroikiPochtiRepository(),
            new ProverkaPravAdministratora(new PravaAdministratoraStub(true)),
        );

        $model = $query->handle();

        self::assertFalse($model->enabled);
        self::assertSame('', $model->host);
        self::assertSame(587, $model->port);
        self::assertSame('tls', $model->encryption);
        self::assertFalse($model->hasPassword);
        self::assertSame(0, $model->updatedAt);
    }

    #[Test]
    public function vozvratyvaet_bd_nastroiki_bez_parolya(): void
    {
        $settings = NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            465,
            ShifrovaniePochty::SSL,
            'user',
            'top-secret-cipher',
            'noreply@example.com',
            'Unitman',
            42,
        );

        $query = new PoluchitNastroikiPochtiQuery(
            new InMemoryNastroikiPochtiRepository($settings),
            new ProverkaPravAdministratora(new PravaAdministratoraStub(true)),
        );

        $model = $query->handle();
        $array = $model->toArray();

        self::assertTrue($model->enabled);
        self::assertSame('smtp.example.com', $model->host);
        self::assertSame(465, $model->port);
        self::assertSame('ssl', $model->encryption);
        self::assertTrue($model->hasPassword);
        self::assertSame(42, $model->updatedAt);

        self::assertArrayNotHasKey('password', $array);
        self::assertArrayNotHasKey('passwordCipher', $array);
        self::assertArrayNotHasKey('password_cipher', $array);
        self::assertSame(true, $array['hasPassword']);
        self::assertStringNotContainsString('top-secret-cipher', json_encode($array, JSON_THROW_ON_ERROR));
    }
}
