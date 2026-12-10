<?php

declare(strict_types=1);

namespace Moex\Core\Tests\Service\Security;

use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Exception\InfrastructureException;
use Moex\Core\Service\IssDate;
use Moex\Core\Service\Security\BoardSecuritiesRawResult;
use Moex\Core\Service\Security\Dto\BoardSecuritiesRawDto;
use Moex\Core\Service\Security\Dto\SecurityBoardDto;
use Moex\Core\Service\Security\SecurityService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SecurityServiceTest extends TestCase
{
    private const BOARD_SECURITIES_PATH = 'engines/%s/markets/%s/boards/%s/securities/%s';
    private const BOARD_SECURITIES_SBER_URL_DATA = ['stock', 'shares', 'TQBR', 'SBER'];
    private const BOARD_SECURITIES_SBER_CONTEXT = ' (security: SBER, board: TQBR, engine: stock, market: shares)';
    private const BOARD_SECURITIES_NOPE_URL_DATA = ['stock', 'shares', 'TQBR', 'NOPE'];
    private const BOARD_SECURITIES_BOND_URL_DATA = ['stock', 'bonds', 'TQCB', 'RU000A10BK17'];

    /**
     * Форма payload — extended-вид ISS (iss.meta=off&iss.json=extended): второй элемент содержит блоки
     * securities / marketdata / marketdata_yields / dataversion списками ассоциативных строк. Состав колонок
     * securities и marketdata — по legacy-примеру Yii2 stocks; живой ответ заморожен с 2026-12-07 и не проверялся,
     * колонки marketdata_yields и dataversion в фикстурах условные.
     */
    private const BOARD_SECURITIES_PAYLOAD = <<<'JSON'
        [{"charsetinfo":{"name":"utf-8"}},
         {"securities":[
           {"BOARDID":"TQBR","SHORTNAME":"СберБанк","DECIMALS":2,"CURRENCYID":"RUB","SECID":"SBER",
            "ISIN":"RU0009029540","LOTSIZE":10,"FACEVALUE":3,"STATUS":"N","SECTYPE":"A",
            "BOARDNAME":"Т+: Акции и ДР - безадрес.",
            "SECNAME":"Сбербанк России ПАО","LATNAME":"Sberbank","REGNUMBER":"10301481B","REMARKS":null,
            "MARKETCODE":"FOND","INSTRID":"09048","SECTORID":"Oktrg","FACEUNIT":"RUB","ISSUESIZE":21574696000,
            "LISTLEVEL":1,"MINSTEP":0.01,"PREVPRICE":267.45,"PREVDATE":"2026-12-08","SETTLEDATE":"2026-12-09",
            "PREVWAPRICE":267.11,"PREVLEGALCLOSEPRICE":265.1,"PREVADMITTEDQUOTE":267.0},
           {"BOARDID":"TQBR","SECID":"SBER","SHORTNAME":"СберБанк","PREVPRICE":268.1,"PREVDATE":"2026-12-09"}],
          "marketdata":[
           {"BOARDID":"TQBR","SECID":"SBER","TRADINGSTATUS":"T","OPEN":268.0,"LOW":265.5,"HIGH":270.0,"LAST":269.0,
            "BID":null,"OFFER":null,"VALTODAY":15000000000.75,"VALTODAY_RUR":15000000000.75,"VALTODAY_USD":null,
            "VOLTODAY":5500,"NUMTRADES":1200,"WAPRICE":268.31,"MARKETPRICE":269.0,"MARKETPRICETODAY":268.87,
            "LASTTOPREVPRICE":1.55,"TIME":"18:39:59","SYSTIME":"2026-12-08 18:40:01","SEQNUM":11720766,
            "CLOSINGAUCTIONPRICE":null,"CLOSINGAUCTIONVOLUME":null,"ETFSETTLECURRENCY":"",
            "NUMBIDS":null,"NUMOFFERS":null}],
          "dataversion":[{"seqnum":"11720766","msgdate":"2026-12-08 18:40:01"}]}]
        JSON;

    private const BOARD_SECURITIES_ROW_EXPECTED = [
        'BOARDID' => 'TQBR',
        'SHORTNAME' => 'СберБанк',
        'DECIMALS' => 2,
        'CURRENCYID' => 'RUB',
        'SECID' => 'SBER',
        'ISIN' => 'RU0009029540',
        'LOTSIZE' => 10,
        'FACEVALUE' => 3,
        'STATUS' => 'N',
        'SECTYPE' => 'A',
        'BOARDNAME' => 'Т+: Акции и ДР - безадрес.',
        'SECNAME' => 'Сбербанк России ПАО',
        'LATNAME' => 'Sberbank',
        'REGNUMBER' => '10301481B',
        'REMARKS' => null,
        'MARKETCODE' => 'FOND',
        'INSTRID' => '09048',
        'SECTORID' => 'Oktrg',
        'FACEUNIT' => 'RUB',
        'ISSUESIZE' => 21574696000,
        'LISTLEVEL' => 1,
        'MINSTEP' => 0.01,
        'PREVPRICE' => 267.45,
        'PREVDATE' => '2026-12-08',
        'SETTLEDATE' => '2026-12-09',
        'PREVWAPRICE' => 267.11,
        'PREVLEGALCLOSEPRICE' => 265.1,
        'PREVADMITTEDQUOTE' => 267.0,
    ];

    private const BOARD_MARKETDATA_ROW_EXPECTED = [
        'BOARDID' => 'TQBR',
        'SECID' => 'SBER',
        'TRADINGSTATUS' => 'T',
        'OPEN' => 268.0,
        'LOW' => 265.5,
        'HIGH' => 270.0,
        'LAST' => 269.0,
        'BID' => null,
        'OFFER' => null,
        'VALTODAY' => 15000000000.75,
        'VALTODAY_RUR' => 15000000000.75,
        'VALTODAY_USD' => null,
        'VOLTODAY' => 5500,
        'NUMTRADES' => 1200,
        'WAPRICE' => 268.31,
        'MARKETPRICE' => 269.0,
        'MARKETPRICETODAY' => 268.87,
        'LASTTOPREVPRICE' => 1.55,
        'TIME' => '18:39:59',
        'SYSTIME' => '2026-12-08 18:40:01',
        'SEQNUM' => 11720766,
        'CLOSINGAUCTIONPRICE' => null,
        'CLOSINGAUCTIONVOLUME' => null,
        'ETFSETTLECURRENCY' => '',
        'NUMBIDS' => null,
        'NUMOFFERS' => null,
    ];
    private MoexIssComponentInterface&MockObject $moexComponent;
    private SecurityService $service;

    protected function setUp(): void
    {
        $this->moexComponent = $this->createMock(MoexIssComponentInterface::class);
        $this->service = new SecurityService($this->moexComponent);
    }

    public function testGetSpecificationReturnsSpecificationDto(): void
    {
        $json = json_encode([
            1 => [
                'description' => [
                    ['name' => 'SECID', 'value' => 'SBER'],
                    ['name' => 'NAME', 'value' => 'Сбербанк России ПАО'],
                    ['name' => 'SHORTNAME', 'value' => 'СберБанк'],
                    ['name' => 'ISIN', 'value' => 'RU0009029540'],
                    ['name' => 'REGNUMBER', 'value' => '10301481B'],
                    ['name' => 'TYPENAME', 'value' => 'Акция'],
                    ['name' => 'GROUP', 'value' => 'EQ_SHAR'],
                    ['name' => 'LISTLEVEL', 'value' => '1'],
                    ['name' => 'ISSUEDATE', 'value' => '2011-04-26'],
                    ['name' => 'FACEVALUE', 'value' => '3'],
                    ['name' => 'FACEUNIT', 'value' => 'RUB'],
                    ['name' => 'ISSUESIZE', 'value' => '21574696000'],
                    ['name' => 'TYPE', 'value' => 'common_share'],
                    ['name' => 'ISSUENAME', 'value' => 'ПАО Сбербанк'],
                    ['name' => 'EMITTER_ID', 'value' => '1052'],
                ],
                // Живой блок boards: 51 площадка, основная TQBR не первая в ответе ISS.
                'boards' => [
                    [
                        'boardid' => 'TQBR',
                        'title' => 'Т+: Акции и ДР - безадрес.',
                        'engine' => 'stock',
                        'market' => 'shares',
                        'is_traded' => 1,
                        'is_primary' => 1,
                        'currencyid' => 'RUB',
                        'decimals' => 2,
                    ],
                    [
                        'boardid' => 'TQBS',
                        'title' => 'Т+: Акции и ДР - (b)',
                        'engine' => 'stock',
                        'market' => 'shares',
                        'is_traded' => 0,
                        'is_primary' => 0,
                        'currencyid' => 'RUB',
                        'decimals' => 2,
                    ],
                ],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with('securities/%s', ['SBER'], ['iss.only' => 'description,boards'])
            ->willReturn($json);

        $result = $this->service->getSpecification('SBER');

        $this->assertTrue($result->success);
        $this->assertNull($result->error);
        $this->assertCount(1, $result->specifications);

        $spec = $result->specifications[0];
        $this->assertSame('SBER', $spec->secid);
        $this->assertSame('Сбербанк России ПАО', $spec->name);
        $this->assertSame('СберБанк', $spec->shortName);
        $this->assertSame('RU0009029540', $spec->isin);
        $this->assertSame('10301481B', $spec->regNumber);
        $this->assertSame('Акция', $spec->typeName);
        $this->assertSame('EQ_SHAR', $spec->group);
        $this->assertSame(1, $spec->listLevel);
        $this->assertSame('2011-04-26', $spec->issueDate);
        $this->assertSame('3', $spec->faceValue);
        $this->assertSame('RUB', $spec->faceUnit);
        $this->assertSame(21574696000, $spec->issueSize);
        $this->assertSame('common_share', $spec->type);
        $this->assertSame('ПАО Сбербанк', $spec->issuer);
        $this->assertSame('1052', $spec->emitentId);
        $this->assertSame('10301481B', $spec->description['REGNUMBER']);
        $this->assertCount(2, $spec->boards);
        $this->assertNotNull($spec->primaryBoard);
        $this->assertSame('TQBR', $spec->primaryBoard->boardId);
        $this->assertSame(
            ['path' => 'securities/SBER', 'query' => ['iss.only' => 'description,boards']],
            $result->request
        );
    }

    public function testGetSpecificationExposesBoardIdentityFieldsInIssOrder(): void
    {
        $json = json_encode([
            1 => [
                'description' => [
                    ['name' => 'SECID', 'value' => 'SBER'],
                    ['name' => 'NAME', 'value' => 'Сбербанк России ПАО'],
                    ['name' => 'SHORTNAME', 'value' => 'СберБанк'],
                    ['name' => 'ISIN', 'value' => 'RU0009029540'],
                    ['name' => 'REGNUMBER', 'value' => '10301481B'],
                    ['name' => 'TYPENAME', 'value' => 'Акция'],
                    ['name' => 'GROUP', 'value' => 'EQ_SHAR'],
                    ['name' => 'LISTLEVEL', 'value' => '1'],
                    ['name' => 'ISSUEDATE', 'value' => '2011-04-26'],
                ],
                // Порядок строк — как в живом ответе ISS (iss.json=extended, iss.meta=off, 2026-12-07):
                // основная TQBR не первая. Состав колонок boards — 17, history у TQBR пустой (null).
                'boards' => [
                    [
                        'secid' => 'SBER',
                        'boardid' => 'TQBS',
                        'title' => 'Т+: Акции и ДР - (b)',
                        'board_group_id' => 58,
                        'market_id' => 1,
                        'market' => 'shares',
                        'engine_id' => 1,
                        'engine' => 'stock',
                        'is_traded' => 0,
                        'decimals' => 2,
                        'history_from' => '2013-03-25',
                        'history_till' => '2026-12-04',
                        'listed_from' => '2013-03-25',
                        'listed_till' => '2026-12-07',
                        'is_primary' => 0,
                        'currencyid' => 'RUB',
                        'unit' => 'M',
                    ],
                    [
                        'secid' => 'SBER',
                        'boardid' => 'TQBR',
                        'title' => 'Т+: Акции и ДР - безадрес.',
                        'board_group_id' => 57,
                        'market_id' => 1,
                        'market' => 'shares',
                        'engine_id' => 1,
                        'engine' => 'stock',
                        'is_traded' => 1,
                        'decimals' => 2,
                        'history_from' => null,
                        'history_till' => null,
                        'listed_from' => '2013-03-25',
                        'listed_till' => '2026-12-07',
                        'is_primary' => 1,
                        'currencyid' => 'RUB',
                        'unit' => 'M',
                    ],
                    [
                        'secid' => 'SBER',
                        'boardid' => 'SPEQ',
                        'title' => 'Поставка по СК (акции)',
                        'board_group_id' => 125,
                        'market_id' => 1,
                        'market' => 'shares',
                        'engine_id' => 1,
                        'engine' => 'stock',
                        'is_traded' => 1,
                        'decimals' => 6,
                        'history_from' => '2018-06-29',
                        'history_till' => '2026-09-18',
                        'listed_from' => '2018-06-29',
                        'listed_till' => '2026-12-07',
                        'is_primary' => 0,
                        'currencyid' => 'RUB',
                        'unit' => 'M',
                    ],
                ],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with('securities/%s', ['SBER'], ['iss.only' => 'description,boards'])
            ->willReturn($json);

        $result = $this->service->getSpecification('SBER');

        $this->assertTrue($result->success);

        $spec = $result->specifications[0];
        $this->assertSame(
            ['TQBS', 'TQBR', 'SPEQ'],
            array_map(static fn(SecurityBoardDto $board): string => $board->boardId, $spec->boardsInIssOrder)
        );
        $this->assertSame(
            ['TQBR', 'SPEQ', 'TQBS'],
            array_map(static fn(SecurityBoardDto $board): string => $board->boardId, $spec->boards)
        );
        $tqbr = $spec->boardsInIssOrder[1];
        $this->assertSame('SBER', $tqbr->secId);
        $this->assertSame(57, $tqbr->boardGroupId);
        $this->assertSame(1, $tqbr->marketId);
        $this->assertSame(1, $tqbr->engineId);
        $this->assertNull($tqbr->historyFrom);
        $this->assertNull($tqbr->historyTill);
        $this->assertSame($spec->boards[0], $spec->boardsInIssOrder[1]);
        $this->assertSame($spec->boards[1], $spec->boardsInIssOrder[2]);
        $this->assertNotNull($spec->primaryBoard);
        $this->assertSame('TQBR', $spec->primaryBoard->boardId);
        $this->assertArrayNotHasKey('unit', get_object_vars($tqbr));
    }

    public function testGetSpecificationLeavesMissingBoardIdentityFieldsNull(): void
    {
        $json = json_encode([
            1 => [
                'description' => [
                    ['name' => 'SECID', 'value' => 'SBER'],
                ],
                'boards' => [
                    [
                        'boardid' => 'TQBR',
                        'title' => 'Т+: Акции и ДР - безадрес.',
                        'engine' => 'stock',
                        'market' => 'shares',
                        'is_traded' => 1,
                        'is_primary' => 1,
                    ],
                ],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with('securities/%s', ['SBER'], ['iss.only' => 'description,boards'])
            ->willReturn($json);

        $result = $this->service->getSpecification('SBER');

        $this->assertTrue($result->success);

        $spec = $result->specifications[0];
        $this->assertCount(1, $spec->boardsInIssOrder);
        $board = $spec->boardsInIssOrder[0];
        $this->assertNull($board->secId);
        $this->assertNull($board->boardGroupId);
        $this->assertNull($board->marketId);
        $this->assertNull($board->engineId);
    }

    public function testGetSpecificationReturnsEmptyBoardsForUnknownSecurity(): void
    {
        $json = json_encode([
            1 => [
                'description' => [],
                'boards' => [],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with('securities/%s', ['ZZZZZZ'], ['iss.only' => 'description,boards'])
            ->willReturn($json);

        $result = $this->service->getSpecification('ZZZZZZ');

        $this->assertTrue($result->success);
        $this->assertNull($result->error);

        $spec = $result->specifications[0];
        $this->assertSame([], $spec->boards);
        $this->assertSame([], $spec->boardsInIssOrder);
        $this->assertSame([], $spec->description);
        $this->assertNull($spec->primaryBoard);
    }

    public function testGetSpecificationReturnsErrorOnException(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willThrowException(new InfrastructureException('Network error'));

        $result = $this->service->getSpecification('INVALID');

        $this->assertFalse($result->success);
        $this->assertSame('Network error', $result->error);
        $this->assertEmpty($result->specifications);
    }

    public function testGetSpecificationReturnsErrorOnInvalidJson(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn('not a json');

        $result = $this->service->getSpecification('SBER');

        $this->assertFalse($result->success);
        $this->assertStringContainsString('Failed to decode', $result->error ?? '');
        $this->assertEmpty($result->specifications);
    }

    public function testGetSpecificationReturnsErrorWhenDescriptionBlockMissing(): void
    {
        $json = json_encode([
            1 => [
                'boards' => [],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($json);

        $result = $this->service->getSpecification('SBER');

        $this->assertFalse($result->success);
        $this->assertStringContainsString('Block "description" not found', $result->error ?? '');
        $this->assertEmpty($result->specifications);
    }

    public function testGetSpecificationReturnsErrorOnNonStringDescriptionName(): void
    {
        $json = json_encode([
            1 => [
                'description' => [
                    ['value' => 'SBER'],
                ],
                'boards' => [],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($json);

        $result = $this->service->getSpecification('SBER');

        $this->assertFalse($result->success);
        $this->assertStringContainsString('non-string "name"', $result->error ?? '');
        $this->assertEmpty($result->specifications);
    }

    public function testGetSpecificationReturnsErrorWhenBoardsBlockMissing(): void
    {
        $json = json_encode([
            1 => [
                'description' => [],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($json);

        $result = $this->service->getSpecification('SBER');

        $this->assertFalse($result->success);
        $this->assertStringContainsString('Block "boards" not found', $result->error ?? '');
        $this->assertEmpty($result->specifications);
    }

    public function testGetTradeDataReturnsTradeDataDto(): void
    {
        $json = json_encode([
            1 => [
                'securities' => [
                    [
                        'BOARDID' => 'TQBR',
                        'BOARDNAME' => 'Т+: Акции и ДР',
                        'SECID' => 'SBER',
                        'SHORTNAME' => 'СберБанк',
                        'SECNAME' => 'Сбербанк России ПАО',
                        'PREVPRICE' => '267.45',
                        'PREVDATE' => '2024-01-15',
                    ],
                ],
                'marketdata' => [
                    [
                        'SECID' => 'SBER',
                        'BOARDID' => 'TQBR',
                        'OPEN' => '268.00',
                        'LOW' => '265.50',
                        'HIGH' => '270.00',
                        'LAST' => '269.00',
                        'VALTODAY' => '15000000000.75',
                        'VOLTODAY' => '5500',
                        'NUMTRADES' => '1200',
                        'TIME' => '18:39:59',
                        'SYSTIME' => '2024-01-16 18:40:01',
                    ],
                ],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($json);

        $result = $this->service->getTradeData('SBER');

        $this->assertTrue($result->success);
        $this->assertCount(1, $result->securities);
        $this->assertCount(1, $result->marketData);

        $security = $result->securities[0];
        $this->assertSame('SBER', $security->secid);
        $this->assertSame('СберБанк', $security->shortName);
        $this->assertSame('Сбербанк России ПАО', $security->secName);
        $this->assertSame('TQBR', $security->boardId);
        $this->assertSame(267.45, $security->prevPrice);

        $market = $result->marketData[0];
        $this->assertSame('SBER', $market->secid);
        $this->assertSame(268.0, $market->open);
        $this->assertSame(265.5, $market->low);
        $this->assertSame(270.0, $market->high);
        $this->assertSame(269.0, $market->last);
        $this->assertSame(15000000000, $market->valToday);
        $this->assertSame(15000000000.75, $market->valueToday);
        $this->assertSame(5500.0, $market->volumeToday);
        $this->assertSame(1200.0, $market->numTrades);
        $this->assertSame('2024-01-16 18:40:01', $market->systime);
    }

    public function testGetTradeDataUsesEngineMarketAndBoardInPath(): void
    {
        $json = json_encode(
            [1 => ['marketdata' => [['SECID' => 'RU000A10BK17', 'LAST' => '101.2']]]],
            JSON_THROW_ON_ERROR
        );
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(
                'engines/%s/markets/%s/boards/%s/securities/%s',
                ['stock', 'bonds', 'TQCB', 'RU000A10BK17'],
                self::callback(static fn (array $query): bool => $query['iss.only'] === 'securities,marketdata'
                    && str_contains($query['marketdata.columns'], 'SYSTIME')
                    && str_contains($query['securities.columns'], 'DECIMALS'))
            )
            ->willReturn($json);

        $result = $this->service->getTradeData('RU000A10BK17', 'stock', 'bonds', 'TQCB');

        $this->assertTrue($result->success);
        $this->assertSame(
            'engines/stock/markets/bonds/boards/TQCB/securities/RU000A10BK17',
            $result->request['path'] ?? null
        );
    }

    public function testGetTradeDataReportsBoardWhenBlocksAreEmpty(): void
    {
        // Неизвестный SECID: ISS отвечает 200 и пустые блоки, не 404.
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn(json_encode([1 => ['securities' => [], 'marketdata' => []]]));

        $result = $this->service->getTradeData('NOPE', 'stock', 'bonds', 'TQCB');

        $this->assertFalse($result->success);
        $this->assertStringContainsString('board TQCB (stock/bonds)', (string)$result->error);
    }

    public function testGetBoardSecuritiesRawReturnsRowsAsUncastMapsInIssOrder(): void
    {
        // Блок marketdata_yields отсутствует в ответе (present=false), dataversion есть;
        // query пуст — фильтров колонок нет.
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(self::BOARD_SECURITIES_PATH, self::BOARD_SECURITIES_SBER_URL_DATA, [])
            ->willReturn(self::BOARD_SECURITIES_PAYLOAD);

        $result = $this->service->getBoardSecuritiesRaw('SBER', 'stock', 'shares', 'TQBR');

        $this->assertTrue($result->success);
        $this->assertNull($result->error);
        $this->assertSame(
            ['path' => 'engines/stock/markets/shares/boards/TQBR/securities/SBER', 'query' => []],
            $result->request
        );
        $this->assertSame(
            ['SBER', 'SBER'],
            array_map(static fn (BoardSecuritiesRawDto $row): ?string => $row->secid, $result->securities)
        );
        $this->assertSame(
            ['TQBR', 'TQBR'],
            array_map(static fn (BoardSecuritiesRawDto $row): ?string => $row->boardid, $result->securities)
        );
        $this->assertSame(self::BOARD_SECURITIES_ROW_EXPECTED, $result->securities[0]->fields);
        $this->assertSame(
            ['BOARDID' => 'TQBR', 'SECID' => 'SBER', 'SHORTNAME' => 'СберБанк', 'PREVPRICE' => 268.1,
              'PREVDATE' => '2026-12-09'],
            $result->securities[1]->fields,
            'порядок строк — как в ответе; строка с иным набором колонок передаётся как есть'
        );
        $this->assertCount(1, $result->marketdata);
        $this->assertSame('SBER', $result->marketdata[0]->secid);
        $this->assertSame('TQBR', $result->marketdata[0]->boardid);
        $this->assertSame(self::BOARD_MARKETDATA_ROW_EXPECTED, $result->marketdata[0]->fields);
        $this->assertSame([], $result->marketdataYields);
        $this->assertFalse($result->marketdataYieldsPresent);
        $this->assertSame(
            [['seqnum' => '11720766', 'msgdate' => '2026-12-08 18:40:01']],
            self::fieldsOf($result->dataversion)
        );
        $this->assertTrue($result->dataversionPresent, 'блок dataversion есть и непуст');
    }

    public function testGetBoardSecuritiesRawReturnsSuccessWhenMandatoryBlocksAreEmpty(): void
    {
        // Неизвестный SECID: ISS отвечает HTTP 200 и пустые блоки — «бумага не найдена», а не ошибка.
        $payload = <<<'JSON'
            [{"charsetinfo":{"name":"utf-8"}},{"securities":[],"marketdata":[],"marketdata_yields":[],"dataversion":[]}]
            JSON;
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(self::BOARD_SECURITIES_PATH, self::BOARD_SECURITIES_NOPE_URL_DATA, [])
            ->willReturn($payload);

        $result = $this->service->getBoardSecuritiesRaw('NOPE', 'stock', 'shares', 'TQBR');

        $this->assertTrue($result->success);
        $this->assertNull($result->error);
        $this->assertSame([], $result->securities);
        $this->assertSame([], $result->marketdata);
        $this->assertTrue($result->marketdataYieldsPresent, 'блок marketdata_yields есть и пуст');
        $this->assertSame([], $result->marketdataYields);
        $this->assertTrue($result->dataversionPresent, 'блок dataversion есть и пуст');
        $this->assertSame([], $result->dataversion);
    }

    public function testGetBoardSecuritiesRawReturnsNonEmptyYieldsRowsAsIsWhenDataversionAbsent(): void
    {
        // Непустой marketdata_yields пакет не отбрасывает и не бросает — решение за потребителем.
        $payload = <<<'JSON'
            [{"charsetinfo":{"name":"utf-8"}},
             {"securities":[{"BOARDID":"TQCB","SECID":"RU000A10BK17","DECIMALS":2,"LOTSIZE":1000,"FACEVALUE":1000,
                            "PREVPRICE":99.95,"PREVDATE":"2026-12-08"}],
              "marketdata":[{"BOARDID":"TQCB","SECID":"RU000A10BK17","TRADINGSTATUS":"T","OPEN":99.9,
                             "LAST":100.05,"VALTODAY":2450123.5,"VOLTODAY":2450,"SYSTIME":"2026-12-08 18:40:01"}],
              "marketdata_yields":[{"SECID":"RU000A10BK17","BOARDID":"TQCB","LEGALCLOSEPRICE":99.12,
                                    "YIELD":7.35,"DURATION":520}]}]
            JSON;
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(self::BOARD_SECURITIES_PATH, self::BOARD_SECURITIES_BOND_URL_DATA, [])
            ->willReturn($payload);

        $result = $this->service->getBoardSecuritiesRaw('RU000A10BK17', 'stock', 'bonds', 'TQCB');

        $this->assertTrue($result->success);
        $this->assertNull($result->error);
        $this->assertSame(
            ['path' => 'engines/stock/markets/bonds/boards/TQCB/securities/RU000A10BK17', 'query' => []],
            $result->request
        );
        $this->assertSame(
            [['BOARDID' => 'TQCB', 'SECID' => 'RU000A10BK17', 'DECIMALS' => 2, 'LOTSIZE' => 1000, 'FACEVALUE' => 1000,
              'PREVPRICE' => 99.95, 'PREVDATE' => '2026-12-08']],
            self::fieldsOf($result->securities)
        );
        $this->assertSame(
            [['BOARDID' => 'TQCB', 'SECID' => 'RU000A10BK17', 'TRADINGSTATUS' => 'T', 'OPEN' => 99.9, 'LAST' => 100.05,
              'VALTODAY' => 2450123.5, 'VOLTODAY' => 2450, 'SYSTIME' => '2026-12-08 18:40:01']],
            self::fieldsOf($result->marketdata)
        );
        $this->assertTrue($result->marketdataYieldsPresent);
        $this->assertSame(
            [['SECID' => 'RU000A10BK17', 'BOARDID' => 'TQCB', 'LEGALCLOSEPRICE' => 99.12, 'YIELD' => 7.35,
              'DURATION' => 520]],
            self::fieldsOf($result->marketdataYields)
        );
        $this->assertSame('RU000A10BK17', $result->marketdataYields[0]->secid);
        $this->assertSame('TQCB', $result->marketdataYields[0]->boardid);
        $this->assertSame([], $result->dataversion, 'блока dataversion нет — не ошибка');
        $this->assertFalse($result->dataversionPresent, 'блока dataversion нет');
    }

    public function testGetBoardSecuritiesRawLeavesSecidAndBoardidNullWhenRowLacksThem(): void
    {
        // В первой строке ключей нет, во второй ключи есть со значением null: secid/boardid — null, не ''.
        $payload = <<<'JSON'
            [{"charsetinfo":{"name":"utf-8"}},
             {"securities":[{"PREVPRICE":267.45,"PREVDATE":"2026-12-08"},
                            {"BOARDID":null,"SECID":null,"SHORTNAME":"СберБанк","REMARKS":""}],
              "marketdata":[{"OPEN":268.0,"LAST":null,"BOARDID":""}]}]
            JSON;
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($payload);

        $result = $this->service->getBoardSecuritiesRaw('SBER', 'stock', 'shares', 'TQBR');

        $this->assertTrue($result->success);
        $this->assertSame([null, null], array_map(
            static fn (BoardSecuritiesRawDto $row): ?string => $row->secid,
            $result->securities
        ));
        $this->assertSame([null, null], array_map(
            static fn (BoardSecuritiesRawDto $row): ?string => $row->boardid,
            $result->securities
        ));
        $this->assertSame(['PREVPRICE' => 267.45, 'PREVDATE' => '2026-12-08'], $result->securities[0]->fields);
        $this->assertSame(
            ['BOARDID' => null, 'SECID' => null, 'SHORTNAME' => 'СберБанк', 'REMARKS' => ''],
            $result->securities[1]->fields
        );
        $this->assertNull($result->marketdata[0]->secid);
        $this->assertSame('', $result->marketdata[0]->boardid, 'пустая строка в ответе остаётся пустой строкой');
        $this->assertSame(['OPEN' => 268.0, 'LAST' => null, 'BOARDID' => ''], $result->marketdata[0]->fields);
    }

    /** @return iterable<string, array{null|string, string}> */
    public static function undecodableBoardSecuritiesContentProvider(): iterable
    {
        yield 'невалидный JSON' => ['not a json', 'Failed to decode MOEX ISS board securities response'];
        yield 'не массив' => ['42', 'MOEX ISS board securities response is not an array'];
        yield 'пустое тело (null)' => [null, 'Failed to decode MOEX ISS board securities response'];
        yield 'пустое тело (строка)' => ['', 'Failed to decode MOEX ISS board securities response'];
    }

    /** @dataProvider undecodableBoardSecuritiesContentProvider */
    public function testGetBoardSecuritiesRawReturnsErrorOnUndecodableContent(
        ?string $content,
        string $expectedError
    ): void {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($content);

        $result = $this->service->getBoardSecuritiesRaw('SBER', 'stock', 'shares', 'TQBR');

        $this->assertFailedWithEmptyLists($result);
        $this->assertStringStartsWith($expectedError . self::BOARD_SECURITIES_SBER_CONTEXT, (string)$result->error);
    }

    /** @return iterable<string, array{string, string}> */
    public static function missingMandatoryBlockProvider(): iterable
    {
        yield 'блок securities отсутствует' => [
            '[{"charsetinfo":{"name":"utf-8"}},{"marketdata":[]}]',
            'Block "securities" not found',
        ];
        yield 'блок marketdata отсутствует' => [
            '[{"charsetinfo":{"name":"utf-8"}},{"securities":[]}]',
            'Block "marketdata" not found',
        ];
    }

    /** @dataProvider missingMandatoryBlockProvider */
    public function testGetBoardSecuritiesRawReturnsErrorWhenMandatoryBlockMissing(
        string $payload,
        string $expectedError
    ): void {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($payload);

        $result = $this->service->getBoardSecuritiesRaw('SBER', 'stock', 'shares', 'TQBR');

        $this->assertFailedWithEmptyLists($result);
        $this->assertSame(
            $expectedError . ' in MOEX ISS board securities response' . self::BOARD_SECURITIES_SBER_CONTEXT,
            $result->error
        );
    }

    /** @return iterable<string, array{string}> */
    public static function brokenBlockProvider(): iterable
    {
        yield 'блок securities не список' => ['securities'];
        yield 'блок marketdata не список' => ['marketdata'];
        yield 'блок marketdata_yields не список' => ['marketdata_yields'];
        yield 'блок dataversion не список' => ['dataversion'];
    }

    /** @dataProvider brokenBlockProvider */
    public function testGetBoardSecuritiesRawReturnsErrorWhenBlockIsNotAListOfRows(string $block): void
    {
        // Битый блок любого из четырёх — ошибка ответа, а не «блока нет»: отсутствие допустимо только целиком.
        $blocks = ['securities' => [], 'marketdata' => [], 'marketdata_yields' => [], 'dataversion' => []];
        $blocks[$block] = 'not-a-list';
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn(json_encode([['charsetinfo' => ['name' => 'utf-8']], $blocks], JSON_THROW_ON_ERROR));

        $result = $this->service->getBoardSecuritiesRaw('SBER', 'stock', 'shares', 'TQBR');

        $this->assertFailedWithEmptyLists($result);
        $this->assertSame(
            sprintf('Block "%s" is not a list of rows in MOEX ISS board securities response', $block)
            . self::BOARD_SECURITIES_SBER_CONTEXT,
            $result->error
        );
    }

    public function testGetBoardSecuritiesRawReturnsErrorOnTransportException(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(self::BOARD_SECURITIES_PATH, self::BOARD_SECURITIES_SBER_URL_DATA, [])
            ->willThrowException(new InfrastructureException('Network error'));

        $result = $this->service->getBoardSecuritiesRaw('SBER', 'stock', 'shares', 'TQBR');

        $this->assertFailedWithEmptyLists($result);
        $this->assertSame('Network error', $result->error);
    }

    private function assertFailedWithEmptyLists(BoardSecuritiesRawResult $result): void
    {
        $this->assertFalse($result->success);
        $this->assertNotNull($result->error);
        $this->assertSame(
            ['path' => 'engines/stock/markets/shares/boards/TQBR/securities/SBER', 'query' => []],
            $result->request
        );
        $this->assertSame([], $result->securities);
        $this->assertSame([], $result->marketdata);
        $this->assertSame([], $result->marketdataYields);
        $this->assertFalse($result->marketdataYieldsPresent);
        $this->assertSame([], $result->dataversion);
    }

    /**
     * @param list<BoardSecuritiesRawDto> $rows
     * @return list<array<string, null|scalar>>
     */
    private static function fieldsOf(array $rows): array
    {
        return array_map(static fn (BoardSecuritiesRawDto $row): array => $row->fields, $rows);
    }

    public function testGetAggregatesOmitsDateForToday(): void
    {
        // aggregates с date=сегодня отвечает пустым блоком (проверено 2026-12-03).
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with('securities/%s/aggregates', ['SBER'], ['iss.only' => 'aggregates'])
            ->willReturn(json_encode([1 => ['aggregates' => []]]));

        $result = $this->service->getAggregates('SBER', IssDate::today());

        $this->assertTrue($result->success);
    }

    public function testSearchRankedPutsExactTickerFirstAndAppliesFilters(): void
    {
        // Живой ответ ISS на q=GAZP (2026-12-03): до 100 строк без сортировки по релевантности.
        $rows = static fn (): string => json_encode([1 => ['securities' => [
            [
                'secid' => 'FIXGAZP',
                'shortname' => 'Фиксинг МосБиржи GAZP',
                'name' => 'Фиксинг МосБиржи обыкновенных акций ПАО Газпром',
                'isin' => null,
                'type' => 'stock_index_pf',
                'group' => 'stock_index',
                'is_traded' => 1,
                'primary_boardid' => 'INPF',
                'emitent_title' => null,
            ],
            [
                'secid' => 'GAZPP',
                'shortname' => 'Газпром-п',
                'name' => 'Газпром ПАО ао прив.',
                'isin' => 'RU0007661625',
                'type' => 'preferred_share',
                'group' => 'stock_shares',
                'is_traded' => 0,
                'primary_boardid' => 'TQBR',
                'emitent_title' => 'ПАО Газпром',
            ],
            [
                'secid' => 'GAZP',
                'shortname' => 'Газпром',
                'name' => 'Газпром ПАО ао',
                'isin' => 'RU0007661625',
                'type' => 'common_share',
                'group' => 'stock_shares',
                'is_traded' => 1,
                'primary_boardid' => 'TQBR',
                'emitent_title' => 'ПАО Газпром',
            ],
            [
                'secid' => 'SBER',
                'shortname' => 'Сбербанк',
                'name' => 'Сбербанк России ПАО ао',
                'isin' => 'RU0009029540',
                'type' => 'common_share',
                'group' => 'stock_shares',
                'is_traded' => 1,
                'primary_boardid' => 'TQBR',
                'emitent_title' => 'ПАО Сбербанк',
            ],
        ]]], JSON_THROW_ON_ERROR);

        $this->moexComponent
            ->expects($this->exactly(5))
            ->method('getContent')
            ->with('securities', [], self::callback(static fn (array $q): bool => $q['iss.only'] === 'securities'))
            ->willReturnCallback($rows);

        $ranked = $this->service->searchRanked('GAZP');
        $this->assertTrue($ranked->success);
        $this->assertSame(4, $ranked->fetched);
        $this->assertSame(3, $ranked->matched, 'SBER отброшена: ни SECID, ни имя не содержат запрос');
        $this->assertSame(
            ['GAZP', 'GAZPP', 'FIXGAZP'],
            array_map(static fn ($s) => $s->secid, $ranked->securities),
            'ранг 1, ранг 2, ранг 3'
        );
        $this->assertSame(1, $ranked->securities[0]->rank);
        $this->assertSame('secid', $ranked->securities[0]->match);
        $this->assertSame('ПАО Газпром', $ranked->securities[0]->emitentTitle);
        $this->assertSame('TQBR', $ranked->securities[0]->primaryBoardId);
        $this->assertSame(1, $ranked->securities[0]->isTraded);
        $this->assertSame('secid-prefix', $ranked->securities[1]->match);
        $this->assertSame('name', $ranked->securities[2]->match, 'FIXGAZP найден по короткому имени');

        // Имя: все три строки ранга 3; раньше торгуемые, внутри — акция раньше индекса.
        $byName = $this->service->searchRanked('Газпром');
        $this->assertSame(['GAZP', 'FIXGAZP', 'GAZPP'], array_map(static fn ($s) => $s->secid, $byName->securities));
        $this->assertSame(3, $byName->securities[0]->rank);

        $traded = $this->service->searchRanked('GAZP', null, true);
        $this->assertSame(
            ['GAZP', 'FIXGAZP'],
            array_map(static fn ($s) => $s->secid, $traded->securities),
            'неторгуемая GAZPP отсеяна'
        );

        $preferred = $this->service->searchRanked('GAZP', 'preferred_share');
        $this->assertSame(['GAZPP'], array_map(static fn ($s) => $s->secid, $preferred->securities));

        $bonds = $this->service->searchRanked('GAZP', 'corporate_bond');
        $this->assertSame([], $bonds->securities);
    }

    public function testSearchKeepsIssOrderAndReportsFetched(): void
    {
        $json = json_encode([1 => ['securities' => [
            [
                'secid' => 'FIXGAZP',
                'shortname' => 'FIX',
                'name' => 'Фиксинг GAZP',
                'isin' => null,
                'type' => 'stock_index_pf',
                'group' => 'stock_index',
                'is_traded' => 1,
            ],
            [
                'secid' => 'GAZP',
                'shortname' => 'Газпром',
                'name' => 'Газпром',
                'isin' => 'RU0007661625',
                'type' => 'common_share',
                'group' => 'stock_shares',
                'is_traded' => 1,
            ],
        ]]]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($json);

        $result = $this->service->search('GAZP');

        $this->assertSame(['FIXGAZP', 'GAZP'], array_map(static fn ($s) => $s->secid, $result->securities));
        $this->assertNull($result->securities[0]->rank);
        $this->assertSame(2, $result->matched);
    }

    public function testGetIndicesWithoutOnlyActualMarksActiveByTill(): void
    {
        // Живой ответ ISS на securities/LSRG/indices без only_actual (2026-12-06).
        $json = json_encode([1 => ['indices' => [
            [
                'SECID' => 'EPSI',
                'SHORTNAME' => 'Субиндекс акций',
                'FROM' => '2020-03-20',
                'TILL' => '2021-12-16',
                'CURRENTVALUE' => 1268.42,
                'LASTCHANGEPRC' => -1.6,
                'LASTCHANGE' => -20.56,
            ],
            [
                'SECID' => 'MOEXBMI',
                'SHORTNAME' => 'Индекс широкого рынка',
                'FROM' => '2011-12-30',
                'TILL' => '2026-12-04',
                'CURRENTVALUE' => 1634.22,
                'LASTCHANGEPRC' => 0.15,
                'LASTCHANGE' => 2.51,
            ],
            [
                'SECID' => 'IMOEX',
                'SHORTNAME' => 'Индекс МосБиржи',
                'FROM' => '2012-12-18',
                'TILL' => '2021-12-16',
                'CURRENTVALUE' => 2275.51,
                'LASTCHANGEPRC' => 0.16,
                'LASTCHANGE' => 3.65,
            ],
        ]]]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with('securities/%s/indices', ['LSRG'], [])
            ->willReturn($json);

        $result = $this->service->getIndices('LSRG', false);

        $this->assertTrue($result->success);
        $this->assertSame('2026-12-04', $result->asOf);
        $this->assertSame(
            ['MOEXBMI', 'EPSI', 'IMOEX'],
            array_map(static fn ($i) => $i->secid, $result->indices),
            'действующие первыми'
        );
        $this->assertTrue($result->indices[0]->isActive);
        $this->assertFalse($result->indices[2]->isActive, 'LSRG исключён из IMOEX: TILL в прошлом');
    }

    public function testGetAggregatesReturnsAggregateDto(): void
    {
        $json = json_encode([
            1 => [
                'aggregates' => [
                    [
                        'market_name' => 'shares',
                        'market_title' => 'Акции',
                        'tradedate' => '2024-01-15',
                        'secid' => 'SBER',
                        'value' => '15000000000.50',
                        'volume' => '55000000',
                        'numtrades' => '120000',
                        'updated_at' => '2024-01-15 18:40:00',
                    ],
                ],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($json);

        $result = $this->service->getAggregates('SBER');

        $this->assertTrue($result->success);
        $this->assertCount(1, $result->aggregates);

        $aggregate = $result->aggregates[0];
        $this->assertSame('shares', $aggregate->marketName);
        $this->assertSame('Акции', $aggregate->marketTitle);
        $this->assertSame('2024-01-15', $aggregate->tradeDate);
        $this->assertSame('SBER', $aggregate->secid);
        $this->assertSame(15000000000.50, $aggregate->value);
        $this->assertSame(55000000, $aggregate->volume);
        $this->assertSame(120000, $aggregate->numTrades);
    }

    public function testGetAggregatesReturnsErrorOnInvalidDate(): void
    {
        $result = $this->service->getAggregates('SBER', 'invalid-date');

        $this->assertFalse($result->success);
        $this->assertSame('Invalid date format. Use YYYY-MM-DD.', $result->error);
    }

    public function testGetIndicesReturnsIndexDto(): void
    {
        $json = json_encode([
            1 => [
                'indices' => [
                    [
                        'SECID' => 'MOEXBC',
                        'SHORTNAME' => 'МосБиржа БрокКлир',
                        'FROM' => '2020-01-01',
                        'TILL' => null,
                        'CURRENTVALUE' => '4500.50',
                        'LASTCHANGEPRC' => '0.5',
                        'LASTCHANGE' => '22.50',
                    ],
                ],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($json);

        $result = $this->service->getIndices('SBER');

        $this->assertTrue($result->success);
        $this->assertCount(1, $result->indices);

        $index = $result->indices[0];
        $this->assertSame('MOEXBC', $index->secid);
        $this->assertSame('МосБиржа БрокКлир', $index->shortName);
        $this->assertSame('2020-01-01', $index->from);
        $this->assertNull($index->till);
        $this->assertSame(4500.50, $index->currentValue);
        $this->assertSame(0.5, $index->lastChangePrc);
        $this->assertSame(22.50, $index->lastChange);
    }
}
