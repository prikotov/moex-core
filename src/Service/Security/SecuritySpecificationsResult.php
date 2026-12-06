<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security;

use Moex\Core\Service\Security\Dto\SecuritySpecificationDto;

final readonly class SecuritySpecificationsResult
{
    /**
     * @param array<SecuritySpecificationDto> $specifications
     * @param array{path: string, query: array<string, scalar|null>}|null $request
     */
    public function __construct(
        public bool $success,
        public ?string $error = null,
        public array $specifications = [],
        public ?array $request = null,
    ) {
    }
}
