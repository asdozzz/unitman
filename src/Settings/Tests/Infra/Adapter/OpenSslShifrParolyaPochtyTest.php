<?php

declare(strict_types=1);

namespace App\Settings\Tests\Infra\Adapter;

use App\Secrets\Business\Exception\InvalidKeyMaterial;
use App\Secrets\Business\Exception\SecretNotFound;
use App\Secrets\Business\Port\EncryptionKeyProvider;
use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Infra\Adapter\OpenSslShifrParolyaPochty;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OpenSslShifrParolyaPochtyTest extends TestCase
{
    private const AAD = NastroikiPochti::AAD_PAROLYA;

    #[Test]
    public function shifrotekst_rasshifrovyvaetsya_obratno(): void
    {
        $shifr = $this->shifr($this->validKey());
        $password = 'smtp-password-123';

        $cipher = $shifr->zashifrovat($password, self::AAD);

        self::assertNotSame($password, $cipher);
        self::assertStringNotContainsString($password, $cipher);
        self::assertSame($password, $shifr->rasshifrovat($cipher, self::AAD));
    }

    #[Test]
    public function odin_parol_shifruetsya_po_raznomu(): void
    {
        $shifr = $this->shifr($this->validKey());

        $first = $shifr->zashifrovat('same', self::AAD);
        $second = $shifr->zashifrovat('same', self::AAD);

        self::assertNotSame($first, $second);
        self::assertSame('same', $shifr->rasshifrovat($second, self::AAD));
    }

    #[Test]
    public function pustoi_parol_korrektno_shifruetsya(): void
    {
        $shifr = $this->shifr($this->validKey());

        $cipher = $shifr->zashifrovat('', self::AAD);

        self::assertSame('', $shifr->rasshifrovat($cipher, self::AAD));
    }

    #[Test]
    public function chuzhoi_aad_ne_rasshifrovyvaetsya(): void
    {
        $shifr = $this->shifr($this->validKey());
        $cipher = $shifr->zashifrovat('secret', self::AAD);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.decrypt_failed');

        $shifr->rasshifrovat($cipher, 'system_mail_settings:2:password');
    }

    #[Test]
    public function isporchennyi_shifrotekst_ne_rasshifrovyvaetsya(): void
    {
        $shifr = $this->shifr($this->validKey());
        $cipher = $shifr->zashifrovat('secret', self::AAD);

        $raw = base64_decode($cipher, true);
        self::assertIsString($raw);

        $last = \strlen($raw) - 1;
        $raw[$last] = \chr(\ord($raw[$last]) ^ 0xFF);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.decrypt_failed');

        $shifr->rasshifrovat(base64_encode($raw), self::AAD);
    }

    #[Test]
    public function slishkom_korotkii_shifrotekst_ne_rasshifrovyvaetsya(): void
    {
        $shifr = $this->shifr($this->validKey());

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.decrypt_failed');

        $shifr->rasshifrovat(base64_encode(str_repeat('a', 28)), self::AAD);
    }

    #[Test]
    public function nevalidnyi_base64_ne_rasshifrovyvaetsya(): void
    {
        $shifr = $this->shifr($this->validKey());

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.decrypt_failed');

        $shifr->rasshifrovat('!!!not-base64!!!', self::AAD);
    }

    #[Test]
    public function otsutstvuyushchiy_klyuch_daet_key_not_configured(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.key_not_configured');

        $this->shifr('')->zashifrovat('secret', self::AAD);
    }

    #[Test]
    public function nevalidnyi_klyuch_daet_invalid_key(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.invalid_key');

        $this->shifr('not-a-base64-key')->zashifrovat('secret', self::AAD);
    }

    #[Test]
    public function klyuch_nevernoi_dliny_daet_invalid_key(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.invalid_key');

        // 16 байт вместо 32.
        $this->shifr(base64_encode(str_repeat('k', 16)))->zashifrovat('secret', self::AAD);
    }

    private function shifr(string $base64Key): OpenSslShifrParolyaPochty
    {
        // Тестовый провайдер повторяет контракт SecretEncryptionKeyProvider,
        // не импортируя его внутреннюю реализацию.
        $provider = new class ($base64Key) implements EncryptionKeyProvider {
            public function __construct(private readonly string $key)
            {
            }

            public function getEncryptionKey(string $purpose): string
            {
                if ($this->key === '') {
                    throw SecretNotFound::named('MAIL_SETTINGS_KEY', 'test');
                }

                $decoded = base64_decode($this->key, true);

                if ($decoded === false || \strlen($decoded) !== 32) {
                    throw new InvalidKeyMaterial('Secret "MAIL_SETTINGS_KEY" must be base64 of exactly 32 bytes');
                }

                return $decoded;
            }

            public function getHmacKey(string $purpose): string
            {
                throw new \LogicException('not used');
            }

            public function requiredSecretNames(): array
            {
                return ['MAIL_SETTINGS_KEY'];
            }

            public function validate(string $secretName): void
            {
            }
        };

        return new OpenSslShifrParolyaPochty($provider);
    }

    private function validKey(): string
    {
        return base64_encode(str_repeat('k', 32));
    }
}
