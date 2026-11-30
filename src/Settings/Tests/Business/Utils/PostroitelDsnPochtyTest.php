<?php

declare(strict_types=1);

namespace App\Settings\Tests\Business\Utils;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;
use App\Settings\Business\Utils\PostroitelDsnPochty;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PostroitelDsnPochtyTest extends TestCase
{
    #[Test]
    public function tls_stroitsya_kak_smtp_s_encryption_tls(): void
    {
        $dsn = PostroitelDsnPochty::sobrat($this->settings(ShifrovaniePochty::TLS, 'user'), 'secret');

        self::assertSame('smtp://user:secret@smtp.example.com:587?encryption=tls', $dsn);
    }

    #[Test]
    public function ssl_stroitsya_kak_smtps_bez_query(): void
    {
        $dsn = PostroitelDsnPochty::sobrat($this->settings(ShifrovaniePochty::SSL, 'user'), 'secret');

        self::assertSame('smtps://user:secret@smtp.example.com:465', $dsn);
    }

    #[Test]
    public function none_stroitsya_kak_smtp_bez_query(): void
    {
        $dsn = PostroitelDsnPochty::sobrat($this->settings(ShifrovaniePochty::NONE, 'user'), 'secret');

        self::assertSame('smtp://user:secret@smtp.example.com:587', $dsn);
    }

    #[Test]
    public function bez_username_userinfo_otsutstvuet(): void
    {
        $dsn = PostroitelDsnPochty::sobrat($this->settings(ShifrovaniePochty::TLS, ''), '');

        self::assertSame('smtp://smtp.example.com:587?encryption=tls', $dsn);
    }

    #[Test]
    public function username_i_parol_urlenkodiruyutsya(): void
    {
        $dsn = PostroitelDsnPochty::sobrat($this->settings(ShifrovaniePochty::TLS, 'user name'), 'p@ss:word');

        self::assertSame('smtp://user%20name:p%40ss%3Aword@smtp.example.com:587?encryption=tls', $dsn);
    }

    #[Test]
    public function pustoi_parol_ne_dobavlyaet_dvoetochie(): void
    {
        $dsn = PostroitelDsnPochty::sobrat($this->settings(ShifrovaniePochty::TLS, 'user'), '');

        self::assertSame('smtp://user@smtp.example.com:587?encryption=tls', $dsn);
    }

    private function settings(ShifrovaniePochty $encryption, string $username): NastroikiPochti
    {
        return NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            $encryption === ShifrovaniePochty::SSL ? 465 : 587,
            $encryption,
            $username,
            'cipher',
            'noreply@example.com',
            'Unitman',
            1,
        );
    }
}
