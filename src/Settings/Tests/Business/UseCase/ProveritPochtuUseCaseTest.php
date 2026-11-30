<?php

declare(strict_types=1);

namespace App\Settings\Tests\Business\UseCase;

use App\Settings\Business\Command\ProveritPochtu;
use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;
use App\Settings\Business\UseCase\ProveritPochtuUseCase;
use App\Settings\Business\Utils\DeystvuyushchieNastroikiPochti;
use App\Settings\Business\Utils\ProverkaPravAdministratora;
use App\Settings\Tests\Support\EmailAdministratoraStub;
use App\Settings\Tests\Support\InMemoryNastroikiPochtiRepository;
use App\Settings\Tests\Support\MailerStub;
use App\Settings\Tests\Support\PravaAdministratoraStub;
use App\Settings\Tests\Support\TranslatorStub;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class ProveritPochtuUseCaseTest extends TestCase
{
    #[Test]
    public function ne_administrator_poluchaet_403(): void
    {
        $useCase = $this->useCase(
            admin: false,
            settings: $this->complete(),
            dsn: 'smtp://env.example.com:25',
            mailer: new MailerStub(),
        );

        $this->expectException(AccessDeniedHttpException::class);

        $useCase->handle(new ProveritPochtu('admin@example.com'));
    }

    #[Test]
    public function bez_konfiguracii_daet_not_configured(): void
    {
        $useCase = $this->useCase(
            admin: true,
            settings: null,
            dsn: 'null://null',
            mailer: new MailerStub(),
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.not_configured');

        $useCase->handle(new ProveritPochtu('admin@example.com'));
    }

    #[Test]
    public function otpravlyaet_pismo_na_ukazannyi_email(): void
    {
        $mailer = new MailerStub();

        $useCase = $this->useCase(
            admin: true,
            settings: $this->complete(),
            dsn: 'null://null',
            mailer: $mailer,
        );

        $useCase->handle(new ProveritPochtu('recipient@example.com'));

        self::assertCount(1, $mailer->sent);

        $email = $mailer->sent[0];
        self::assertInstanceOf(Email::class, $email);

        $to = $email->getTo();
        self::assertCount(1, $to);
        self::assertSame('recipient@example.com', $to[0]->getAddress());

        $from = $email->getFrom();
        self::assertCount(1, $from);
        self::assertSame('noreply@example.com', $from[0]->getAddress());

        self::assertSame('mail_settings.test.subject', $email->getSubject());
    }

    #[Test]
    public function pusto_recipient_beret_email_administratora(): void
    {
        $mailer = new MailerStub();

        $useCase = $this->useCase(
            admin: true,
            settings: $this->complete(),
            dsn: 'null://null',
            mailer: $mailer,
            adminEmail: 'current-admin@example.com',
        );

        $useCase->handle(new ProveritPochtu(''));

        self::assertCount(1, $mailer->sent);
        $email = $mailer->sent[0];
        \assert($email instanceof Email);
        self::assertSame('current-admin@example.com', $email->getTo()[0]->getAddress());
    }

    #[Test]
    public function nevalidnyi_recipient_daet_invalid_recipient(): void
    {
        $mailer = new MailerStub();

        $useCase = $this->useCase(
            admin: true,
            settings: $this->complete(),
            dsn: 'null://null',
            mailer: $mailer,
            adminEmail: null,
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.invalid_recipient');

        $useCase->handle(new ProveritPochtu(''));
    }

    #[Test]
    public function oshibka_transporta_mappitsya_v_sanitizirovannyi_kod(): void
    {
        $mailer = new MailerStub();
        $mailer->error = new \RuntimeException('smtp://user:super-secret@smtp.example.com refused');

        $useCase = $this->useCase(
            admin: true,
            settings: $this->complete(),
            dsn: 'null://null',
            mailer: $mailer,
        );

        try {
            $useCase->handle(new ProveritPochtu('recipient@example.com'));
            self::fail('Ожидалась ошибка отправки');
        } catch (\DomainException $exception) {
            self::assertSame('mail_settings.send_failed', $exception->getMessage());
            self::assertStringNotContainsString('super-secret', $exception->getMessage());
            self::assertStringNotContainsString('smtp://', $exception->getMessage());
            self::assertNotNull($exception->getPrevious());
        }
    }

    private function useCase(
        bool $admin,
        ?NastroikiPochti $settings,
        string $dsn,
        MailerStub $mailer,
        ?string $adminEmail = 'admin@example.com',
    ): ProveritPochtuUseCase {
        return new ProveritPochtuUseCase(
            new DeystvuyushchieNastroikiPochti(
                new InMemoryNastroikiPochtiRepository($settings),
                $dsn,
            ),
            new EmailAdministratoraStub($adminEmail),
            $mailer,
            new TranslatorStub(),
            new ProverkaPravAdministratora(new PravaAdministratoraStub($admin)),
            new NullLogger(),
        );
    }

    private function complete(): NastroikiPochti
    {
        return NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            '',
            null,
            'noreply@example.com',
            'Unitman',
            9,
        );
    }
}
