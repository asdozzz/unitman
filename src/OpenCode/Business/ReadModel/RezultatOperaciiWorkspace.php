<?php

declare(strict_types=1);

namespace App\OpenCode\Business\ReadModel;

/**
 * Результат операции жизненного цикла workspace на стороне Runner.
 *
 * `status` — `UmeetUpravlyatWorkspace::RESULT_SUCCESS|RESULT_FAILURE`. При
 * неудаче `errorKey` — стабильный ключ перевода, а `errorMessage` — настоящий
 * текст причины (вывод раннера без секретов). Он может отсутствовать, если
 * раннер старой версии или ошибка возникла до выполнения активности.
 */
final class RezultatOperaciiWorkspace
{
    public function __construct(
        public readonly string $status,
        public readonly ?string $errorKey = null,
        public readonly ?string $errorMessage = null,
    ) {
    }

    public function uspeshno(): bool
    {
        return $this->status === 'success';
    }
}
