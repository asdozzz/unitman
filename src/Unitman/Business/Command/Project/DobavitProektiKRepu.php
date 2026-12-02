<?php

namespace App\Unitman\Business\Command\Project;

final class DobavitProektiKRepu
{
    /**
     * @param DobavlyaemiyProektHranilisha[] $projects
     */
    public function __construct(
        public readonly string $repoId,
        public readonly array $projects = [],
    ) {
    }

}
