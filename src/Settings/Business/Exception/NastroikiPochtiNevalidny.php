<?php

declare(strict_types=1);

namespace App\Settings\Business\Exception;

/**
 * Настройки SMTP не прошли доменную валидацию.
 *
 * Несёт стабильные ключи полей (`host`, `port`, `encryption`, `from_address`,
 * `from_name`), чтобы API-слой мог вернуть их клиенту без разбора текста.
 */
final class NastroikiPochtiNevalidny extends \DomainException
{
    /**
     * @param list<string> $fields стабильные ключи невалидных полей
     */
    public function __construct(private readonly array $fields)
    {
        parent::__construct('mail_settings.validation_failed');
    }

    /**
     * @return list<string>
     */
    public function getFields(): array
    {
        return $this->fields;
    }
}
