<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security;

use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Component\Moex\IssBlocks;
use Moex\Core\Exception\InfrastructureException;
use Moex\Core\Exception\InfrastructureExceptionInterface;
use Moex\Core\Service\Security\Dto\BoardSecuritiesRawDto;
use Moex\Core\Service\Security\Dto\SecurityAggregateDto;
use Moex\Core\Service\Security\Dto\SecurityBoardDto;
use Moex\Core\Service\Security\Dto\SecurityIndexDto;
use Moex\Core\Service\Security\Dto\SecuritySearchDto;
use Moex\Core\Service\Security\Dto\SecuritySpecificationDto;
use Moex\Core\Service\IssDate;
use Override;
use Moex\Core\Service\Security\Dto\SecurityTradeDataDto;

final class SecurityService implements SecurityServiceInterface
{
    private const TRADE_DATA_PATH = 'engines/%s/markets/%s/boards/%s/securities/%s';
    private const TRADE_DATA_COLUMNS = [
        'securities' => 'BOARDID,BOARDNAME,SECID,SHORTNAME,SECNAME,PREVPRICE,PREVDATE,PREVLEGALCLOSEPRICE,DECIMALS',
        'marketdata' => 'SECID,BOARDID,OPEN,LOW,HIGH,LAST,VALTODAY,VOLTODAY,NUMTRADES,TIME,SYSTIME',
    ];
    private const BOARD_SECURITIES_RESPONSE = 'board securities';

    public function __construct(
        private readonly MoexIssComponentInterface $moexComponent,
    ) {
    }

    #[Override]
    public function search(string $query): SecuritySearchResult
    {
        return $this->fetchSearch($query, ranked: false);
    }

    #[Override]
    public function searchRanked(string $query, ?string $type = null, bool $tradedOnly = false): SecuritySearchResult
    {
        $result = $this->fetchSearch($query, ranked: true);
        if (!$result->success) {
            return $result;
        }
        $wantType = $type !== null && $type !== '';
        $securities = array_values(array_filter(
            $result->securities,
            static fn(SecuritySearchDto $s): bool => (!$wantType || $s->typeName === $type)
                && (!$tradedOnly || $s->isTraded === 1)
        ));

        return new SecuritySearchResult(
            success: true,
            securities: $securities,
            request: $result->request,
            fetched: $result->fetched,
            matched: $result->matched
        );
    }

    #[Override]
    public function getSpecification(string $security): SecuritySpecificationsResult
    {
        $path = sprintf('securities/%s', $security);
        $request = ['path' => $path, 'query' => ['iss.only' => 'description,boards']];
        $response = sprintf('securities/%s specification', $security);
        try {
            $content = $this->moexComponent->getContent('securities/%s', [$security], $request['query']);
            $data = IssBlocks::decode($content ?? '', $response);
            $fields = $this->parseDescription(IssBlocks::rows($data, 'description', $response), $response);
            $boardsInIssOrder = self::parseBoards(IssBlocks::rows($data, 'boards', $response));
        } catch (InfrastructureExceptionInterface $e) {
            return new SecuritySpecificationsResult(
                success: false,
                error: $e->getMessage(),
                request: $request,
            );
        }
        $boards = self::sortBoards($boardsInIssOrder);

        $specification = new SecuritySpecificationDto(
            secid: $fields['SECID'] ?? '',
            name: $fields['NAME'] ?? '',
            shortName: $fields['SHORTNAME'] ?? '',
            isin: $fields['ISIN'] ?? '',
            regNumber: $fields['REGNUMBER'] ?? '',
            typeName: $fields['TYPENAME'] ?? '',
            group: $fields['GROUP'] ?? '',
            listLevel: (int)($fields['LISTLEVEL'] ?? 0),
            issueDate: $fields['ISSUEDATE'] ?? '',
            faceValue: $fields['FACEVALUE'] ?? null,
            faceUnit: $fields['FACEUNIT'] ?? null,
            issueSize: isset($fields['ISSUESIZE']) ? (int)$fields['ISSUESIZE'] : null,
            type: isset($fields['TYPE']) ? (string)$fields['TYPE'] : null,
            sector: isset($fields['SECTNAME']) ? (string)$fields['SECTNAME'] : null,
            issuer: isset($fields['ISSUENAME']) ? (string)$fields['ISSUENAME'] : null,
            emitentId: isset($fields['EMITTER_ID']) ? (string)$fields['EMITTER_ID'] : null,
            description: $fields,
            boards: $boards,
            primaryBoard: self::primaryBoard($boards),
            boardsInIssOrder: $boardsInIssOrder,
        );

        return new SecuritySpecificationsResult(
            success: true,
            specifications: [$specification],
            request: $request,
        );
    }

    #[Override]
    public function getTradeData(
        string $security,
        string $engine = 'stock',
        string $market = 'shares',
        string $board = 'TQBR'
    ): SecurityTradeDataResult {
        $urlData = [$engine, $market, $board, $security];
        $request = [
            'path' => sprintf(self::TRADE_DATA_PATH, ...$urlData),
            'query' => [
                'iss.only' => 'securities,marketdata',
                'securities.columns' => self::TRADE_DATA_COLUMNS['securities'],
                'marketdata.columns' => self::TRADE_DATA_COLUMNS['marketdata'],
            ],
        ];
        try {
            $content = $this->moexComponent->getContent(self::TRADE_DATA_PATH, $urlData, $request['query']);
        } catch (InfrastructureExceptionInterface $e) {
            return new SecurityTradeDataResult(
                success: false,
                error: $e->getMessage(),
                request: $request,
            );
        }
        $data = json_decode($content ?? '', true);
        $securities = [];
        $marketData = [];
        foreach (is_array($data[1]['securities'] ?? null) ? $data[1]['securities'] : [] as $item) {
            $securities[] = new SecurityTradeDataDto(
                secid: $item['SECID'] ?? '',
                shortName: $item['SHORTNAME'] ?? '',
                secName: $item['SECNAME'] ?? '',
                boardId: $item['BOARDID'] ?? '',
                boardName: $item['BOARDNAME'] ?? '',
                prevPrice: (float)($item['PREVPRICE'] ?? 0),
                prevDate: $item['PREVDATE'] ?? '',
                decimals: isset($item['DECIMALS']) ? (int)$item['DECIMALS'] : null,
            );
        }
        foreach (is_array($data[1]['marketdata'] ?? null) ? $data[1]['marketdata'] : [] as $item) {
            $marketData[] = new SecurityTradeDataDto(
                secid: $item['SECID'] ?? '',
                shortName: '',
                secName: '',
                boardId: $item['BOARDID'] ?? '',
                boardName: '',
                prevPrice: 0,
                prevDate: '',
                open: isset($item['OPEN']) ? (float)$item['OPEN'] : null,
                low: isset($item['LOW']) ? (float)$item['LOW'] : null,
                high: isset($item['HIGH']) ? (float)$item['HIGH'] : null,
                last: isset($item['LAST']) ? (float)$item['LAST'] : null,
                valToday: isset($item['VALTODAY']) ? (int)$item['VALTODAY'] : null,
                time: $item['TIME'] ?? null,
                valueToday: isset($item['VALTODAY']) ? (float)$item['VALTODAY'] : null,
                volumeToday: isset($item['VOLTODAY']) ? (float)$item['VOLTODAY'] : null,
                numTrades: isset($item['NUMTRADES']) ? (float)$item['NUMTRADES'] : null,
                systime: $item['SYSTIME'] ?? null,
            );
        }
        if (empty($securities) && empty($marketData)) {
            return new SecurityTradeDataResult(
                success: false,
                error: sprintf(
                    'Security "%s" not found on board %s (%s/%s): ISS returned empty blocks',
                    $security,
                    $board,
                    $engine,
                    $market
                ),
                request: $request,
            );
        }

        return new SecurityTradeDataResult(
            success: true,
            securities: $securities,
            marketData: $marketData,
            request: $request,
        );
    }

    #[Override]
    public function getBoardSecuritiesRaw(
        string $security,
        string $engine,
        string $market,
        string $board
    ): BoardSecuritiesRawResult {
        $urlData = [$engine, $market, $board, $security];
        $request = ['path' => sprintf(self::TRADE_DATA_PATH, ...$urlData), 'query' => []];
        $response = self::BOARD_SECURITIES_RESPONSE;
        $context = sprintf(' (security: %s, board: %s, engine: %s, market: %s)', $security, $board, $engine, $market);
        try {
            $content = $this->moexComponent->getContent(self::TRADE_DATA_PATH, $urlData, []);
            $data = IssBlocks::decode($content ?? '', $response, $context);
            $securities = self::rawRows(IssBlocks::rows($data, 'securities', $response, $context));
            $marketdata = self::rawRows(IssBlocks::rows($data, 'marketdata', $response, $context));
            $marketdataYields = IssBlocks::tryRows($data, 'marketdata_yields', $response, $context);
            $dataversion = IssBlocks::tryRows($data, 'dataversion', $response, $context);
        } catch (InfrastructureExceptionInterface $e) {
            return new BoardSecuritiesRawResult(
                success: false,
                error: $e->getMessage(),
                request: $request,
            );
        }

        return new BoardSecuritiesRawResult(
            success: true,
            request: $request,
            securities: $securities,
            marketdata: $marketdata,
            marketdataYields: self::rawRows($marketdataYields ?? []),
            marketdataYieldsPresent: $marketdataYields !== null,
            dataversion: self::rawRows($dataversion ?? []),
            dataversionPresent: $dataversion !== null,
        );
    }

    #[Override]
    public function getAggregates(string $security, ?string $date = null): SecurityAggregatesResult
    {
        $request = ['path' => sprintf('securities/%s/aggregates', $security), 'query' => ['iss.only' => 'aggregates']];
        if ($date !== null) {
            $normalizedDate = $this->normalizeDate($date);
            if ($normalizedDate === null) {
                return new SecurityAggregatesResult(
                    success: false,
                    error: 'Invalid date format. Use YYYY-MM-DD.',
                    request: $request,
                );
            }
            // ISS на date=сегодня отвечает пустым блоком, без date — текущим днём (проверено 2026-12-03).
            if ($normalizedDate < IssDate::today()) {
                $request['query']['date'] = $normalizedDate;
            }
        }
        try {
            $content = $this->moexComponent->getContent('securities/%s/aggregates', [$security], $request['query']);
        } catch (InfrastructureExceptionInterface $e) {
            return new SecurityAggregatesResult(
                success: false,
                error: $e->getMessage(),
                request: $request,
            );
        }
        $data = json_decode($content ?? '', true);
        $aggregates = [];
        foreach (is_array($data[1]['aggregates'] ?? null) ? $data[1]['aggregates'] : [] as $item) {
            $aggregates[] = new SecurityAggregateDto(
                marketName: $item['market_name'] ?? '',
                marketTitle: $item['market_title'] ?? '',
                tradeDate: $item['tradedate'] ?? '',
                secid: $item['secid'] ?? '',
                value: (float)($item['value'] ?? 0),
                volume: (int)($item['volume'] ?? 0),
                numTrades: (int)($item['numtrades'] ?? 0),
                updatedAt: $item['updated_at'] ?? '',
                engine: isset($item['engine']) ? (string)$item['engine'] : null,
            );
        }

        return new SecurityAggregatesResult(
            success: true,
            aggregates: $aggregates,
            request: $request,
        );
    }

    #[Override]
    public function getIndices(string $security, bool $onlyActual = true): SecurityIndicesResult
    {
        $query = $onlyActual ? ['only_actual' => 1] : [];
        $request = ['path' => sprintf('securities/%s/indices', $security), 'query' => $query];
        try {
            $content = $this->moexComponent->getContent('securities/%s/indices', [$security], $query);
        } catch (InfrastructureExceptionInterface $e) {
            return new SecurityIndicesResult(
                success: false,
                error: $e->getMessage(),
                request: $request,
            );
        }
        $data = json_decode($content ?? '', true);
        $rows = is_array($data[1]['indices'] ?? null) ? $data[1]['indices'] : [];
        $asOf = null;
        foreach ($rows as $item) {
            $till = (string)($item['TILL'] ?? '');
            if ($till !== '' && ($asOf === null || $till > $asOf)) {
                $asOf = $till;
            }
        }
        $indices = [];
        foreach ($rows as $item) {
            $till = $item['TILL'] ?? null;
            $indices[] = new SecurityIndexDto(
                secid: $item['SECID'] ?? '',
                shortName: $item['SHORTNAME'] ?? '',
                from: $item['FROM'] ?? '',
                till: $till,
                currentValue: isset($item['CURRENTVALUE']) ? (float)$item['CURRENTVALUE'] : null,
                lastChangePrc: isset($item['LASTCHANGEPRC']) ? (float)$item['LASTCHANGEPRC'] : null,
                lastChange: isset($item['LASTCHANGE']) ? (float)$item['LASTCHANGE'] : null,
                isActive: $onlyActual ? true : ($asOf !== null && $till === $asOf),
            );
        }
        if (!$onlyActual) {
            usort(
                $indices,
                static fn(SecurityIndexDto $a, SecurityIndexDto $b): int
                    => [$b->isActive, $a->secid] <=> [$a->isActive, $b->secid]
            );
        }

        return new SecurityIndicesResult(
            success: true,
            indices: $indices,
            request: $request,
            asOf: $asOf,
        );
    }

    private function fetchSearch(string $query, bool $ranked): SecuritySearchResult
    {
        $request = ['path' => 'securities', 'query' => ['q' => $query, 'iss.only' => 'securities']];
        try {
            $content = $this->moexComponent->getContent('securities', [], $request['query']);
        } catch (InfrastructureExceptionInterface $e) {
            return new SecuritySearchResult(
                success: false,
                error: $e->getMessage(),
                request: $request,
            );
        }
        $data = json_decode($content ?? '', true);
        $rows = is_array($data[1]['securities'] ?? null) ? $data[1]['securities'] : [];
        $rankedRows = $ranked ? SearchRanker::rank($rows, $query) : $rows;
        $securities = [];
        foreach ($rankedRows as $item) {
            $securities[] = new SecuritySearchDto(
                secid: $item['secid'] ?? '',
                name: $item['name'] ?? '',
                shortName: $item['shortname'] ?? '',
                isin: $item['isin'] ?? '',
                typeName: $item['type'] ?? '',
                group: $item['group'] ?? '',
                isTraded: isset($item['is_traded']) ? (int)$item['is_traded'] : null,
                primaryBoardId: isset($item['primary_boardid']) ? (string)$item['primary_boardid'] : null,
                emitentTitle: isset($item['emitent_title']) ? (string)$item['emitent_title'] : null,
                rank: isset($item['rank']) ? (int)$item['rank'] : null,
                match: isset($item['match']) ? (string)$item['match'] : null,
            );
        }

        return new SecuritySearchResult(
            success: true,
            securities: $securities,
            request: $request,
            fetched: count($rows),
            matched: count($rankedRows),
        );
    }

    /**
     * @param list<array<string, null|scalar>> $rows
     * @return list<BoardSecuritiesRawDto>
     */
    private static function rawRows(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[] = new BoardSecuritiesRawDto(
                fields: $row,
                secid: isset($row['SECID']) ? (string)$row['SECID'] : null,
                boardid: isset($row['BOARDID']) ? (string)$row['BOARDID'] : null,
            );
        }

        return $result;
    }

    /**
     * @param list<array<string, null|scalar>> $rows
     * @return list<SecurityBoardDto>
     */
    private static function parseBoards(array $rows): array
    {
        $boards = [];
        foreach ($rows as $row) {
            $boards[] = new SecurityBoardDto(
                boardId: (string)($row['boardid'] ?? ''),
                title: (string)($row['title'] ?? ''),
                engine: (string)($row['engine'] ?? ''),
                market: (string)($row['market'] ?? ''),
                isTraded: (int)($row['is_traded'] ?? 0),
                isPrimary: (int)($row['is_primary'] ?? 0),
                currencyId: isset($row['currencyid']) ? (string)$row['currencyid'] : null,
                listedFrom: isset($row['listed_from']) ? (string)$row['listed_from'] : null,
                listedTill: isset($row['listed_till']) ? (string)$row['listed_till'] : null,
                historyFrom: isset($row['history_from']) ? (string)$row['history_from'] : null,
                historyTill: isset($row['history_till']) ? (string)$row['history_till'] : null,
                decimals: isset($row['decimals']) ? (int)$row['decimals'] : null,
                secId: isset($row['secid']) ? (string)$row['secid'] : null,
                boardGroupId: isset($row['board_group_id']) ? (int)$row['board_group_id'] : null,
                marketId: isset($row['market_id']) ? (int)$row['market_id'] : null,
                engineId: isset($row['engine_id']) ? (int)$row['engine_id'] : null,
            );
        }

        return $boards;
    }

    /**
     * Основная площадка первой, затем торгуемые; порядок равных сохраняется.
     *
     * @param list<SecurityBoardDto> $boards
     * @return list<SecurityBoardDto>
     */
    private static function sortBoards(array $boards): array
    {
        usort(
            $boards,
            static fn(SecurityBoardDto $a, SecurityBoardDto $b): int
                => [$b->isPrimary, $b->isTraded] <=> [$a->isPrimary, $a->isTraded]
        );

        return $boards;
    }

    /**
     * Основная площадка: is_primary=1, иначе первая торгуемая, иначе первая.
     *
     * @param list<SecurityBoardDto> $boards
     */
    private static function primaryBoard(array $boards): ?SecurityBoardDto
    {
        foreach ($boards as $board) {
            if ($board->isPrimary === 1) {
                return $board;
            }
        }
        foreach ($boards as $board) {
            if ($board->isTraded === 1) {
                return $board;
            }
        }

        return $boards[0] ?? null;
    }

    private function normalizeDate(string $date): ?string
    {
        $dt = date_create_immutable($date);

        return $dt === false ? null : $dt->format('Y-m-d');
    }

    /**
     * Блок description: [{name, value}] → карта name => value; дубликат имени
     * оставляет последнее значение. Нестрокое имя строки — ошибка ответа, а не
     * пустая карта.
     *
     * @param list<array<string, null|scalar>> $rows
     * @return array<string, mixed>
     */
    private function parseDescription(array $rows, string $response): array
    {
        $fields = [];
        foreach ($rows as $item) {
            $name = $item['name'] ?? null;
            if (!is_string($name)) {
                throw new InfrastructureException(sprintf(
                    'Row of block "description" has non-string "name" in MOEX ISS %s',
                    $response
                ));
            }

            $fields[$name] = $item['value'] ?? null;
        }

        return $fields;
    }
}
