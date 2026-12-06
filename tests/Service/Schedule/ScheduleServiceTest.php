<?php

declare(strict_types=1);

namespace Moex\Core\Tests\Service\Schedule;

use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Service\Schedule\ScheduleResolver;
use Moex\Core\Service\Schedule\ScheduleService;
use Moex\Core\Service\Schedule\Dto\WorkingDayDto;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Форма payload повторяет живой ответ ISS на engines/stock.json?iss.only=dailytable,timetable
 * (2026-12-03): timetable — 7 строк, все рабочие 06:20–23:59:59 (выходные — дополнительная
 * сессия), dailytable — исключения с 2018 года.
 */
final class ScheduleServiceTest extends TestCase
{
    private MoexIssComponentInterface&MockObject $moexComponent;
    private ScheduleService $service;

    /** @var array<int, array<string, mixed>> */
    private array $payload;

    protected function setUp(): void
    {
        $this->moexComponent = $this->createMock(MoexIssComponentInterface::class);
        $this->service = new ScheduleService($this->moexComponent);
        $timetable = [];
        for ($weekDay = 1; $weekDay <= 7; $weekDay++) {
            $timetable[] = [
                'week_day' => $weekDay,
                'is_work_day' => 1,
                'start_time' => '06:20:00',
                'stop_time' => '23:59:59',
            ];
        }
        $daily = [];
        foreach (['2026-01-01', '2026-01-02', '2026-01-07', '2026-05-01'] as $holiday) {
            $daily[] = ['date' => $holiday, 'is_work_day' => 0, 'start_time' => '06:00:00', 'stop_time' => '23:59:59'];
        }
        $daily[] = ['date' => '2026-01-05', 'is_work_day' => 1, 'start_time' => '06:00:00', 'stop_time' => '23:59:59'];
        $this->payload = [1 => ['timetable' => $timetable, 'dailytable' => $daily]];
    }

    public function testGetWorkingDaysResolvesDailyTableOverTimetable(): void
    {
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->with('engines/%s', ['stock'], ['iss.only' => 'dailytable,timetable'])
            ->willReturn(json_encode($this->payload, JSON_THROW_ON_ERROR));

        $result = $this->service->getWorkingDays('stock', '2025-12-27', '2026-01-08');

        $this->assertTrue($result->success);
        $this->assertSame('2025-12-27', $result->from);
        $this->assertSame('2026-01-08', $result->till);
        $this->assertCount(13, $result->days, '27, 28 декабря — 8 января');
        $this->assertCount(7, $result->timetable);
        $this->assertSame(
            ['path' => 'engines/stock', 'query' => ['iss.only' => 'dailytable,timetable']],
            $result->request
        );

        $byDate = [];
        foreach ($result->days as $day) {
            $byDate[$day->date] = $day;
        }

        $this->assertSame('dailytable', $byDate['2026-01-01']->source);
        $this->assertSame(0, $byDate['2026-01-01']->isWorkDay, 'праздник из dailytable');
        $this->assertSame(0, $byDate['2026-01-07']->isWorkDay);
        $this->assertSame('timetable', $byDate['2025-12-29']->source);
        $this->assertSame(1, $byDate['2025-12-29']->isWorkDay);
        $this->assertSame('06:20:00', $byDate['2025-12-29']->startTime);
        $this->assertSame(1, $byDate['2026-01-05']->isWorkDay, 'особый рабочий день из dailytable');
        $this->assertSame('06:00:00', $byDate['2026-01-05']->startTime);
        $this->assertSame(1, $byDate['2026-01-03']->isWorkDay, 'суббота по timetable: доп. сессия, не основная');
        $this->assertNull($result->nextWorkDay, 'диапазон в прошлом — следующего рабочего дня нет');
    }

    public function testGetWorkingDaysRejectsWrongRanges(): void
    {
        $this->moexComponent->expects($this->never())->method('getContent');

        $reversed = $this->service->getWorkingDays('stock', '2026-12-05', '2026-12-01');
        $this->assertFalse($reversed->success);
        $this->assertStringContainsString('later than till', (string)$reversed->error);

        $tooLong = $this->service->getWorkingDays('stock', '2025-01-01', '2026-12-31');
        $this->assertFalse($tooLong->success);
        $this->assertStringContainsString('max 370 days', (string)$tooLong->error);
    }

    public function testGetWorkingDaysFailsWithoutTimetable(): void
    {
        // engines/stock.json?iss.only=sessions блока sessions не отдаёт; пустой timetable — тоже отказ.
        $this->moexComponent
            ->expects($this->once())
            ->method('getContent')
            ->willReturn(json_encode([1 => ['dailytable' => []]], JSON_THROW_ON_ERROR));

        $result = $this->service->getWorkingDays('stock', '2026-12-01', '2026-12-31');

        $this->assertFalse($result->success);
        $this->assertStringContainsString('no timetable', (string)$result->error);
    }

    public function testNextWorkDayStartsFromToday(): void
    {
        $days = [
            new WorkingDayDto('2026-12-04', 1, source: 'timetable'),
            new WorkingDayDto('2026-12-05', 1, source: 'timetable'),
            new WorkingDayDto('2026-12-06', 1, source: 'timetable'),
        ];

        $this->assertSame('2026-12-05', ScheduleResolver::nextWorkDay($days, '2026-12-05')?->date);
        $this->assertNull(ScheduleResolver::nextWorkDay($days, '2026-12-07'));
    }
}
