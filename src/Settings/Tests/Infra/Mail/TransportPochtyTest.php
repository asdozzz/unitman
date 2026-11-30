<?php

declare(strict_types=1);

namespace App\Settings\Tests\Infra\Mail;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;
use App\Settings\Business\Port\UmeetShifrovatParolPochty;
use App\Settings\Business\Utils\DeystvuyushchieNastroikiPochti;
use App\Settings\Infra\Mail\TransportPochty;
use App\Settings\Infra\Service\SozdatelTransportaPochty;
use App\Settings\Tests\Support\InMemoryNastroikiPochtiRepository;
use App\Settings\Tests\Support\ShifrParolyaPochtyStub;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class TransportPochtyTest extends TestCase
{
    private const AAD = NastroikiPochti::AAD_PAROLYA;

    #[Test]
    public function bez_stroki_bd_ispolzuetsya_inner_transport(): void
    {
        $inner = new RecordingTransport('inner');
        $factory = new FactoryFake();
        $transport = $this->transport(null, $inner, $factory);

        $message = $this->message();

        self::assertNull($transport->send($message));

        self::assertSame([$message], $inner->sent);
        self::assertSame(0, $factory->createCount);
    }

    #[Test]
    public function vyklyuchennaya_stroka_bd_ispolzuet_inner(): void
    {
        $inner = new RecordingTransport('inner');
        $factory = new FactoryFake();
        $settings = NastroikiPochti::sozdat(
            false,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            'user',
            'cipher:secret',
            'noreply@example.com',
            'Unitman',
            5,
        );
        $transport = $this->transport($settings, $inner, $factory);

        $transport->send($this->message());

        self::assertSame(1, $inner->sendCount);
        self::assertSame(0, $factory->createCount);
    }

    #[Test]
    public function nepolnaya_stroka_bd_ispolzuet_inner(): void
    {
        $inner = new RecordingTransport('inner');
        $factory = new FactoryFake();
        // Включено, но username задан без сохранённого пароля.
        $settings = NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            'user',
            null,
            'noreply@example.com',
            'Unitman',
            5,
        );
        $transport = $this->transport($settings, $inner, $factory);

        $transport->send($this->message());

        self::assertSame(1, $inner->sendCount);
        self::assertSame(0, $factory->createCount);
    }

    #[Test]
    public function polnaya_stroka_bd_stroit_dsn_i_shlet_cherez_fabriku(): void
    {
        $inner = new RecordingTransport('inner');
        $factory = new FactoryFake();
        $settings = $this->completeSettings(7);
        $transport = $this->transport($settings, $inner, $factory);

        $message = $this->message();

        $transport->send($message);

        self::assertSame(0, $inner->sendCount);
        self::assertSame(1, $factory->createCount);
        self::assertSame(
            ['smtp://user:secret@smtp.example.com:587?encryption=tls'],
            $factory->dsns,
        );
        self::assertSame([$message], $factory->created[0]->sent);
    }

    #[Test]
    public function odin_updated_at_pereispolzuet_postroennyy_transport(): void
    {
        $inner = new RecordingTransport('inner');
        $factory = new FactoryFake();
        $repository = new InMemoryNastroikiPochtiRepository($this->completeSettings(10));
        $transport = $this->transportWithRepository($repository, $inner, $factory);

        $transport->send($this->message());
        $transport->send($this->message());

        self::assertSame(1, $factory->createCount);
        self::assertSame(2, $factory->created[0]->sendCount);
        self::assertSame(0, $inner->sendCount);
    }

    #[Test]
    public function izmenennyy_updated_at_perestraivaet_transport_odnazhdy(): void
    {
        $inner = new RecordingTransport('inner');
        $factory = new FactoryFake();
        $repository = new InMemoryNastroikiPochtiRepository($this->completeSettings(10));
        $transport = $this->transportWithRepository($repository, $inner, $factory);

        $transport->send($this->message());

        $repository->ustanovit($this->completeSettings(11));
        $transport->send($this->message());

        self::assertSame(2, $factory->createCount);
        self::assertSame(1, $factory->created[0]->sendCount);
        self::assertSame(1, $factory->created[1]->sendCount);
        self::assertSame(0, $inner->sendCount);
    }

    #[Test]
    public function yavnyy_x_transport_delegiruetsya_inner_dazhe_pri_polnoy_bd(): void
    {
        $inner = new RecordingTransport('inner');
        $factory = new FactoryFake();
        $transport = $this->transport($this->completeSettings(3), $inner, $factory);

        $message = $this->message();
        $message->getHeaders()->addTextHeader('X-Transport', 'explicit');

        $transport->send($message);

        self::assertSame([$message], $inner->sent);
        self::assertSame(0, $factory->createCount);
    }

    #[Test]
    public function oshibka_rasshifrovki_daet_sanitizirovannoe_isklyuchenie(): void
    {
        $inner = new RecordingTransport('inner');
        $factory = new FactoryFake();
        $cipher = new FailingCipher(
            'decrypt: smtp://user:supersecret@host cipher:supersecret',
        );
        $transport = $this->transport($this->completeSettings(4), $inner, $factory, $cipher);

        try {
            $transport->send($this->message());
            self::fail('Ожидалось TransportException.');
        } catch (TransportException $exception) {
            self::assertSame('mail_settings.decrypt_failed', $exception->getMessage());
            self::assertStringNotContainsString('supersecret', $exception->getMessage());
            self::assertStringNotContainsString('smtp://', $exception->getMessage());
            self::assertStringNotContainsString('user', $exception->getMessage());
            self::assertInstanceOf(\DomainException::class, $exception->getPrevious());
        }

        self::assertSame(0, $inner->sendCount);
        self::assertSame(0, $factory->createCount);
    }

    #[Test]
    public function oshibka_sborki_dsn_daet_sanitizirovannoe_isklyuchenie(): void
    {
        $inner = new RecordingTransport('inner');
        $factory = new FactoryFake();
        $factory->error = new \RuntimeException(
            'cannot parse smtp://user:supersecret@smtp.example.com:587',
        );
        $transport = $this->transport($this->completeSettings(4), $inner, $factory);

        try {
            $transport->send($this->message());
            self::fail('Ожидалось TransportException.');
        } catch (TransportException $exception) {
            self::assertSame('mail_settings.invalid_dsn', $exception->getMessage());
            self::assertStringNotContainsString('supersecret', $exception->getMessage());
            self::assertStringNotContainsString('smtp://', $exception->getMessage());
            self::assertStringNotContainsString('smtp.example.com', $exception->getMessage());
            self::assertInstanceOf(\RuntimeException::class, $exception->getPrevious());
        }

        self::assertSame(0, $inner->sendCount);
    }

    #[Test]
    public function templated_email_peredaetsya_vybrannomu_transportu_bez_izmeneniy(): void
    {
        $inner = new RecordingTransport('inner');
        $factory = new FactoryFake();
        $transport = $this->transport($this->completeSettings(9), $inner, $factory);

        $templated = (new TemplatedEmail())
            ->from('noreply@example.com')
            ->to('recipient@example.com')
            ->htmlTemplate('emails/test.html.twig');

        self::assertInstanceOf(RawMessage::class, $templated);

        $transport->send($templated);

        self::assertSame(0, $inner->sendCount);
        self::assertSame(1, $factory->createCount);
        self::assertSame([$templated], $factory->created[0]->sent);
    }

    private function transport(
        ?NastroikiPochti $settings,
        TransportInterface $inner,
        SozdatelTransportaPochty $factory,
        ?UmeetShifrovatParolPochty $cipher = null,
    ): TransportPochty {
        return $this->transportWithRepository(
            new InMemoryNastroikiPochtiRepository($settings),
            $inner,
            $factory,
            $cipher,
        );
    }

    private function transportWithRepository(
        InMemoryNastroikiPochtiRepository $repository,
        TransportInterface $inner,
        SozdatelTransportaPochty $factory,
        ?UmeetShifrovatParolPochty $cipher = null,
    ): TransportPochty {
        $effective = new DeystvuyushchieNastroikiPochti($repository, 'null://null');

        return new TransportPochty(
            $inner,
            $effective,
            $cipher ?? new ShifrParolyaPochtyStub(),
            $factory,
        );
    }

    private function completeSettings(int $updatedAt): NastroikiPochti
    {
        return NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            'user',
            'cipher:secret',
            'noreply@example.com',
            'Unitman',
            $updatedAt,
        );
    }

    private function message(): Email
    {
        return (new Email())
            ->from('noreply@example.com')
            ->to('recipient@example.com')
            ->subject('Тема')
            ->text('Тело');
    }
}

/**
 * Фейковый транспорт: запоминает отправленные письма, ничего не делает по сети.
 */
final class RecordingTransport implements TransportInterface
{
    /**
     * @var list<RawMessage>
     */
    public array $sent = [];

    public int $sendCount = 0;

    public function __construct(private readonly string $name)
    {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $this->sent[] = $message;
        $this->sendCount++;

        return null;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}

/**
 * Фейковая фабрика: собирает DSN для проверок и возвращает новые фейковые
 * транспорты, никогда не открывая сокеты.
 */
final class FactoryFake implements SozdatelTransportaPochty
{
    /**
     * @var list<string>
     */
    public array $dsns = [];

    /**
     * @var list<RecordingTransport>
     */
    public array $created = [];

    public int $createCount = 0;

    public ?\Throwable $error = null;

    public function create(string $dsn): TransportInterface
    {
        $this->createCount++;

        if ($this->error !== null) {
            throw $this->error;
        }

        $this->dsns[] = $dsn;
        $transport = new RecordingTransport('db');
        $this->created[] = $transport;

        return $transport;
    }
}

/**
 * Шифр, который всегда падает, с «грязным» сообщением для проверки санитизации.
 */
final class FailingCipher implements UmeetShifrovatParolPochty
{
    public function __construct(private readonly string $message)
    {
    }

    public function zashifrovat(string $plain, string $aad): string
    {
        throw new \DomainException($this->message);
    }

    public function rasshifrovat(string $cipher, string $aad): string
    {
        throw new \DomainException($this->message);
    }
}
