<?php

namespace App\Unitman\Business\ReadModel;

readonly class ProektHranilisha
{
    public function __construct(
        public string $value,
        public string $name,
        public ?string $defaultBranch = null,
    ) {
    }

}
