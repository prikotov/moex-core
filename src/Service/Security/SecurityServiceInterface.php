<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security;

use Moex\Core\Service\Security\Dto\SecurityAggregateDto;
use Moex\Core\Service\Security\Dto\SecurityIndexDto;
use Moex\Core\Service\Security\Dto\SecuritySearchDto;
use Moex\Core\Service\Security\Dto\SecuritySpecificationDto;
use Moex\Core\Service\Security\Dto\SecurityTradeDataDto;

interface SecurityServiceInterface
{
    public function search(string $query): SecuritySearchResult;

    /**
     * Поиск с ранжированием (SearchRanker) и фильтрами: по типу бумаги
     * (common_share, preferred_share, bond, …) и только торгуемые.
     */
    public function searchRanked(
        string $query,
        ?string $type = null,
        bool $tradedOnly = false
    ): SecuritySearchResult;

    public function getSpecification(string $security): SecuritySpecificationsResult;

    /**
     * @param string $engine режим (stock, currency, …)
     * @param string $market рынок режима (shares, bonds, …)
     * @param string $board площадка (TQBR, TQCB, …)
     */
    public function getTradeData(
        string $security,
        string $engine = 'stock',
        string $market = 'shares',
        string $board = 'TQBR'
    ): SecurityTradeDataResult;

    /**
     * Сырые строки блоков securities, marketdata, marketdata_yields и dataversion ответа
     * engines/{engine}/markets/{market}/boards/{board}/securities/{security} без фильтров колонок
     * (без iss.only и *.columns): значения без кастов, порядок строк — как в ответе ISS.
     * Отсутствие или битость обязательных блоков securities и marketdata — success=false;
     * отсутствие marketdata_yields или dataversion — не ошибка (список пуст, marketdataYieldsPresent=false).
     *
     * @param string $engine режим (stock, currency, …)
     * @param string $market рынок режима (shares, bonds, …)
     * @param string $board площадка (TQBR, TQCB, …)
     */
    public function getBoardSecuritiesRaw(
        string $security,
        string $engine,
        string $market,
        string $board
    ): BoardSecuritiesRawResult;

    public function getAggregates(string $security, ?string $date = null): SecurityAggregatesResult;

    /**
     * @param bool $onlyActual true — только действующие индексы (параметр ISS only_actual=1);
     *                         false — все записи, включая исключённые (isActive=false)
     */
    public function getIndices(string $security, bool $onlyActual = true): SecurityIndicesResult;
}
