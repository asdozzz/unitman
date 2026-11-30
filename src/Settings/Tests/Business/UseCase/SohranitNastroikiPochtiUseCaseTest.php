<?php

declare(strict_types=1);

namespace App\Settings\Tests\Business\UseCase;

use App\Settings\Business\Command\SohranitNastroikiPochti;
use App\Settings\Business\Exception\NastroikiPochtiNevalidny;
use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;
use App\Settings\Business\UseCase\SohranitNastroikiPochtiUseCase;
use App\Settings\Business\Utils\ProverkaPravAdministratora;
use App\Settings\Tests\Support\InMemoryNastroikiPochtiRepository;
use App\Settings\Tests\Support\PravaAdministratoraStub;
use App\Settings\Tests\Support\ShifrParolyaPochtyStub;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class SohranitNastroikiPochtiUseCaseTest extends TestCase
{
    #[Test]
    public function ne_administrator_poluchaet_403(): void
    {
        $useCase = new SohranitNastroikiPochtiUseCase(
            new InMemoryNastroikiPochtiRepository(),
            new ShifrParolyaPochtyStub(),
            new ProverkaPravAdministratora(new PravaAdministratoraStub(false)),
        );

        $this->expectException(AccessDeniedHttpException::class);

        $useCase->handle($this->command());
    }

    #[Test]
    public function pustoi_parol_sohranyaet_sushchestvuyushchii_shifr(): void
    {
        $repository = new InMemoryNastroikiPochtiRepository(
            $this->existing('existing-cipher'),
        );
        $shifr = new ShifrParolyaPochtyStub();

        $useCase = $this->useCase($repository, $shifr);

        $model = $useCase->handle($this->command(password: ''));

        self::assertTrue($model->hasPassword);
        self::assertSame('existing-cipher', $repository->find()?->getPasswordCipher());
        self::assertSame([], $shifr->zashifrovano, 'Пустой пароль не должен шифроваться.');
        self::assertSame(1, $repository->saveCount);
    }

    #[Test]
    public function nepustoi_parol_shifruetsya_s_aad(): void
    {
        $repository = new InMemoryNastroikiPochtiRepository($this->existing('old-cipher'));
        $shifr = new ShifrParolyaPochtyStub();

        $useCase = $this->useCase($repository, $shifr);

        $useCase->handle($this->command(password: 'new-secret'));

        self::assertSame(
            [['plain' => 'new-secret', 'aad' => NastroikiPochti::AAD_PAROLYA]],
            $shifr->zashifrovano,
        );
        self::assertSame('cipher:new-secret', $repository->find()?->getPasswordCipher());
    }

    #[Test]
    public function clear_password_ochishchaet_shifr_i_prioritetnee_parolya(): void
    {
        $repository = new InMemoryNastroikiPochtiRepository($this->existing('old-cipher'));
        $shifr = new ShifrParolyaPochtyStub();

        $useCase = $this->useCase($repository, $shifr);

        $useCase->handle($this->command(password: 'ignored', clearPassword: true));

        self::assertNull($repository->find()?->getPasswordCipher());
        self::assertSame([], $shifr->zashifrovano, 'clearPassword должен победить password.');
    }

    #[Test]
    public function updated_at_monotonno_rastet(): void
    {
        $previousUpdatedAt = time() + 100;
        $repository = new InMemoryNastroikiPochtiRepository(
            $this->existing('cipher', $previousUpdatedAt),
        );

        $useCase = $this->useCase($repository, new ShifrParolyaPochtyStub());

        $model = $useCase->handle($this->command(password: ''));

        self::assertSame($previousUpdatedAt + 1, $model->updatedAt);
        self::assertGreaterThan($previousUpdatedAt, $repository->find()?->getUpdatedAt() ?? 0);
    }

    #[Test]
    public function model_maskirovana_i_ne_soderzhit_shifr(): void
    {
        $repository = new InMemoryNastroikiPochtiRepository($this->existing('secret-cipher'));

        $useCase = $this->useCase($repository, new ShifrParolyaPochtyStub());

        $array = $useCase->handle($this->command(password: 'fresh-secret'))->toArray();

        self::assertArrayNotHasKey('password', $array);
        self::assertArrayNotHasKey('passwordCipher', $array);
        self::assertArrayNotHasKey('password_cipher', $array);
        self::assertSame(true, $array['hasPassword']);
        self::assertStringNotContainsString('fresh-secret', json_encode($array, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('cipher', json_encode($array, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function username_bez_parolya_daet_oshibku_polya_password(): void
    {
        $repository = new InMemoryNastroikiPochtiRepository();

        $useCase = $this->useCase($repository, new ShifrParolyaPochtyStub());

        try {
            $useCase->handle($this->command(username: 'user', password: ''));
            self::fail('Ожидалось исключение валидации');
        } catch (NastroikiPochtiNevalidny $exception) {
            self::assertSame(['password'], $exception->getFields());
        }

        self::assertSame(0, $repository->saveCount);
    }

    #[Test]
    public function nevalidnyi_encryption_daet_domain_oshibku(): void
    {
        $useCase = $this->useCase(
            new InMemoryNastroikiPochtiRepository(),
            new ShifrParolyaPochtyStub(),
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.invalid_encryption');

        $useCase->handle($this->command(encryption: 'starttls'));
    }

    private function useCase(
        InMemoryNastroikiPochtiRepository $repository,
        ShifrParolyaPochtyStub $shifr,
    ): SohranitNastroikiPochtiUseCase {
        return new SohranitNastroikiPochtiUseCase(
            $repository,
            $shifr,
            new ProverkaPravAdministratora(new PravaAdministratoraStub(true)),
        );
    }

    private function command(
        string $host = 'smtp.example.com',
        int $port = 587,
        string $encryption = 'tls',
        string $username = '',
        ?string $password = null,
        bool $clearPassword = false,
        string $fromAddress = 'noreply@example.com',
        string $fromName = 'Unitman',
    ): SohranitNastroikiPochti {
        return new SohranitNastroikiPochti(
            enabled: true,
            host: $host,
            port: $port,
            encryption: $encryption,
            username: $username,
            password: $password,
            clearPassword: $clearPassword,
            fromAddress: $fromAddress,
            fromName: $fromName,
        );
    }

    private function existing(string $cipher, int $updatedAt = 5): NastroikiPochti
    {
        return NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            'user',
            $cipher,
            'noreply@example.com',
            'Unitman',
            $updatedAt,
        );
    }
}
