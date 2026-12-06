<?php

declare(strict_types=1);

namespace Moex\Core\Tests\Service\Candle;

use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Exception\InfrastructureException;
use Moex\Core\Service\Candle\CandleService;
use DateTimeImmutable;
use Moex\Core\Service\Candle\Dto\CandleDto;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Форма payload повторяет живой ответ ISS на
 * engines/stock/markets/shares/boards/TQBR/securities/{ticker}/candles.json
 * с iss.meta=off&iss.json=extended (компонент добавляет оба параметра сам):
 * второй элемент массива содержит блок candles как список ассоциативных строк.
 * Без iss.json=extended живой ISS отдаёт блок как {"columns": [...], "data": [[...], ...]}.
 */
final class CandleServiceTest extends TestCase
{
    private MoexIssComponentInterface&MockObject $moexComponent;
    private CandleService $service;

    protected function setUp(): void
    {
        $this->moexComponent = $this->createMock(MoexIssComponentInterface::class);
        $this->service = new CandleService($this->moexComponent);
    }

    public function testGetCandlesParsesExtendedRowsSortedByBegin(): void
    {
        $json = json_encode([
            0 => [
                'charsetinfo' => ['name' => 'utf-8'],
            ],
            1 => [
                'candles' => [
                    [
                        'open' => 305.6,
                        'close' => 303.77,
                        'high' => 305.92,
                        'low' => 301.46,
                        'value' => 6048433753.400007,
                        'volume' => 19883739,
                        'begin' => '2025-12-02 00:00:00',
                        'end' => '2025-12-02 23:59:57',
                    ],
                    [
                        'open' => 305.48,
                        'close' => 305.2,
                        'high' => 306.48,
                        'low' => 303.01,
                        'value' => 6342232904.2599945,
                        'volume' => 20791122,
                        'begin' => '2025-12-01 00:00:00',
                        'end' => '2025-12-01 23:59:58',
                    ],
                ],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(
                'engines/%s/markets/%s/boards/%s/securities/%s/candles',
                ['stock', 'shares', 'TQBR', 'SBER'],
                ['iss.only' => 'candles', 'interval' => '24', 'from' => '2025-12-01', 'till' => '2025-12-05']
            )
            ->willReturn($json);

        $result = $this->service->getCandles('SBER', '2025-12-01', '2025-12-05', '24');

        $this->assertTrue($result->success);
        $this->assertNull($result->error);
        $this->assertCount(2, $result->candles);

        $first = $result->candles[0];
        $this->assertInstanceOf(CandleDto::class, $first);
        $this->assertSame(305.48, $first->open);
        $this->assertSame(305.2, $first->close);
        $this->assertSame(306.48, $first->high);
        $this->assertSame(303.01, $first->low);
        $this->assertSame(20791122, $first->volume);
        $this->assertSame('2025-12-01 00:00:00', $first->begin->format('Y-m-d H:i:s'));
        $this->assertSame('2025-12-01 23:59:58', $first->end->format('Y-m-d H:i:s'));
        $this->assertSame('2025-12-02 00:00:00', $result->candles[1]->begin->format('Y-m-d H:i:s'));
    }

    public function testGetCandlesParsesClassicColumnsDataBlock(): void
    {
        $json = json_encode([
            0 => [
                'charsetinfo' => ['name' => 'utf-8'],
            ],
            1 => [
                'candles' => [
                    'columns' => ['open', 'close', 'high', 'low', 'value', 'volume', 'begin', 'end'],
                    'data' => [
                        [
                            305.48, 305.2, 306.48, 303.01, 6342232904.2599945,
                            20791122, '2025-12-01 00:00:00', '2025-12-01 23:59:58',
                        ],
                    ],
                ],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($json);

        $result = $this->service->getCandles('SBER');

        $this->assertTrue($result->success);
        $this->assertCount(1, $result->candles);
        $this->assertSame(305.48, $result->candles[0]->open);
        $this->assertSame(20791122, $result->candles[0]->volume);
        $this->assertSame('2025-12-01 00:00:00', $result->candles[0]->begin->format('Y-m-d H:i:s'));
    }

    public function testGetCandlesReturnsEmptyListForEmptyBlock(): void
    {
        $json = json_encode([
            0 => [
                'charsetinfo' => ['name' => 'utf-8'],
            ],
            1 => [
                'candles' => [],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($json);

        $result = $this->service->getCandles('SBER');

        $this->assertTrue($result->success);
        $this->assertSame([], $result->candles);
    }

    public function testGetCandlesFailsWhenCandlesBlockMissing(): void
    {
        $json = json_encode([
            0 => [
                'charsetinfo' => ['name' => 'utf-8'],
            ],
            1 => [
                'securities' => [],
            ],
        ]);

        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn($json);

        $result = $this->service->getCandles('SBER');

        $this->assertFalse($result->success);
        $this->assertSame([], $result->candles);
        $this->assertStringContainsString('Block "candles" not found', (string)$result->error);
    }

    public function testGetCandlesFailsOnInvalidJson(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn('{not-json');

        $result = $this->service->getCandles('SBER');

        $this->assertFalse($result->success);
        $this->assertStringContainsString('Failed to decode', (string)$result->error);
    }

    public function testGetCandlesFailsWhenComponentThrows(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willThrowException(new InfrastructureException('Failed to get data from MOEX ISS'));

        $result = $this->service->getCandles('SBER');

        $this->assertFalse($result->success);
        $this->assertSame('Failed to get data from MOEX ISS', $result->error);
    }
    public function testGetCandlesPaginatesUntilShortPage(): void
    {
        // Страница 1 — полная (500 строк), страница 2 — короткая: истории больше нет.
        $rows = static function (string $from, int $count): string {
            $date = new DateTimeImmutable($from);
            $candles = [];
            for ($i = 0; $i < $count; $i++) {
                $day = $date->modify(sprintf('+%d days', $i));
                $candles[] = [
                    'open' => 300.0,
                    'close' => 301.0,
                    'high' => 302.0,
                    'low' => 299.0,
                    'value' => 1000.5,
                    'volume' => 10,
                    'begin' => $day->format('Y-m-d 00:00:00'),
                    'end' => $day->format('Y-m-d 23:59:59'),
                ];
            }

            return json_encode([1 => ['candles' => $candles]], JSON_THROW_ON_ERROR);
        };

        $this->moexComponent
            ->expects($this->exactly(2))
            ->method('getContent')
            ->with(
                'engines/%s/markets/%s/boards/%s/securities/%s/candles',
                ['stock', 'shares', 'TQBR', 'SBER'],
                self::callback(static fn (array $q): bool => $q['till'] === '2026-06-01')
            )
            ->willReturnCallback(static function (string $path, array $urlData, array $query) use ($rows): string {
                // Курсор второй страницы — последняя свеча первой страницы плюс интервал.
                $first = $query['from'] === '2025-01-01';

                return $rows($query['from'], $first ? 500 : 2);
            });

        $result = $this->service->getCandles('SBER', '2025-01-01', '2026-06-01', '24', 'stock', 'shares', 'TQBR', 4);

        $this->assertTrue($result->success);
        $this->assertSame(502, count($result->candles));
        $this->assertSame(2, $result->pages);
        $this->assertFalse($result->truncated);
        $this->assertCount(2, $result->requests);
        $this->assertSame('2025-01-01', $result->requests[0]['query']['from']);
        // Курсор второй страницы: последняя свеча первой (2026-05-15) плюс интервал.
        $this->assertSame('2026-05-16 00:00:00', $result->requests[1]['query']['from']);
        $this->assertSame('2026-05-17 00:00:00', $result->candles[501]->begin->format('Y-m-d H:i:s'));
        $this->assertSame('2025-01-01 00:00:00', $result->candles[0]->begin->format('Y-m-d H:i:s'));
    }

    public function testGetCandlesStopsAtMaxPagesAndMarksTruncated(): void
    {
        $rows = static function (string $from): string {
            $date = new DateTimeImmutable($from);
            $candles = [];
            for ($i = 0; $i < 500; $i++) {
                $candles[] = [
                    'open' => 1, 'close' => 1, 'high' => 1, 'low' => 1, 'value' => 1.0, 'volume' => 1,
                    'begin' => $date->modify(sprintf('+%d days', $i))->format('Y-m-d 00:00:00'),
                    'end' => $date->modify(sprintf('+%d days', $i))->format('Y-m-d 23:59:59'),
                ];
            }

            return json_encode([1 => ['candles' => $candles]], JSON_THROW_ON_ERROR);
        };

        $this->moexComponent
            ->expects($this->exactly(2))
            ->method('getContent')
            ->willReturnCallback(static fn (string $path, array $urlData, array $query): string
                => $rows($query['from']));

        $result = $this->service->getCandles('SBER', '2025-01-01', '2030-01-01', '24', maxPages: 2);

        $this->assertTrue($result->success);
        $this->assertSame(1000, count($result->candles));
        $this->assertSame(2, $result->pages);
        $this->assertTrue($result->truncated, 'обе страницы полные — история оборвана по maxPages');
    }

    public function testGetCandlesSinglePageKeepsOldContract(): void
    {
        // Без maxPages один запрос и прежние поля результата.
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with(
                'engines/%s/markets/%s/boards/%s/securities/%s/candles',
                ['stock', 'shares', 'TQBR', 'SBER'],
                ['iss.only' => 'candles', 'interval' => '24']
            )
            ->willReturn(json_encode([1 => ['candles' => []]]));

        $result = $this->service->getCandles('SBER', null, null, '24');

        $this->assertTrue($result->success);
        $this->assertSame(1, $result->pages);
        $this->assertFalse($result->truncated);
    }

    public function testGetCandlesMainSessionOnlyDropsWeekendAndHolidayRows(): void
    {
        // 30 календарных дней с понедельника 2026-11-02: 8 выходных и праздничная вечерняя сессия в будни.
        $candles = [];
        for ($i = 0; $i < 30; $i++) {
            $day = (new DateTimeImmutable('2026-11-02'))->modify(sprintf('+%d days', $i));
            $candles[] = [
                'open' => 1.0, 'close' => 1.0, 'high' => 1.0, 'low' => 1.0,
                'value' => $day->format('Y-m-d') === '2026-11-25' ? 5.0 : 100.0,
                'volume' => 1,
                'begin' => $day->format('Y-m-d 00:00:00'),
                'end' => $day->format('Y-m-d 23:59:59'),
            ];
        }
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn(json_encode([1 => ['candles' => $candles]]));

        $result = $this->service->getCandles('SBER', '2026-11-01', '2026-12-05', '24', mainSessionOnly: true);

        $this->assertTrue($result->success);
        $this->assertSame(21, count($result->candles), '30 − 8 выходных − 1 праздник');
        $dates = array_map(static fn ($c) => $c->begin->format('Y-m-d D'), $result->candles);
        $this->assertNotContains('2026-11-07 Sat', $dates);
        $this->assertNotContains('2026-11-25 Wed', $dates);
        $this->assertContains('2026-11-24 Tue', $dates);
    }
}
