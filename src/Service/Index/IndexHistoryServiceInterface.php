<?php

declare(strict_types=1);

namespace Moex\Core\Service\Index;

use Moex\Core\Exception\InfrastructureExceptionInterface;
use Moex\Core\Service\Index\Dto\IndexHistoryDatesRawDto;
use Moex\Core\Service\Index\Dto\IndexHistoryPageRawDto;

interface IndexHistoryServiceInterface
{
    /**
     * Диапазон дат истории (ISS reference 61):
     * GET history/engines/{engine}/markets/{market}/boards/{board}/securities/{security}/dates.json
     * Возвращает сырой блок "dates" без парсинга.
     *
     * @param string $engine режим (stock, currency, …)
     * @param string $market рынок режима (index, …)
     * @param string $board площадка (SNDX, …)
     *
     * @throws InfrastructureExceptionInterface при ошибке запроса или неожиданной форме ответа
     */
    public function getIndexHistoryDates(
        string $security,
        string $board,
        string $engine = 'stock',
        string $market = 'index'
    ): IndexHistoryDatesRawDto;

    /**
     * Страница истории (ISS reference 63):
     * GET history/engines/{engine}/markets/{market}/boards/{board}/securities/{security}.json
     * Возвращает сырые блоки "history" и "history.cursor" без парсинга.
     *
     * @param string|null $from начало периода, YYYY-MM-DD; null — с самой старой записи
     * @param int $start смещение первой строки страницы (0, 100, 200, …); отрицательное — исключение
     * @param string $engine режим (stock, currency, …)
     * @param string $market рынок режима (index, …)
     * @param string $board площадка (SNDX, …)
     *
     * @throws \InvalidArgumentException при отрицательном $start
     * @throws InfrastructureExceptionInterface при ошибке запроса или неожиданной форме ответа
     */
    public function getIndexHistoryPage(
        string $security,
        string $board,
        ?string $from = null,
        int $start = 0,
        string $engine = 'stock',
        string $market = 'index'
    ): IndexHistoryPageRawDto;
}
