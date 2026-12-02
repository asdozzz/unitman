<?php

declare(strict_types=1);

namespace App\Unitman\Tests\Unit\Project;

use App\Unitman\Business\Utils\PravilaImeniVetki;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PravilaImeniVetkiTest extends TestCase
{
    #[Test]
    public function dopustimoe_imya_privodit_k_true(): void
    {
        self::assertTrue(PravilaImeniVetki::isValid('main'));
        self::assertTrue(PravilaImeniVetki::isValid('feature/new-branch'));
        self::assertTrue(PravilaImeniVetki::isValid('release/1.2.3'));
        self::assertTrue(PravilaImeniVetki::isValid('main.v2'));
    }

    #[Test]
    public function dopustimaya_dlina_255_bayt(): void
    {
        self::assertTrue(PravilaImeniVetki::isValid(str_repeat('a', 255)));
    }

    #[Test]
    public function slishkom_dlinnaya_vetka_256_bayt_otklonyaetsya(): void
    {
        self::assertFalse(PravilaImeniVetki::isValid(str_repeat('a', 256)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nevvalidnieVetki(): iterable
    {
        yield 'пустая строка' => [''];
        yield 'пробел внутри' => ['feature name'];
        yield 'ведущий пробел' => [' develop'];
        yield 'завершающий пробел' => ['develop '];
        yield 'две точки' => ['bad..name'];
        yield 'двойной слэш' => ['bad//name'];
        yield 'собака-фигурная скобка' => ['bad@{1}'];
        yield 'тильда' => ['bad~name'];
        yield 'каретка' => ['bad^name'];
        yield 'двоеточие' => ['bad:name'];
        yield 'вопросительный знак' => ['bad?name'];
        yield 'звёздочка' => ['bad*name'];
        yield 'квадратная скобка' => ['bad[name'];
        yield 'обратный слэш' => ['bad\\name'];
        yield 'ведущий слэш' => ['/develop'];
        yield 'завершающий слэш' => ['develop/'];
        yield 'ведущая точка' => ['.develop'];
        yield 'завершающая точка' => ['develop.'];
        yield 'суффикс .lock' => ['develop.lock'];
        yield 'сегмент с ведущей точкой' => ['feature/.hidden'];
        yield 'сегмент .lock' => ['feature/branch.lock'];
        yield 'сегмент собака' => ['feature/@'];
        yield 'управляющий символ' => ["feature\nname"];
        yield 'нулевой байт' => ["feature\x00name"];
    }

    #[Test]
    #[DataProvider('nevvalidnieVetki')]
    public function nevvalidnoe_imya_privodit_k_false(string $name): void
    {
        self::assertFalse(PravilaImeniVetki::isValid($name));
    }

    #[Test]
    public function vedushchiy_defis_dopuskaetsya(): void
    {
        // Git запрещает ведущий дефис только в некоторых операциях (refspec),
        // но не в самом имени ref; правила валидатора его пропускают.
        self::assertTrue(PravilaImeniVetki::isValid('-develop'));
    }
}
