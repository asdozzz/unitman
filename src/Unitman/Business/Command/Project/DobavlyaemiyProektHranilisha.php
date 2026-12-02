<?php

namespace App\Unitman\Business\Command\Project;

/**
 * Проект хранилища, выбранный для массового создания в Unitman.
 */
final class DobavlyaemiyProektHranilisha
{
    public function __construct(
        public readonly string $code,
        public readonly ?string $name = null,
        public readonly ?string $mainBranch = null,
    ) {
    }

}
