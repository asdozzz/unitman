<?php

declare(strict_types=1);

namespace App\Settings\Business\ReadModel;

/**
 * Статус эффективной конфигурации почты для индикатора в UI.
 */
final class StatusPochtyReadModel
{
    /**
     * @param list<string> $missingFields
     */
    public function __construct(
        public readonly string $source,
        public readonly bool $configured,
        public readonly array $missingFields,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'configured' => $this->configured,
            'missingFields' => $this->missingFields,
        ];
    }
}
