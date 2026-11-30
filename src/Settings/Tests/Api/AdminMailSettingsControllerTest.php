<?php

declare(strict_types=1);

namespace App\Settings\Tests\Api;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;
use App\Settings\Business\Port\NastroikiPochtiRepository;
use App\Settings\Infra\Repository\SqlNastroikiPochtiRepository;
use App\Settings\Infra\Service\SozdatelTransportaPochty;
use App\Settings\Tests\Support\FakeSozdatelTransportaPochty;
use Doctrine\DBAL\Connection;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * HTTP-контракт админских настроек SMTP.
 *
 * Маршруты (авторитетный контракт):
 *  - GET  /api/admin/mailSettings
 *  - POST /api/admin/mailSettings
 *  - POST /api/admin/mailSettings/test
 *  - GET  /api/admin/mailSettings/status
 *
 * Тестовое письмо не уходит по сети: в тестовый контейнер подменяется
 * фабрика транспорта (`SozdatelTransportaPochty`) записывающим фейком,
 * поэтому реальный SMTP-транспорт не строится и сокеты не открываются.
 */
final class AdminMailSettingsControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    private Connection $db;

    private NastroikiPochtiRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->client->disableReboot();

        $container = static::getContainer();
        $this->db = $container->get(Connection::class);
        $this->db->beginTransaction();

        // Берём публичный конкретный сервис: интерфейсный id привязки порта
        // приватный и недоступен через тестовый контейнер.
        $repository = $container->get(SqlNastroikiPochtiRepository::class);
        \assert($repository instanceof NastroikiPochtiRepository);
        $this->repository = $repository;
        $this->repository->delete();
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->rollBack();
        }

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function endpoints(): iterable
    {
        yield 'get' => ['GET', '/api/admin/mailSettings', []];
        yield 'save' => ['POST', '/api/admin/mailSettings', [
            'host' => 'smtp.example.com',
            'port' => 587,
            'encryption' => 'tls',
            'fromAddress' => 'noreply@example.com',
        ]];
        yield 'test' => ['POST', '/api/admin/mailSettings/test', []];
        yield 'status' => ['GET', '/api/admin/mailSettings/status', []];
    }

    #[Test]
    #[DataProvider('endpoints')]
    public function anonymous_is_rejected_with_401(string $method, string $path, array $body): void
    {
        $this->request($method, $path, $body);

        self::assertSame(401, $this->client->getResponse()->getStatusCode());
    }

    #[Test]
    #[DataProvider('endpoints')]
    public function role_user_is_denied_with_403(string $method, string $path, array $body): void
    {
        $this->authenticateAs('ROLE_USER');

        $this->request($method, $path, $body);

        self::assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    #[Test]
    public function admin_get_returns_success_without_password_keys(): void
    {
        $this->authenticateAs('ROLE_ADMIN');
        $this->repository->save($this->completeSettings());

        $this->request('GET', '/api/admin/mailSettings');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        $content = $this->decodedResponse();
        self::assertSame('success', $content['status'] ?? null);
        self::assertIsArray($content['data'] ?? null);

        $this->assertNoPasswordKeys($content);
        self::assertArrayHasKey('hasPassword', $content['data']);
    }

    #[Test]
    public function admin_save_returns_masked_settings(): void
    {
        $this->authenticateAs('ROLE_ADMIN');

        $this->request('POST', '/api/admin/mailSettings', [
            'enabled' => true,
            'host' => 'smtp.example.com',
            'port' => 465,
            'encryption' => 'ssl',
            'username' => 'user',
            'password' => 'super-secret',
            'fromAddress' => 'noreply@example.com',
            'fromName' => 'Unitman',
        ]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        $content = $this->decodedResponse();
        self::assertSame('success', $content['status'] ?? null);

        $data = $content['data'];
        self::assertIsArray($data);
        self::assertSame('smtp.example.com', $data['host']);
        self::assertSame(465, $data['port']);
        self::assertSame('ssl', $data['encryption']);
        self::assertTrue($data['hasPassword']);

        $this->assertNoPasswordKeys($content);
        self::assertStringNotContainsString('super-secret', (string) $this->client->getResponse()->getContent());

        $saved = $this->repository->find();
        self::assertNotNull($saved);
        self::assertNotSame('super-secret', $saved->getPasswordCipher());
        self::assertTrue($saved->hasPassword());
    }

    #[Test]
    public function admin_save_with_invalid_payload_returns_422(): void
    {
        $this->authenticateAs('ROLE_ADMIN');

        $this->request('POST', '/api/admin/mailSettings', [
            'host' => '',
            'port' => 70000,
            'encryption' => 'bogus',
            'fromAddress' => 'not-an-email',
        ]);

        self::assertSame(422, $this->client->getResponse()->getStatusCode());
    }

    #[Test]
    public function admin_status_returns_source_and_missing_fields(): void
    {
        $this->authenticateAs('ROLE_ADMIN');
        $this->repository->save($this->completeSettings());

        $this->request('GET', '/api/admin/mailSettings/status');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        $content = $this->decodedResponse();
        self::assertSame('success', $content['status'] ?? null);

        $data = $content['data'];
        self::assertIsArray($data);
        self::assertSame('db', $data['source']);
        self::assertTrue($data['configured']);
        self::assertSame([], $data['missingFields']);
    }

    #[Test]
    public function admin_test_sends_email_with_configured_settings(): void
    {
        $this->authenticateAs('ROLE_ADMIN');
        $this->repository->save($this->completeSettings());

        // Изолируем тест от сети: подменяем фабрику транспорта до вызова
        // эндпоинта, чтобы декоратор `mailer.transports` не строил реальный
        // SMTP-транспорт из DSN.
        $factory = new FakeSozdatelTransportaPochty();
        static::getContainer()->set(SozdatelTransportaPochty::class, $factory);

        $this->request('POST', '/api/admin/mailSettings/test', [
            'recipient' => 'recipient@example.com',
        ]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        $content = $this->decodedResponse();
        self::assertSame('success', $content['status'] ?? null);
        self::assertSame(true, $content['data']['sent'] ?? null);
        $this->assertNoPasswordKeys($content);
        self::assertStringNotContainsString(
            'password',
            (string) $this->client->getResponse()->getContent(),
        );

        // Фейковый транспорт действительно получил ровно одно письмо.
        self::assertSame(1, $factory->createCount);
        self::assertCount(1, $factory->created);
        self::assertSame(1, $factory->created[0]->sendCount);
        self::assertCount(1, $factory->created[0]->sent);
    }

    #[Test]
    public function admin_test_without_configuration_returns_422(): void
    {
        $this->authenticateAs('ROLE_ADMIN');

        $this->request('POST', '/api/admin/mailSettings/test', [
            'recipient' => 'recipient@example.com',
        ]);

        self::assertSame(422, $this->client->getResponse()->getStatusCode());

        $content = $this->decodedResponse();
        self::assertSame('fail', $content['status'] ?? null);
        self::assertSame('mail_settings.not_configured', $content['data']['code'] ?? null);
    }

    private function completeSettings(): NastroikiPochti
    {
        return NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::NONE,
            '',
            null,
            'noreply@example.com',
            'Unitman',
            time(),
        );
    }

    private function authenticateAs(string $role): void
    {
        $email = uniqid('mail_settings_', true) . '@example.invalid';

        $this->db->insert('jwt_user', [
            'id' => 'acc-' . uniqid('', true),
            'email' => $email,
            'password' => 'pass',
            'roles' => $role,
            'is_blocked' => 0,
            'locale' => 'ru',
            'nickname' => null,
        ]);

        $encoder = static::getContainer()->get(JWTEncoderInterface::class);
        \assert($encoder instanceof JWTEncoderInterface);

        $this->client->setServerParameter(
            'HTTP_Authorization',
            'Bearer ' . $encoder->encode(['username' => $email, 'password' => 'pass']),
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    private function request(string $method, string $path, array $body = []): void
    {
        $this->client->request(
            $method,
            $path,
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            $body === [] ? '' : json_encode($body, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodedResponse(): array
    {
        $content = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($content, 'Ответ не является JSON-объектом.');

        return $content;
    }

    /**
     * @param array<mixed> $node
     */
    private function assertNoPasswordKeys(array $node, string $path = '$'): void
    {
        foreach ($node as $key => $value) {
            $current = $path . '.' . $key;

            self::assertNotSame('password', $key, sprintf('Ключ "%s" не должен сериализоваться.', $current));
            self::assertNotSame('password_cipher', $key, sprintf('Ключ "%s" не должен сериализоваться.', $current));
            self::assertNotSame('passwordCipher', $key, sprintf('Ключ "%s" не должен сериализоваться.', $current));

            if (is_array($value)) {
                $this->assertNoPasswordKeys($value, $current);
            }
        }
    }
}
