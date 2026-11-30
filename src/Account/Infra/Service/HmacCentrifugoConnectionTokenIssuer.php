<?php

declare(strict_types=1);

namespace App\Account\Infra\Service;

/**
 * Выдаёт connection-токен Centrifugo для текущего пользователя.
 *
 * При `allow_anonymous_connect_without_token: false` Centrifugo требует JWT при
 * подключении. Токен — HS256, подписанный общим секретом `CENTRIFUGO_SECRET`:
 * тот же секрет Centrifugo получает как `CENTRIFUGO_TOKEN_HMAC_SECRET_KEY`
 * (см. entrypoint контейнера). Поэтому отдельный ключ не нужен.
 *
 * `sub` — идентификатор аккаунта; `exp` ограничивает время жизни токена, чтобы
 * утёкший токен нельзя было использовать бесконечно. Клиент запрашивает новый
 * токен через `getToken` при переподключении/истечении.
 */
final class HmacCentrifugoConnectionTokenIssuer
{
    private const ALGORITHM = 'sha256';

    public function __construct(
        private readonly string $centrifugoSecret,
        private readonly int $ttlSeconds = 3600,
    ) {
    }

    public function vydat(string $userId): string
    {
        $header = $this->base64Url(json_encode(
            ['alg' => 'HS256', 'typ' => 'JWT'],
            JSON_THROW_ON_ERROR,
        ));
        $payload = $this->base64Url(json_encode(
            ['sub' => $userId, 'exp' => time() + $this->ttlSeconds],
            JSON_THROW_ON_ERROR,
        ));

        $signature = $this->base64Url(
            hash_hmac(self::ALGORITHM, $header . '.' . $payload, $this->centrifugoSecret, true),
        );

        return $header . '.' . $payload . '.' . $signature;
    }

    private function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
