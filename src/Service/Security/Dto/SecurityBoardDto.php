<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security\Dto;

/**
 * Площадка торговли бумаги из блока boards спецификации.
 *
 * Имя `secId` (а не `secid`, как в остальных DTO) — по legacy-контракту consuming-проекта.
 */
final readonly class SecurityBoardDto
{
    public function __construct(
        public string $boardId,
        public string $title,
        public string $engine,
        public string $market,
        public int $isTraded,
        public int $isPrimary,
        public ?string $currencyId = null,
        public ?string $listedFrom = null,
        public ?string $listedTill = null,
        public ?string $historyFrom = null,
        public ?string $historyTill = null,
        public ?int $decimals = null,
        public ?string $secId = null,
        public ?int $boardGroupId = null,
        public ?int $marketId = null,
        public ?int $engineId = null,
    ) {
    }
}
