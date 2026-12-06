<?php

declare(strict_types=1);

namespace Moex\Core\Tests\Service\Index;

use InvalidArgumentException;
use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Exception\InfrastructureException;
use Moex\Core\Service\Index\IndexHistoryService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Форма payload повторяет живой ответ ISS на history/engines/stock/markets/index/boards/SNDX/securities/IMOEX
 * (dates и страница истории) с iss.meta=off&iss.json=extended (проверено 2026-12-06 17:33 +07:00):
 * второй элемент массива содержит блоки dates / history / history.cursor как списки ассоциативных строк.
 */
final class IndexHistoryServiceTest extends TestCase
{
    private const DATES_PATH = 'history/engines/%s/markets/%s/boards/%s/securities/%s/dates';
    private const HISTORY_PATH = 'history/engines/%s/markets/%s/boards/%s/securities/%s';
    private const IMOEX_URL_DATA = ['stock', 'index', 'SNDX', 'IMOEX'];
    private const CONTEXT = ' (security: IMOEX, board: SNDX)';

    private const DATES_PAYLOAD = <<<'JSON'
        [{"charsetinfo":{"name":"utf-8"}},{"dates":[{"from":"1997-09-22","till":"2026-12-04"}]}]
        JSON;

    private const NO_HISTORY_DATES_PAYLOAD = <<<'JSON'
        [{"charsetinfo":{"name":"utf-8"}},{"dates":[{"from":null,"till":null}]}]
        JSON;

    private const HISTORY_PAYLOAD = <<<'JSON'
        [{"charsetinfo":{"name":"utf-8"}},
         {"history":[
           {"BOARDID":"SNDX","SECID":"IMOEX","TRADEDATE":"2026-12-01","SHORTNAME":"Индекс МосБиржи",
            "NAME":"Индекс МосБиржи","CLOSE":2297.2,"OPEN":2342.3,"HIGH":2350.25,"LOW":2291.42,
            "VALUE":67405806238.11,"DURATION":0,"YIELD":0,"DECIMALS":2,
            "CAPITALIZATION":5716119213771.997,"CURRENCYID":"RUB","DIVISOR":2488299883.6111,
            "TRADINGSESSION":"3","VOLUME":null,"TRADE_SESSION_DATE":"2026-12-01","RECALC_DATE":null}],
          "history.cursor":[{"INDEX":0,"TOTAL":4,"PAGESIZE":100}]}]
        JSON;

    private const EMPTY_PAGE_PAYLOAD = <<<'JSON'
        [{"charsetinfo":{"name":"utf-8"}},{"history":[],"history.cursor":[{"INDEX":10,"TOTAL":4,"PAGESIZE":100}]}]
        JSON;

    private const HISTORY_ROW_EXPECTED = [
        'BOARDID' => 'SNDX',
        'SECID' => 'IMOEX',
        'TRADEDATE' => '2026-12-01',
        'SHORTNAME' => 'Индекс МосБиржи',
        'NAME' => 'Индекс МосБиржи',
        'CLOSE' => 2297.2,
        'OPEN' => 2342.3,
        'HIGH' => 2350.25,
        'LOW' => 2291.42,
        'VALUE' => 67405806238.11,
        'DURATION' => 0,
        'YIELD' => 0,
        'DECIMALS' => 2,
        'CAPITALIZATION' => 5716119213771.997,
        'CURRENCYID' => 'RUB',
        'DIVISOR' => 2488299883.6111,
        'TRADINGSESSION' => '3',
        'VOLUME' => null,
        'TRADE_SESSION_DATE' => '2026-12-01',
        'RECALC_DATE' => null,
    ];

    private MoexIssComponentInterface&MockObject $moexComponent;
    private IndexHistoryService $service;

    protected function setUp(): void
    {
        $this->moexComponent = $this->createMock(MoexIssComponentInterface::class);
        $this->service = new IndexHistoryService($this->moexComponent);
    }

    public function testGetIndexHistoryDatesReturnsRawBlocksWithoutCasts(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(self::DATES_PATH, ['stock', 'index', 'SNDX', 'IMOEX'], [])
            ->willReturn(self::DATES_PAYLOAD);

        $result = $this->service->getIndexHistoryDates('IMOEX', 'SNDX');

        $this->assertSame([['from' => '1997-09-22', 'till' => '2026-12-04']], $result->dates);
        $this->assertSame([
            'path' => 'history/engines/stock/markets/index/boards/SNDX/securities/IMOEX/dates',
            'query' => [],
        ], $result->request);
    }

    public function testGetIndexHistoryDatesReturnsNullRangeWhenNoHistory(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn(self::NO_HISTORY_DATES_PAYLOAD);

        $result = $this->service->getIndexHistoryDates('IMOEX', 'SNDX');

        $this->assertSame([['from' => null, 'till' => null]], $result->dates);
    }

    public function testGetIndexHistoryPageReturnsRawRowsAndCursorWithoutCasts(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(
                self::HISTORY_PATH,
                self::IMOEX_URL_DATA,
                ['from' => '2026-12-01', 'start' => 0]
            )
            ->willReturn(self::HISTORY_PAYLOAD);

        $result = $this->service->getIndexHistoryPage('IMOEX', 'SNDX', '2026-12-01', 0);

        $this->assertCount(1, $result->history);
        $this->assertCount(20, $result->history[0]);
        $this->assertSame(self::HISTORY_ROW_EXPECTED, $result->history[0]);
        $this->assertSame([['INDEX' => 0, 'TOTAL' => 4, 'PAGESIZE' => 100]], $result->cursor);
        $this->assertSame([
            'path' => 'history/engines/stock/markets/index/boards/SNDX/securities/IMOEX',
            'query' => ['from' => '2026-12-01', 'start' => 0],
        ], $result->request);
    }

    public function testGetIndexHistoryPageReturnsEmptyHistoryWhenStartBeyondTotal(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(self::HISTORY_PATH, self::IMOEX_URL_DATA, ['start' => 10])
            ->willReturn(self::EMPTY_PAGE_PAYLOAD);

        $result = $this->service->getIndexHistoryPage('IMOEX', 'SNDX', null, 10);

        $this->assertSame([], $result->history);
        $this->assertSame([['INDEX' => 10, 'TOTAL' => 4, 'PAGESIZE' => 100]], $result->cursor);
    }

    public function testGetIndexHistoryPageOmitsFromWhenNull(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(self::HISTORY_PATH, self::IMOEX_URL_DATA, ['start' => 0])
            ->willReturn(self::HISTORY_PAYLOAD);

        $result = $this->service->getIndexHistoryPage('IMOEX', 'SNDX');

        $this->assertSame(['start' => 0], $result->request['query']);
    }

    public function testGetIndexHistoryPageSubstitutesEngineAndMarketIntoPath(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(
                self::HISTORY_PATH,
                ['currency', 'index', 'SNDX', 'IMOEX'],
                ['start' => 0]
            )
            ->willReturn(self::HISTORY_PAYLOAD);

        $result = $this->service->getIndexHistoryPage('IMOEX', 'SNDX', null, 0, 'currency', 'index');

        $this->assertSame(
            'history/engines/currency/markets/index/boards/SNDX/securities/IMOEX',
            $result->request['path']
        );
    }

    public function testGetIndexHistoryPageThrowsBeforeRequestWhenStartNegative(): void
    {
        $this->moexComponent
            ->expects($this->never())
            ->method('getContent');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Index history page start must be non-negative, -1 given');

        $this->service->getIndexHistoryPage('IMOEX', 'SNDX', null, -1);
    }

    public function testGetIndexHistoryPageThrowsWhenHistoryCursorBlockIsNotAListOfRows(): void
    {
        $payload = <<<'JSON'
            [{"charsetinfo":{"name":"utf-8"}},{"history":[],"history.cursor":"not-a-list"}]
            JSON;
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($payload);

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage(
            'Block "history.cursor" is not a list of rows in MOEX ISS index history page response' . self::CONTEXT
        );

        $this->service->getIndexHistoryPage('IMOEX', 'SNDX');
    }

    /**
     * Сервис не сортирует и не переставляет строки: порядок страниц ISS сохраняется как есть
     * (живой ISS отдаёт по возрастанию даты — проверено 2026-12-06 17:33 +07:00; строки в payload
     * намеренно в обратном порядке, чтобы тест отличал «не сортирует» от «сортирует»).
     */
    public function testGetIndexHistoryPageKeepsRowsInReturnedOrder(): void
    {
        $payload = <<<'JSON'
            [{"charsetinfo":{"name":"utf-8"}},{"history":[
              {"BOARDID":"SNDX","SECID":"IMOEX","TRADEDATE":"1997-09-23","CLOSE":101.5},
              {"BOARDID":"SNDX","SECID":"IMOEX","TRADEDATE":"1997-09-22","CLOSE":100.5}],
              "history.cursor":[{"INDEX":0,"TOTAL":7311,"PAGESIZE":100}]}]
            JSON;
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($payload);

        $result = $this->service->getIndexHistoryPage('IMOEX', 'SNDX');

        $this->assertSame(['1997-09-23', '1997-09-22'], array_column($result->history, 'TRADEDATE'));
        $this->assertSame([101.5, 100.5], array_column($result->history, 'CLOSE'));
        $this->assertSame([['INDEX' => 0, 'TOTAL' => 7311, 'PAGESIZE' => 100]], $result->cursor);
    }

    public function testGetIndexHistoryPageThrowsWhenHistoryBlockMissing(): void
    {
        $payload = <<<'JSON'
            [{"charsetinfo":{"name":"utf-8"}},{"history.cursor":[{"INDEX":0,"TOTAL":0,"PAGESIZE":100}]}]
            JSON;
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($payload);

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage(
            'Block "history" not found in MOEX ISS index history page response' . self::CONTEXT
        );

        $this->service->getIndexHistoryPage('IMOEX', 'SNDX');
    }

    public function testGetIndexHistoryPageThrowsWhenHistoryCursorBlockMissing(): void
    {
        $payload = <<<'JSON'
            [{"charsetinfo":{"name":"utf-8"}},{"history":[]}]
            JSON;
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($payload);

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage(
            'Block "history.cursor" not found in MOEX ISS index history page response' . self::CONTEXT
        );

        $this->service->getIndexHistoryPage('IMOEX', 'SNDX');
    }

    public function testGetIndexHistoryPageThrowsWhenHistoryBlockIsNotAListOfRows(): void
    {
        $payload = <<<'JSON'
            [{"charsetinfo":{"name":"utf-8"}},
             {"history":"not-a-list","history.cursor":[{"INDEX":0,"TOTAL":0,"PAGESIZE":100}]}]
            JSON;
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($payload);

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage(
            'Block "history" is not a list of rows in MOEX ISS index history page response' . self::CONTEXT
        );

        $this->service->getIndexHistoryPage('IMOEX', 'SNDX');
    }

    public function testGetIndexHistoryDatesThrowsWhenDatesBlockMissing(): void
    {
        $payload = <<<'JSON'
            [{"charsetinfo":{"name":"utf-8"}},{"history":[]}]
            JSON;
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($payload);

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage(
            'Block "dates" not found in MOEX ISS index history dates response' . self::CONTEXT
        );

        $this->service->getIndexHistoryDates('IMOEX', 'SNDX');
    }

    public function testGetIndexHistoryPageThrowsWhenResponseIsNotAnArray(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn('42');

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage('MOEX ISS index history page response is not an array' . self::CONTEXT);

        $this->service->getIndexHistoryPage('IMOEX', 'SNDX');
    }

    public function testGetIndexHistoryPageThrowsOnInvalidJson(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn('{not-json');

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage(
            'Failed to decode MOEX ISS index history page response' . self::CONTEXT . ': Syntax error'
        );

        $this->service->getIndexHistoryPage('IMOEX', 'SNDX');
    }

    public function testGetIndexHistoryDatesThrowsWhenDatesBlockIsNotAListOfRows(): void
    {
        $payload = <<<'JSON'
            [{"charsetinfo":{"name":"utf-8"}},{"dates":"not-a-list"}]
            JSON;
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($payload);

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage(
            'Block "dates" is not a list of rows in MOEX ISS index history dates response' . self::CONTEXT
        );

        $this->service->getIndexHistoryDates('IMOEX', 'SNDX');
    }

    public function testGetIndexHistoryDatesThrowsWhenResponseIsNotAnArray(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn('42');

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage('MOEX ISS index history dates response is not an array' . self::CONTEXT);

        $this->service->getIndexHistoryDates('IMOEX', 'SNDX');
    }

    public function testGetIndexHistoryDatesThrowsOnInvalidJson(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn('{not-json');

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage(
            'Failed to decode MOEX ISS index history dates response' . self::CONTEXT . ': Syntax error'
        );

        $this->service->getIndexHistoryDates('IMOEX', 'SNDX');
    }

    public function testGetIndexHistoryDatesSubstitutesEngineAndMarketIntoPath(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(self::DATES_PATH, ['currency', 'index', 'SNDX', 'IMOEX'], [])
            ->willReturn(self::NO_HISTORY_DATES_PAYLOAD);

        $result = $this->service->getIndexHistoryDates('IMOEX', 'SNDX', 'currency', 'index');

        $this->assertSame([['from' => null, 'till' => null]], $result->dates);
        $this->assertSame(
            'history/engines/currency/markets/index/boards/SNDX/securities/IMOEX/dates',
            $result->request['path']
        );
    }

    /** @return iterable<string, array{null|string}> */
    public static function emptyComponentContentProvider(): iterable
    {
        yield 'null' => [null];
        yield 'empty string' => [''];
    }

    /** @dataProvider emptyComponentContentProvider */
    public function testGetIndexHistoryPageThrowsOnEmptyComponentContent(?string $content): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($content);

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage(
            'Failed to decode MOEX ISS index history page response' . self::CONTEXT . ': Syntax error'
        );

        $this->service->getIndexHistoryPage('IMOEX', 'SNDX');
    }

    /** @dataProvider emptyComponentContentProvider */
    public function testGetIndexHistoryDatesThrowsOnEmptyComponentContent(?string $content): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($content);

        $this->expectException(InfrastructureException::class);
        $this->expectExceptionMessage(
            'Failed to decode MOEX ISS index history dates response' . self::CONTEXT . ': Syntax error'
        );

        $this->service->getIndexHistoryDates('IMOEX', 'SNDX');
    }

    public function testGetIndexHistoryPageRethrowsComponentExceptionAsIs(): void
    {
        $exception = new InfrastructureException('Failed to get data from MOEX ISS');
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willThrowException($exception);

        try {
            $this->service->getIndexHistoryPage('IMOEX', 'SNDX');
            $this->fail('InfrastructureException was not thrown');
        } catch (InfrastructureException $caught) {
            $this->assertSame($exception, $caught);
        }
    }
}
