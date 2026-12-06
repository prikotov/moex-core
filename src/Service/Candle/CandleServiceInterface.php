<?php

declare(strict_types=1);

namespace Moex\Core\Service\Candle;

interface CandleServiceInterface
{
    /**
     * @param string $interval интервал: 1, 10, 60 минут, 24 (день), 7, 31 (месяц), 4 (недели)
     * @param string $engine режим (stock, currency, …)
     * @param string $market рынок режима (shares, bonds, …)
     * @param string $board площадка (TQBR, TQCB, …)
     * @param int $maxPages больше 1 — добирать историю постранично (ISS отдаёт не более
     *                    500 свечей за запрос); результат получает pages, truncated, requests
     * @param bool $mainSessionOnly убрать строки выходных и праздничных вечерних сессий (CandleSessionFilter)
     */
    public function getCandles(
        string $security,
        ?string $from = null,
        ?string $to = null,
        string $interval = '10',
        string $engine = 'stock',
        string $market = 'shares',
        string $board = 'TQBR',
        int $maxPages = 1,
        bool $mainSessionOnly = false
    ): CandlesResult;
}
