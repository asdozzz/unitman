<?php

namespace App\Unitman\Business\ReadModel;

/**
 * Проект хранилища, который не удалось создать как проект Unitman.
 */
final readonly class PropuzhenniyProekt
{
    public function __construct(public string $code, public string $reason)
    {
    }

}
