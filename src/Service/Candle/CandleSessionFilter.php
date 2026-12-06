<?php

declare(strict_types=1);

namespace Moex\Core\Service\Candle;

use Moex\Core\Service\Candle\Dto\CandleDto;

/**
 * Фильтр основных торговых сессий в свечах.
 *
 * Проверено живьём 2026-12-05 на дневных свечах SGZH за 28.04.2021–04.12.2026:
 * 144 строки из 1546 — вечерние сессии выходных и праздников с датой
 * выходного дня, оборот 6–73 млн ₽ против 100–300 млн ₽ в будни. Такие строки
 * ломают метрики («200 строк» ≠ SMA200), поэтому их убирают:
 * - любой интервал: строки выходного дня (суббота, воскресенье);
 * - дневные интервалы (24, 7, 31, 4): ещё будни с оборотом меньше 15% медианы —
 *   праздничные вечерние сессии (23.02, 01.05, 12.06, 04.11.2026: 6–29 млн ₽).
 *   Правило включается от 20 строк: на короткой истории медиана ненадёжна.
 *
 * Внутридневные интервалы (1, 10, 60) вечернюю сессию буднего дня не фильтруют:
 * для этого нужны часы сессий конкретной площадки.
 */
final class CandleSessionFilter
{
    public const DAILY_INTERVALS = ['24', '7', '31', '4'];
    public const HOLIDAY_TURNOVER_RATIO = 0.15;
    public const MIN_ROWS_FOR_TURNOVER_RULE = 20;

    /**
     * @param array<CandleDto> $candles
     * @return array<CandleDto>
     */
    public static function filter(array $candles, string $interval): array
    {
        $weekdays = array_values(array_filter(
            $candles,
            static fn (CandleDto $candle): bool => !self::isWeekend($candle)
        ));
        if (!in_array($interval, self::DAILY_INTERVALS, true) || count($weekdays) < self::MIN_ROWS_FOR_TURNOVER_RULE) {
            return $weekdays;
        }
        $values = array_map(static fn (CandleDto $candle): float => $candle->value, $weekdays);
        sort($values);
        $count = count($values);
        $mid = intdiv($count, 2);
        $median = $count % 2 === 1
            ? $values[$mid]
            : ($values[$mid - 1] + $values[$mid]) / 2.0;
        if ($median <= 0.0) {
            return $weekdays;
        }
        $threshold = $median * self::HOLIDAY_TURNOVER_RATIO;

        return array_values(array_filter(
            $weekdays,
            static fn (CandleDto $candle): bool => $candle->value >= $threshold
        ));
    }

    public static function isWeekend(CandleDto $candle): bool
    {
        return (int)$candle->begin->format('N') >= 6;
    }
}
