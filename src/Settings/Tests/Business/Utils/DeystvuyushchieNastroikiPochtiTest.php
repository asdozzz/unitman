<?php

declare(strict_types=1);

namespace App\Settings\Tests\Business\Utils;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Model\ShifrovaniePochty;
use App\Settings\Business\Utils\DeystvuyushchieNastroikiPochti;
use App\Settings\Tests\Support\InMemoryNastroikiPochtiRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DeystvuyushchieNastroikiPochtiTest extends TestCase
{
    #[Test]
    public function polnaya_bd_avtoritetna_dazhe_pri_env_ispravnom_dsn(): void
    {
        $resolver = $this->resolver($this->complete(), 'smtp://env.example.com:25');

        self::assertSame(DeystvuyushchieNastroikiPochti::SOURCE_DB, $resolver->istochnik());
        self::assertTrue($resolver->nastroena());
        self::assertSame([], $resolver->otsutstvuyushchiePolya());
    }

    #[Test]
    public function net_stroki_i_null_dsn_daet_none(): void
    {
        $resolver = $this->resolver(null, 'null://null');

        self::assertSame(DeystvuyushchieNastroikiPochti::SOURCE_NONE, $resolver->istochnik());
        self::assertFalse($resolver->nastroena());
        self::assertSame([], $resolver->otsutstvuyushchiePolya());
    }

    #[Test]
    public function net_stroki_i_pustoi_dsn_daet_none(): void
    {
        $resolver = $this->resolver(null, '   ');

        self::assertSame(DeystvuyushchieNastroikiPochti::SOURCE_NONE, $resolver->istochnik());
        self::assertFalse($resolver->nastroena());
    }

    #[Test]
    public function net_stroki_i_realnyi_dsn_daet_env(): void
    {
        $resolver = $this->resolver(null, 'smtp://user:pass@smtp.example.com:587');

        self::assertSame(DeystvuyushchieNastroikiPochti::SOURCE_ENV, $resolver->istochnik());
        self::assertTrue($resolver->nastroena());
    }

    #[Test]
    public function vykluchennaya_bd_s_realnym_dsn_daet_env(): void
    {
        $resolver = $this->resolver($this->complete()->sEnabled(false, 5), 'smtp://env.example.com:25');

        self::assertSame(DeystvuyushchieNastroikiPochti::SOURCE_ENV, $resolver->istochnik());
        self::assertTrue($resolver->nastroena());
        self::assertSame([], $resolver->otsutstvuyushchiePolya(), 'Выключенная БД не считается неполной.');
    }

    #[Test]
    public function vykluchennaya_bd_i_null_dsn_daet_none(): void
    {
        $resolver = $this->resolver($this->complete()->sEnabled(false, 5), 'null://null');

        self::assertSame(DeystvuyushchieNastroikiPochti::SOURCE_NONE, $resolver->istochnik());
        self::assertFalse($resolver->nastroena());
    }

    #[Test]
    public function nepolnaya_bd_i_realnyi_dsn_daet_env_i_missing_fields(): void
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
            10,
        );

        $resolver = $this->resolver($incomplete, 'smtp://env.example.com:25');

        self::assertSame(DeystvuyushchieNastroikiPochti::SOURCE_ENV, $resolver->istochnik());
        self::assertTrue($resolver->nastroena());
        self::assertSame(['password'], $resolver->otsutstvuyushchiePolya());
    }

    #[Test]
    public function nepolnaya_bd_i_null_dsn_daet_none_no_missing_fields(): void
    {
        $incomplete = NastroikiPochti::sozdat(
            true,
            '',
            587,
            ShifrovaniePochty::TLS,
            '',
            null,
            'noreply@example.com',
            'Unitman',
            10,
        );

        $resolver = $this->resolver($incomplete, 'null://null');

        self::assertSame(DeystvuyushchieNastroikiPochti::SOURCE_NONE, $resolver->istochnik());
        self::assertFalse($resolver->nastroena());
        self::assertSame(['host'], $resolver->otsutstvuyushchiePolya());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyDsnVariants(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'null transport' => ['null://null'];
        yield 'null transport uppercase' => ['NULL://NULL'];
    }

    #[Test]
    #[DataProvider('emptyDsnVariants')]
    public function pustoj_ili_null_dsn_ne_schitaetsya_nastroennym(string $dsn): void
    {
        $resolver = $this->resolver(null, $dsn);

        self::assertSame(DeystvuyushchieNastroikiPochti::SOURCE_NONE, $resolver->istochnik());
        self::assertFalse($resolver->nastroena());
    }

    #[Test]
    public function bd_s_nevalidnym_from_address_nepolna(): void
    {
        $incomplete = NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            587,
            ShifrovaniePochty::TLS,
            '',
            null,
            'not-an-email',
            'Unitman',
            10,
        );

        $resolver = $this->resolver($incomplete, 'null://null');

        self::assertSame(['from_address'], $resolver->otsutstvuyushchiePolya());
        self::assertSame(DeystvuyushchieNastroikiPochti::SOURCE_NONE, $resolver->istochnik());
    }

    #[Test]
    public function bd_s_nevalidnym_portom_nepolna(): void
    {
        $incomplete = NastroikiPochti::sozdat(
            true,
            'smtp.example.com',
            0,
            ShifrovaniePochty::TLS,
            '',
            null,
            'noreply@example.com',
            'Unitman',
            10,
        );

        $resolver = $this->resolver($incomplete, 'null://null');

        self::assertSame(['port'], $resolver->otsutstvuyushchiePolya());
    }

    #[Test]
    public function find_vozvrashchaet_tolko_stroku_bd(): void
    {
        $settings = $this->complete();
        $resolver = $this->resolver($settings, 'smtp://env.example.com:25');

        self::assertSame($settings, $resolver->find());

        $empty = $this->resolver(null, 'smtp://env.example.com:25');
        self::assertNull($empty->find());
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
            7,
        );
    }

    private function resolver(?NastroikiPochti $settings, string $dsn): DeystvuyushchieNastroikiPochti
    {
        return new DeystvuyushchieNastroikiPochti(
            new InMemoryNastroikiPochtiRepository($settings),
            $dsn,
        );
    }
}
