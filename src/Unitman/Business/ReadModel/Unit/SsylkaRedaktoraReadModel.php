<?php

declare(strict_types=1);

namespace App\Unitman\Business\ReadModel\Unit;

/**
 * Персональная ссылка редактора.
 *
 * `ssylka` — всегда абсолютный URL редактора с подписанным токеном режима.
 * Значение подставляется фронтендом в `location.replace()` / `window.open()`,
 * поэтому относительная строка (например, голый токен) недопустима: браузер
 * развернул бы её в путь приложения и пользователь увидел бы страницу 404.
 */
final class SsylkaRedaktoraReadModel
{
    /**
     * @param string $redaktorMode `view`|`edit`|`locked`
     * @param int $expiresAt unixtime истечения подписи
     */
    public function __construct(
        public readonly string $ssylka,
        public readonly string $redaktorMode,
        public readonly int $expiresAt,
    )
    {
    }
}
