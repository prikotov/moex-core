<?php

declare(strict_types=1);

namespace Moex\Core\Tests\Service\Candle;

use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Exception\InfrastructureException;
use Moex\Core\Service\Candle\CandleService;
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
                'engines/stock/markets/shares/boards/TQBR/securities/%s/candles',
                ['SBER'],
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
}
