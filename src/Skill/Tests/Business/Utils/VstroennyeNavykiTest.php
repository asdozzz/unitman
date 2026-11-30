<?php

declare(strict_types=1);

namespace App\Skill\Tests\Business\Utils;

use App\Skill\Business\Utils\ImyaKonteyneraNavyka;
use App\Skill\Business\Utils\ProverkaNavyka;
use App\Skill\Business\Utils\VstroennyeNavyki;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Встроенный навык «Положи в артефакты» должен проходить те же правила, что и
 * пользовательский, и не разъезжаться с контрактом артефактов раннера.
 */
final class VstroennyeNavykiTest extends TestCase
{
    #[Test]
    public function soderzhimoe_sootvetstvuet_pravilam_navyka(): void
    {
        $navyk = VstroennyeNavyki::artefakty();

        ProverkaNavyka::proveritSlug($navyk['slug']);
        ProverkaNavyka::proveritNazvanie($navyk['name']);
        ProverkaNavyka::proveritOpisanie($navyk['description']);
        ProverkaNavyka::proveritSoderzhimoe($navyk['content']);
        ProverkaNavyka::proveritId($navyk['id']);

        $this->assertSame('artifacts', $navyk['slug']);
    }

    #[Test]
    public function hash_sovpadaet_s_kontentom(): void
    {
        $navyk = VstroennyeNavyki::artefakty();

        $this->assertSame(
            ProverkaNavyka::hashKontenta($navyk['name'], $navyk['description'], $navyk['content']),
            hash('sha256', $navyk['name'] . '|' . $navyk['description'] . '|' . $navyk['content']),
        );
    }

    #[Test]
    public function konteyner_nazyvaetsya_global_artifacts(): void
    {
        $this->assertSame(
            'global-artifacts',
            ImyaKonteyneraNavyka::dlyaGlobalnogo(VstroennyeNavyki::SLUG_ARTEFAKTY),
        );
    }

    #[Test]
    public function soderzhimoe_opisyvaet_kontrakt_artefaktov(): void
    {
        $content = VstroennyeNavyki::artefakty()['content'];

        // Стабильный путь, который создаёт раннер.
        $this->assertStringContainsString('/workspace/unitman_artifacts/current', $content);

        // Allowlist расширений и запрет переименования.
        foreach (['`md`', '`txt`', '`json`', '`yaml`', '`yml`', '`csv`', '`log`'] as $extension) {
            $this->assertStringContainsString($extension, $content);
        }
        $this->assertStringContainsString('cp -n', $content);

        // Лимиты раннера и бэкенда.
        $this->assertStringContainsString('2 МиБ', $content);
        $this->assertStringContainsString('5 файлов', $content);
        $this->assertStringContainsString('8 МиБ', $content);
    }

    #[Test]
    public function vse_vstroennye_navyki_imeyut_unikalnye_slug_i_id(): void
    {
        $slugs = [];
        $ids = [];

        foreach (VstroennyeNavyki::vse() as $navyk) {
            $this->assertArrayNotHasKey($navyk['slug'], $slugs);
            $this->assertArrayNotHasKey($navyk['id'], $ids);

            $slugs[$navyk['slug']] = true;
            $ids[$navyk['id']] = true;
        }

        $this->assertNotEmpty($slugs);
    }
}
