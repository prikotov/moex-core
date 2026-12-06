<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security;

use Moex\Core\Service\Security\Dto\SecurityAggregateDto;

final readonly class SecurityAggregatesResult
{
    /**
     * @param array<SecurityAggregateDto> $aggregates
     * @param array{path: string, query: array<string, scalar|null>}|null $request
     */
    public function __construct(
        public bool $success,
        public ?string $error = null,
        public array $aggregates = [],
        public ?array $request = null,
    ) {
    }
}
