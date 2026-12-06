<?php

declare(strict_types=1);

namespace Moex\Core\Service\Candle;

use Moex\Core\Service\Candle\Dto\CandleDto;

final readonly class CandlesResult
{
    /**
     * @param array<CandleDto> $candles
     * @param array<int, array{path: string, query: array<string, scalar|null>}> $requests
     *     страницы истории по порядку запросов
     * @param int $pages число запросов к ISS
     * @param bool $truncated история оборвана по maxPages — есть ещё более поздние свечи
     */
    public function __construct(
        public bool $success,
        public ?string $error = null,
        public array $candles = [],
        public array $requests = [],
        public int $pages = 0,
        public bool $truncated = false,
    ) {
    }
}
