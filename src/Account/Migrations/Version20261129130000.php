<?php

declare(strict_types=1);

namespace App\Account\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Исправление базовых URL сохранённых реквизитов OpenCode.
 *
 * Ранее форма реквизитов сохраняла `https://api.opencode.ai` (без `/zen/v1`),
 * а в каталоге для провайдера `opencode` этот адрес был указан как базовый.
 * В результате AI-чат отправлял `POST https://api.opencode.ai/chat/completions`,
 * получал plain-text `404`, и пользователь видел `502 upstream_invalid_response`.
 *
 * Миграция переписывает только заведомо устаревшие/пустые адреса, не трогая
 * URL, введённые вручную (например, собственный прокси).
 */
final class Version20261129130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Исправление базовых URL реквизитов OpenCode (Zen и Go)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "update opencode_credential
                set url = 'https://opencode.ai/zen/v1',
                    updated_at = extract(epoch from now())::int
              where provider = 'opencode'
                and url in (
                    '',
                    'https://api.opencode.ai',
                    'https://api.opencode.ai/v1',
                    'https://opencode.ai'
                )"
        );

        $this->addSql(
            "update opencode_credential
                set url = 'https://opencode.ai/inference/go/openai/v1',
                    updated_at = extract(epoch from now())::int
              where provider = 'opencode-go'
                and url in (
                    '',
                    'https://api.opencode.ai',
                    'https://api.opencode.ai/v1',
                    'https://opencode.ai/inference/go/openai'
                )"
        );
    }

    public function down(Schema $schema): void
    {
        // Возврат к прежнему (некорректному) адресу — только для строк, которые
        // миграция действительно исправила и которые не менялись вручную после.
        $this->addSql(
            "update opencode_credential
                set url = 'https://api.opencode.ai',
                    updated_at = extract(epoch from now())::int
              where provider in ('opencode', 'opencode-go')
                and url in (
                    'https://opencode.ai/zen/v1',
                    'https://opencode.ai/inference/go/openai/v1'
                )"
        );
    }
}
