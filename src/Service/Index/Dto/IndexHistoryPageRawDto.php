<?php

declare(strict_types=1);

namespace Moex\Core\Service\Index\Dto;

/**
 * Сырые блоки "history" и "history.cursor" из ответа ISS
 * history/engines/{engine}/markets/{market}/boards/{board}/securities/{security}.json.
 *
 * Живой формат ISS (проверено 2026-12-06 17:33 +07:00, iss.meta=off&iss.json=extended):
 * [{"charsetinfo": {"name": "utf-8"}}, {"history": [...],
 * "history.cursor": [{"INDEX": 0, "TOTAL": 4, "PAGESIZE": 100}]}].
 * Строка history:
 * {"BOARDID": "SNDX", "SECID": "IMOEX", "TRADEDATE": "2026-12-01", "SHORTNAME": "Индекс МосБиржи",
 * "NAME": "Индекс МосБиржи", "CLOSE": 2297.2, "OPEN": 2342.3, "HIGH": 2350.25, "LOW": 2291.42,
 * "VALUE": 67405806238.11, "DURATION": 0, "YIELD": 0, "DECIMALS": 2, "CAPITALIZATION": 5716119213771.997,
 * "CURRENCYID": "RUB", "DIVISOR": 2488299883.6111, "TRADINGSESSION": "3", "VOLUME": null,
 * "TRADE_SESSION_DATE": "2026-12-01", "RECALC_DATE": null}.
 * За пределами TOTAL и для неизвестного SECID/площадки — HTTP 200 и history: []; курсор приходит как
 * [{"INDEX": 10, "TOTAL": 4, "PAGESIZE": 100}] или [{"INDEX": 0, "TOTAL": 0, "PAGESIZE": 100}].
 *
 * Сервис возвращает блоки как есть, без кастов и валидации; разбор делает consuming-проект.
 */
final readonly class IndexHistoryPageRawDto
{
    /**
     * @param list<array<string, null|scalar>> $history
     * @param list<array<string, null|scalar>> $cursor сырые строки history.cursor: INDEX, TOTAL, PAGESIZE
     * @param array{path: string, query: array<string, scalar|null>} $request путь и параметры запроса к ISS
     */
    public function __construct(
        public array $history,
        public array $cursor,
        public array $request,
    ) {
    }
}
