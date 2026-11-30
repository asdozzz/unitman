<?php

declare(strict_types=1);

namespace App\OpenCode\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Contract: настоящий текст ошибки workspace.
 *
 * `error_key` остаётся стабильным ключом перевода, а `error_message` хранит
 * реальную причину сбоя (вывод раннера без секретов) для показа пользователю.
 * Колонка nullable: у старых записей текста нет.
 */
final class Version20261130130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OpenCode: текст ошибки workspace (opencode_workspace_session.error_message)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'alter table opencode_workspace_session add column if not exists error_message text null'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('alter table opencode_workspace_session drop column if exists error_message');
    }
}
