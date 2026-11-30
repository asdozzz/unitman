<?php

declare(strict_types=1);

namespace App\Settings\Business\Utils;

use App\Settings\Business\Model\NastroikiPochti;
use App\Settings\Business\Port\NastroikiPochtiRepository;

/**
 * Резолвер эффективной конфигурации почты.
 *
 * Правила источника:
 *  - `db`   — строка существует, `enabled = true` и структурно полна;
 *  - `env`  — БД выключена/неполна, но `MAILER_DSN` задан (не `null://...`);
 *  - `none` — ни БД, ни валидного fallback-DSN.
 *
 * Если БД включена, но неполна, а fallback валиден, эффективный источник —
 * `env`, при этом `otsutstvuyushchiePolya()` возвращает недостающие поля
 * БД, чтобы UI мог подсказать администратору.
 *
 * Резолвер не проверяет расшифровку пароля: включённая структурно полная
 * конфигурация считается авторитетной, а ошибки отправки обрабатываются
 * в момент отправки письма.
 */
final class DeystvuyushchieNastroikiPochti
{
    public const SOURCE_DB = 'db';
    public const SOURCE_ENV = 'env';
    public const SOURCE_NONE = 'none';

    public const FIELD_HOST = 'host';
    public const FIELD_PORT = 'port';
    public const FIELD_ENCRYPTION = 'encryption';
    public const FIELD_USERNAME = 'username';
    public const FIELD_PASSWORD = 'password';
    public const FIELD_FROM_ADDRESS = 'from_address';
    public const FIELD_FROM_NAME = 'from_name';

    public function __construct(
        private readonly NastroikiPochtiRepository $repository,
        private readonly string $fallbackMailerDsn,
    ) {
    }

    /**
     * Текущая строка БД (или null), без какого-либо fallback.
     */
    public function find(): ?NastroikiPochti
    {
        return $this->repository->find();
    }

    public function istochnik(): string
    {
        $settings = $this->repository->find();

        if ($settings !== null && $this->dbIsAuthoritative($settings)) {
            return self::SOURCE_DB;
        }

        return $this->envIsConfigured() ? self::SOURCE_ENV : self::SOURCE_NONE;
    }

    public function nastroena(): bool
    {
        return $this->istochnik() !== self::SOURCE_NONE;
    }

    /**
     * Недостающие поля БД для UI. Возвращаются только если строка существует
     * и включена; выключенная конфигурация намеренно не считается «неполной».
     *
     * @return list<string>
     */
    public function otsutstvuyushchiePolya(): array
    {
        $settings = $this->repository->find();

        if ($settings === null || !$settings->isEnabled()) {
            return [];
        }

        return self::missingFields($settings);
    }

    public function fallbackDsn(): string
    {
        return $this->fallbackMailerDsn;
    }

    public function fallbackConfigured(): bool
    {
        return $this->envIsConfigured();
    }

    private function dbIsAuthoritative(NastroikiPochti $settings): bool
    {
        return $settings->isEnabled() && self::missingFields($settings) === [];
    }

    /**
     * @return list<string>
     */
    private static function missingFields(NastroikiPochti $settings): array
    {
        $missing = [];

        if (trim($settings->getHost()) === '') {
            $missing[] = self::FIELD_HOST;
        }

        if ($settings->getPort() < NastroikiPochti::MIN_PORT || $settings->getPort() > NastroikiPochti::MAX_PORT) {
            $missing[] = self::FIELD_PORT;
        }

        if (filter_var($settings->getFromAddress(), FILTER_VALIDATE_EMAIL) === false) {
            $missing[] = self::FIELD_FROM_ADDRESS;
        }

        if ($settings->getUsername() !== '' && !$settings->hasPassword()) {
            $missing[] = self::FIELD_PASSWORD;
        }

        return $missing;
    }

    private function envIsConfigured(): bool
    {
        $dsn = trim($this->fallbackMailerDsn);

        return $dsn !== '' && !str_starts_with(strtolower($dsn), 'null://');
    }
}
