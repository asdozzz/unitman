<?php

declare(strict_types=1);

namespace App\Settings\Infra\Repository;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Port\NastroikiPochtiRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Singleton-строка `system_mail_settings` (id = 1) через DBAL.
 */
final class SqlNastroikiPochtiRepository implements NastroikiPochtiRepository
{
    private const TABLE = 'system_mail_settings';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function find(): ?NastroikiPochti
    {
        $table = self::TABLE;

        $row = $this->connection->fetchAssociative(
            "select id, enabled, host, port, encryption, username, password_cipher,
                    from_address, from_name, updated_at
             from $table
             where id = :id",
            ['id' => NastroikiPochti::ID],
            ['id' => ParameterType::INTEGER],
        );

        return $row === false ? null : NastroikiPochti::izStroki($row);
    }

    public function save(NastroikiPochti $settings): void
    {
        $table = self::TABLE;

        $this->connection->executeStatement(
            "insert into $table
                (id, enabled, host, port, encryption, username, password_cipher,
                 from_address, from_name, updated_at)
             values
                (:id, :enabled, :host, :port, :encryption, :username, :password_cipher,
                 :from_address, :from_name, :updated_at)
             on conflict (id) do update set
                enabled = excluded.enabled,
                host = excluded.host,
                port = excluded.port,
                encryption = excluded.encryption,
                username = excluded.username,
                password_cipher = excluded.password_cipher,
                from_address = excluded.from_address,
                from_name = excluded.from_name,
                updated_at = excluded.updated_at",
            [
                'id' => NastroikiPochti::ID,
                'enabled' => $settings->isEnabled(),
                'host' => $settings->getHost(),
                'port' => $settings->getPort(),
                'encryption' => $settings->getEncryption()->value,
                'username' => $settings->getUsername(),
                'password_cipher' => $settings->getPasswordCipher(),
                'from_address' => $settings->getFromAddress(),
                'from_name' => $settings->getFromName(),
                'updated_at' => $settings->getUpdatedAt(),
            ],
            [
                'id' => ParameterType::INTEGER,
                'enabled' => ParameterType::BOOLEAN,
                'host' => ParameterType::STRING,
                'port' => ParameterType::INTEGER,
                'encryption' => ParameterType::STRING,
                'username' => ParameterType::STRING,
                'password_cipher' => ParameterType::STRING,
                'from_address' => ParameterType::STRING,
                'from_name' => ParameterType::STRING,
                'updated_at' => ParameterType::INTEGER,
            ],
        );
    }

    public function delete(): void
    {
        $table = self::TABLE;

        $this->connection->executeStatement(
            "delete from $table where id = :id",
            ['id' => NastroikiPochti::ID],
            ['id' => ParameterType::INTEGER],
        );
    }
}
