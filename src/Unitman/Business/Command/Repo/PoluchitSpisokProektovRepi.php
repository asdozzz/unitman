<?php

namespace App\Unitman\Business\Command\Repo;

/**
 * Запрос списка проектов хранилища.
 *
 * Поддерживает два режима:
 * - `id` — проекты уже сохранённого репозитория;
 * - `repoType + repoUrl + token` — предварительный просмотр до сохранения
 *   репозитория (токен используется только для исходящего запроса).
 */
final class PoluchitSpisokProektovRepi
{
    public function __construct(
        public ?string $id = null,
        public ?string $query = null,
        public ?string $repoType = null,
        public ?string $repoUrl = null,
        public ?string $token = null,
    ) {
    }

}
