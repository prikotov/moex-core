<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security\Dto;

final readonly class SecuritySearchDto
{
    public function __construct(
        public string $secid,
        public string $name,
        public string $shortName,
        public string $isin,
        public string $typeName,
        public string $group,
        public ?int $isTraded = null,
        public ?string $primaryBoardId = null,
        public ?string $emitentTitle = null,
        public ?int $rank = null,
        public ?string $match = null,
    ) {
    }
}
