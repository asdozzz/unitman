<?php

declare(strict_types=1);

namespace App\Skill\Migrations;

use App\Skill\Business\Utils\ProverkaNavyka;
use App\Skill\Business\Utils\VstroennyeNavyki;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Сид встроенного навыка «Положи в артефакты».
 *
 * Навык создаётся один раз как глобальный (`is_global = true`, автор `system`)
 * и дальше ничем не отличается от пользовательского: администратор может его
 * отредактировать или заархивировать. Поэтому повторный прогон миграции
 * (или деплой новой версии) не перезаписывает контент.
 *
 * Идемпотентность:
 *  - строка навыка вставляется, только если нет строки с нашим фиксированным
 *    `id` и нет глобального навыка с тем же slug (его мог создать
 *    администратор до миграции);
 *  - снапшот версии пишется, только если строка навыка реально существует и
 *    снапшота версии 1 ещё нет.
 *
 * `down()` удаляет строки ровно по фиксированному `id`, чтобы не задеть навык,
 * созданный пользователем с тем же slug.
 */
final class Version20261128120001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Встроенный навык OpenCode «Положи в артефакты» (глобальный, автор system)';
    }

    public function up(Schema $schema): void
    {
        $navyk = VstroennyeNavyki::artefakty();
        $hash = ProverkaNavyka::hashKontenta(
            $navyk['name'],
            $navyk['description'],
            $navyk['content'],
        );

        $id = $this->connection->quote($navyk['id']);
        $slug = $this->connection->quote($navyk['slug']);
        $name = $this->connection->quote($navyk['name']);
        $description = $this->connection->quote($navyk['description']);
        $content = $this->connection->quote($navyk['content']);
        $contentHash = $this->connection->quote($hash);
        $creator = $this->connection->quote(VstroennyeNavyki::SOZDATEL_SISTEMA);
        $now = (string) time();

        $this->addSql(
            'insert into opencode_skill
                (id, slug, name, description, content, content_hash, version, is_global,
                 created_by, updated_by, created_at, updated_at)
             select ' . $id . ', ' . $slug . ', ' . $name . ', ' . $description . ', '
            . $content . ', ' . $contentHash . ', 1, true, '
            . $creator . ', ' . $creator . ', ' . $now . ', ' . $now
            . ' where not exists (select 1 from opencode_skill where id = ' . $id . ')'
            . ' and not exists (select 1 from opencode_skill where is_global = true and slug = ' . $slug . ')'
        );

        $this->addSql(
            'insert into opencode_skill_version
                (skill_id, version, name, description, content, content_hash, created_by, created_at)
             select ' . $id . ', 1, ' . $name . ', ' . $description . ', ' . $content . ', '
            . $contentHash . ', ' . $creator . ', ' . $now
            . ' where exists (select 1 from opencode_skill where id = ' . $id . ')'
            . ' and not exists (select 1 from opencode_skill_version where skill_id = ' . $id . ' and version = 1)'
        );
    }

    public function down(Schema $schema): void
    {
        $id = $this->connection->quote(VstroennyeNavyki::ID_ARTEFAKTY);

        $this->addSql('delete from opencode_skill_version where skill_id = ' . $id);
        $this->addSql('delete from opencode_skill where id = ' . $id);
    }
}
