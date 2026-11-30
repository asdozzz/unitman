<?php

declare(strict_types=1);

namespace App\Settings\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Singleton-строка настроек SMTP.
 *
 * PK — smallint, приложение всегда пишет id = 1 (см. NastroikiPochti::ID).
 * Значение не вынесено в CHECK: upsert и все запросы жёстко фиксируют id = 1
 * в коде, а переносимость DDL важнее дублирования инварианта в схеме.
 */
final class Version20261129120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Settings: singleton SMTP-настроек system_mail_settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("create table if not exists system_mail_settings
            (
                id              smallint     not null
                    constraint system_mail_settings_pk primary key,
                enabled         boolean      not null default false,
                host            varchar(255) not null default '',
                port            integer      not null default 587,
                encryption      varchar(8)   not null default 'tls',
                username        varchar(255) not null default '',
                password_cipher text,
                from_address    varchar(255) not null default '',
                from_name       varchar(128) not null default '',
                updated_at      bigint       not null default 0,
                constraint system_mail_settings_encryption_chk
                    check (encryption in ('none', 'ssl', 'tls'))
            );
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('drop table if exists system_mail_settings');
    }
}
