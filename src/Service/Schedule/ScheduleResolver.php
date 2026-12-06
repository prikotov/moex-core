<?php

declare(strict_types=1);

namespace Moex\Core\Service\Schedule;

use DateTimeImmutable;
use Moex\Core\Service\Schedule\Dto\TimetableDayDto;
use Moex\Core\Service\Schedule\Dto\WorkingDayDto;

/**
 * Резолв торгового календаря ISS. Проверено живьём 2026-12-03:
 * - engines/{engine}.json?iss.only=dailytable,timetable отдаёт timetable (7 строк
 *   week_day 1…7) и dailytable — исключения с 2018 года (84 строки); параметры
 *   from/till ISS игнорирует, диапазон режется на клиенте;
 * - timetable режима stock ставит is_work_day=1 на все 7 дней: выходные —
 *   дополнительная (вечерняя) сессия, а не основная. Календарь ISS не отличает
 *   основную сессию от выходной — «торговый день» дополнительно сверяют с днём недели;
 * - engines/stock.json?iss.only=sessions блока sessions не отдаёт.
 */
final class ScheduleResolver
{
    public const MAX_RANGE_DAYS = 370;

    /**
     * Правило: дата есть в dailytable — строка оттуда; иначе по week_day из timetable;
     * нет ни того, ни другого — день нерабочий.
     *
     * @param array<int, array<string, mixed>> $daily
     * @param array<int, array<string, mixed>> $timetable
     * @return array<WorkingDayDto>
     */
    public static function resolve(array $daily, array $timetable, string $from, string $till): array
    {
        $byDate = [];
        foreach ($daily as $row) {
            $byDate[(string)($row['date'] ?? '')] = $row;
        }
        $byWeekDay = [];
        foreach ($timetable as $row) {
            $byWeekDay[(int)($row['week_day'] ?? 0)] = $row;
        }
        $out = [];
        $ts = (new DateTimeImmutable($from))->getTimestamp();
        $end = (new DateTimeImmutable($till))->getTimestamp();
        while ($ts <= $end) {
            $date = date('Y-m-d', $ts);
            $weekDay = (int)date('N', $ts);
            if (isset($byDate[$date])) {
                $row = $byDate[$date];
                $source = 'dailytable';
            } elseif (isset($byWeekDay[$weekDay])) {
                $row = $byWeekDay[$weekDay];
                $source = 'timetable';
            } else {
                $row = [];
                $source = null;
            }
            $out[] = new WorkingDayDto(
                date: $date,
                isWorkDay: (int)($row['is_work_day'] ?? 0),
                startTime: isset($row['start_time']) ? (string)$row['start_time'] : null,
                stopTime: isset($row['stop_time']) ? (string)$row['stop_time'] : null,
                source: $source,
            );
            $ts = (new DateTimeImmutable($date . ' +1 day'))->getTimestamp();
        }

        return $out;
    }

    /**
     * @param array<WorkingDayDto> $days
     */
    public static function nextWorkDay(array $days, string $today): ?WorkingDayDto
    {
        foreach ($days as $day) {
            if ($day->isWorkDay === 1 && $day->date >= $today) {
                return $day;
            }
        }

        return null;
    }

    /**
     * @param array<int, array<string, mixed>> $timetable
     * @return array<TimetableDayDto>
     */
    public static function timetable(array $timetable): array
    {
        $out = [];
        foreach ($timetable as $row) {
            $out[] = new TimetableDayDto(
                weekDay: (int)($row['week_day'] ?? 0),
                isWorkDay: (int)($row['is_work_day'] ?? 0),
                startTime: isset($row['start_time']) ? (string)$row['start_time'] : null,
                stopTime: isset($row['stop_time']) ? (string)$row['stop_time'] : null,
            );
        }

        return $out;
    }
}
