<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security\Dto;

final readonly class SecuritySpecificationDto
{
    /**
     * @param array<string, mixed> $description все поля блока description: name => value
     * @param list<SecurityBoardDto> $boards площадки бумаги, основная первая, затем торгуемые
     * @param list<SecurityBoardDto> $boardsInIssOrder те же объекты, что в boards, но в порядке ответа ISS
     */
    public function __construct(
        public string $secid,
        public string $name,
        public string $shortName,
        public string $isin,
        public string $regNumber,
        public string $typeName,
        public string $group,
        public int $listLevel,
        public string $issueDate,
        public ?string $faceValue = null,
        public ?string $faceUnit = null,
        public ?int $issueSize = null,
        public ?string $type = null,
        public ?string $sector = null,
        public ?string $issuer = null,
        public ?string $emitentId = null,
        public array $description = [],
        public array $boards = [],
        public ?SecurityBoardDto $primaryBoard = null,
        public array $boardsInIssOrder = [],
    ) {
    }
}
