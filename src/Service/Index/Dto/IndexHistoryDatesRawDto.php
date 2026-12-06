<?php

declare(strict_types=1);

namespace Moex\Core\Service\Index\Dto;

/**
 * Сырой блок "dates" из ответа ISS
 * history/engines/{engine}/markets/{market}/boards/{board}/securities/{security}/dates.json.
 *
 * Живой формат ISS (проверено 2026-12-06 17:33 +07:00, iss.meta=off&iss.json=extended):
 * [{"charsetinfo": {"name": "utf-8"}}, {"dates": [{"from": "1997-09-22", "till": "2026-12-04"}]}].
 * Без истории (в том числе для неизвестной площадки) — HTTP 200 и [{"from": null, "till": null}], не ошибка.
 *
 * Сервис возвращает блок как есть, без кастов и валидации; разбор делает consuming-проект.
 */
final readonly class IndexHistoryDatesRawDto
{
    /**
     * @param list<array<string, null|scalar>> $dates
     * @param array{path: string, query: array<string, scalar|null>} $request путь и параметры запроса к ISS
     */
    public function __construct(
        public array $dates,
        public array $request,
    ) {
    }
}
