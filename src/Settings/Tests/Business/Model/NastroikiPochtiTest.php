<?php

declare(strict_types=1);

namespace App\Settings\Tests\Business\Model;

use App\Settings\Business\Exception\NastroikiPochtiNevalidny;
use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NastroikiPochtiTest extends TestCase
{
    #[Test]
    public function validnye_nastroiki_ne_vyzyvayut_oshibok(): void
    {
        $settings = $this->valid();

        $settings->trebovatValidnost();

        self::assertSame(NastroikiPochti::ID, $settings->getId());
        self::assertSame('smtp.example.com', $settings->getHost());
        self::assertSame(587, $settings->getPort());
        self::assertSame(ShifrovaniePochty::TLS, $settings->getEncryption());
        self::assertSame('noreply@example.com', $settings->getFromAddress());
        self::assertSame('Unitman', $settings->getFromName());
    }

    #[Test]
    public function aad_parolya_stabilen(): void
    {
        self::assertSame('system_mail_settings:1:password', NastroikiPochti::AAD_PAROLYA);
    }

    #[Test]
    public function pustoi_host_nevaliden(): void
    {
        $settings = NastroikiPochti::sozdat(
            true,
            '   ',
            587,
            ShifrovaniePochty::TLS,
            '',
            null,
            'noreply@example.com',
            'Unitman',
            1,
        );

        try {
            $settings->trebovatValidnost();
            self::fail('Ожидалось исключение валидации');
        } catch (NastroikiPochtiNevalidny $e) {
            self::assertSame(['host'], $e->getFields());
        }
    }

    #[Test]
    public function port_vne_diapazona_nevaliden(): void
    {
        foreach ([0, 65536] as $port) {
            $settings = NastroikiPochti::sozdat(
                true,
                'smtp.example.com',
                $port,
                ShifrovaniePochty::TLS,
                '',
                null,
                'noreply@example.com',
                'Unitman',
                1,
            );

            try {
                $settings->trebovatValidnost();
                self::fail('Ожидалось исключение валидации для порта ' . $port);
            } catch (NastroikiPochtiNevalidny $e) {
                self::assertSame(['port'], $e->getFields());
            }
        }
    }

    #[Test]
    public function pustoi_from_address_nevaliden(): void
    {
        $settings = NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            '',
            null,
            '   ',
            'Unitman',
            1,
        );

        try {
            $settings->trebovatValidnost();
            self::fail('Ожидалось исключение валидации');
        } catch (NastroikiPochtiNevalidny $e) {
            self::assertSame(['from_address'], $e->getFields());
        }
    }

    #[Test]
    public function dlinnoe_from_name_nevalidno(): void
    {
        $settings = NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            '',
            null,
            'noreply@example.com',
            str_repeat('x', NastroikiPochti::MAX_FROM_NAME + 1),
            1,
        );

        try {
            $settings->trebovatValidnost();
            self::fail('Ожидалось исключение валидации');
        } catch (NastroikiPochtiNevalidny $e) {
            self::assertSame(['from_name'], $e->getFields());
        }
    }

    #[Test]
    public function username_bez_parolya_delaet_konfiguraciyu_nepolnoj(): void
    {
        $settings = NastroikiPochti::sozdat(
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

        self::assertFalse($settings->isConfigured());

        try {
            $settings->trebovatValidnost();
            self::fail('Ожидалось исключение валидации');
        } catch (NastroikiPochtiNevalidny $e) {
            self::assertSame(['password'], $e->getFields());
        }

        self::assertTrue($settings->sParolem('cipher', 2)->isConfigured());
        self::assertTrue($settings->sParolem('cipher', 2)->hasPassword());
    }

    #[Test]
    public function from_address_nevalidnogo_formata_nevaliden(): void
    {
        $settings = NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            '',
            null,
            'not-an-email',
            'Unitman',
            1,
        );

        try {
            $settings->trebovatValidnost();
            self::fail('Ожидалось исключение валидации');
        } catch (NastroikiPochtiNevalidny $e) {
            self::assertSame(['from_address'], $e->getFields());
        }
    }

    #[Test]
    public function isconfigured_uchytyvaet_enabled_i_obyazatelnye_polya(): void
    {
        self::assertTrue($this->valid()->isConfigured());

        self::assertFalse($this->valid()->sEnabled(false, 2)->isConfigured());

        $withoutHost = NastroikiPochti::sozdat(
            true,
            '',
            587,
            ShifrovaniePochty::TLS,
            '',
            null,
            'noreply@example.com',
            '',
            1,
        );
        self::assertFalse($withoutHost->isConfigured());

        $withoutFrom = NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            '',
            null,
            '',
            '',
            1,
        );
        self::assertFalse($withoutFrom->isConfigured());
    }

    #[Test]
    public function haspassword_otrazhaet_nalichie_shifroteksta(): void
    {
        self::assertFalse($this->valid()->hasPassword());

        $withPassword = NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            'user',
            'cipher',
            'noreply@example.com',
            'Unitman',
            1,
        );

        self::assertTrue($withPassword->hasPassword());
        self::assertSame('cipher', $withPassword->getPasswordCipher());
    }

    #[Test]
    public function s_parolem_i_bez_parolya_ne_mutiruyut_original(): void
    {
        $original = $this->valid();

        $withPassword = $original->sParolem('cipher', 10);

        self::assertFalse($original->hasPassword());
        self::assertTrue($withPassword->hasPassword());
        self::assertSame('cipher', $withPassword->getPasswordCipher());
        self::assertSame(10, $withPassword->getUpdatedAt());
        self::assertSame(1, $original->getUpdatedAt());

        $cleared = $withPassword->bezParolya(11);

        self::assertFalse($cleared->hasPassword());
        self::assertNull($cleared->getPasswordCipher());
        self::assertSame(11, $cleared->getUpdatedAt());
        self::assertTrue($withPassword->hasPassword());
    }

    #[Test]
    public function s_enabled_menyaet_tolko_flag_i_updated_at(): void
    {
        $original = $this->valid()->sParolem('cipher', 5);

        $disabled = $original->sEnabled(false, 6);

        self::assertFalse($disabled->isEnabled());
        self::assertSame(6, $disabled->getUpdatedAt());
        self::assertSame('cipher', $disabled->getPasswordCipher());
        self::assertTrue($original->isEnabled());
        self::assertSame(5, $original->getUpdatedAt());
    }

    #[Test]
    public function enum_razbiraet_validnye_znacheniya(): void
    {
        self::assertSame(ShifrovaniePochty::NONE, ShifrovaniePochty::fromString('none'));
        self::assertSame(ShifrovaniePochty::SSL, ShifrovaniePochty::fromString('SSL'));
        self::assertSame(ShifrovaniePochty::TLS, ShifrovaniePochty::fromString(' tls '));
    }

    #[Test]
    public function enum_otvergaet_neizvestnoe_znachenie(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('mail_settings.invalid_encryption');

        ShifrovaniePochty::fromString('starttls');
    }

    #[Test]
    public function iz_stroki_tolerantno_mapt_znacheniya(): void
    {
        $settings = NastroikiPochti::izStroki([
            'id' => '1',
            'enabled' => '1',
            'host' => 'smtp.example.com',
            'port' => '25',
            'encryption' => 'unknown',
            'username' => 'user',
            'password_cipher' => '',
            'from_address' => 'noreply@example.com',
            'from_name' => 'Unitman',
            'updated_at' => '42',
        ]);

        self::assertSame(1, $settings->getId());
        self::assertTrue($settings->isEnabled());
        self::assertSame(25, $settings->getPort());
        self::assertSame(ShifrovaniePochty::TLS, $settings->getEncryption());
        self::assertFalse($settings->hasPassword());
        self::assertSame(42, $settings->getUpdatedAt());
    }

    private function valid(): NastroikiPochti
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
            1,
        );
    }
}
