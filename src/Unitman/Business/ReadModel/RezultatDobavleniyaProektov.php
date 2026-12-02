<?php

namespace App\Unitman\Business\ReadModel;

/**
 * Результат массового создания проектов из выбранных проектов хранилища.
 */
final readonly class RezultatDobavleniyaProektov
{
    /**
     * @param string[] $created
     * @param PropuzhenniyProekt[] $skipped
     */
    public function __construct(public array $created, public array $skipped)
    {
    }

}
