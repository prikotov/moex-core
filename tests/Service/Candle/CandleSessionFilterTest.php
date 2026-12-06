<?php

declare(strict_types=1);

namespace Moex\Core\Tests\Service\Candle;

use DateTimeImmutable;
use Moex\Core\Service\Candle\CandleSessionFilter;
use Moex\Core\Service\Candle\Dto\CandleDto;
use PHPUnit\Framework\TestCase;

final class CandleSessionFilterTest extends TestCase
{
    public function testShortHistoryDropsOnlyWeekends(): void
    {
        // Меньше 20 строк: правило оборота не включается, выходные убираются.
        $candles = self::daily('2026-11-02', 10, ['2026-11-04' => 1.0]);

        $filtered = CandleSessionFilter::filter($candles, '24');

        $this->assertSame(
            [
                '2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05',
                '2026-11-06', '2026-11-09', '2026-11-10', '2026-11-11',
            ],
            self::dates($filtered)
        );
    }

    public function testLongHistoryDropsWeekendsAndLowTurnoverWeekdays(): void
    {
        // 30 строк: будни с оборотом 100, праздничная вечерняя сессия — 5 (5% медианы).
        $candles = self::daily('2026-11-02', 30, ['2026-11-25' => 5.0, '2026-11-26' => 20.0]);

        $filtered = CandleSessionFilter::filter($candles, '24');

        $dates = self::dates($filtered);
        $this->assertCount(21, $filtered, '30 − 8 выходных − 1 праздник');
        $this->assertNotContains('2026-11-25', $dates);
        $this->assertContains('2026-11-26', $dates, '20% медианы — выше порога 15%');
        $this->assertNotContains('2026-11-07', $dates, 'суббота');
        $this->assertNotContains('2026-11-08', $dates, 'воскресенье');
    }

    public function testIntradayIntervalDropsWeekendsOnly(): void
    {
        $candles = self::daily('2026-11-02', 30, ['2026-11-25' => 0.0]);

        $filtered = CandleSessionFilter::filter($candles, '10');

        $this->assertCount(22, $filtered, '30 − 8 выходных; оборот для внутридневных не смотрят');
    }

    public function testZeroMedianKeepsAllWeekdays(): void
    {
        $candles = self::daily('2026-11-02', 25, array_fill(0, 25, 0.0));
        $candles = array_map(
            static fn (CandleDto $c): CandleDto => new CandleDto(1.0, 1.0, 1.0, 1.0, 0.0, 0, $c->begin, $c->end),
            $candles
        );

        $filtered = CandleSessionFilter::filter($candles, '24');

        $this->assertCount(19, $filtered, '25 − 6 выходных; нулевая медиана не режет');
    }

    /**
     * @param array<array-key, float> $values оборот по датам, остальное — 100
     * @return list<CandleDto>
     */
    private static function daily(string $from, int $count, array $values): array
    {
        $candles = [];
        for ($i = 0; $i < $count; $i++) {
            $day = (new DateTimeImmutable($from))->modify(sprintf('+%d days', $i));
            $candles[] = new CandleDto(
                open: 1.0,
                close: 1.0,
                high: 1.0,
                low: 1.0,
                value: $values[$day->format('Y-m-d')] ?? 100.0,
                volume: 1,
                begin: new DateTimeImmutable($day->format('Y-m-d 00:00:00')),
                end: new DateTimeImmutable($day->format('Y-m-d 23:59:59')),
            );
        }

        return $candles;
    }

    /**
     * @param array<CandleDto> $candles
     * @return list<string>
     */
    private static function dates(array $candles): array
    {
        return array_values(array_map(static fn (CandleDto $c): string => $c->begin->format('Y-m-d'), $candles));
    }
}
